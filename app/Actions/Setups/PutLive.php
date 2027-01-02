<?php

namespace App\Actions\Setups;

use App\Models\Event;
use App\Models\Role;
use App\Models\SetupRequest;
use App\Models\User;
use App\Services\Dashboard\SetupGuide;
use App\Services\Events\EventLifecycleService;
use App\Services\Setups\SetupCannotApply;
use Illuminate\Support\Facades\DB;

/**
 * "Put it live": the one press that lets anybody else see what was set up. Its door has decided that
 * the person pressing is the request's own. The schedule gets its verified contact (what ApplySetup held
 * back), which opens its page, and the drafts the setup made are published, all but those with no time
 * yet. Pressed again it does nothing, so an event they have since taken back to a draft stays one.
 */
final class PutLive
{
    public function __construct(private EventLifecycleService $lifecycle) {}

    /** @throws SetupCannotApply when nothing was put live */
    public function handle(SetupRequest $request): void
    {
        $row = DB::transaction(function () use ($request): SetupRequest {
            $row = SetupRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($row->status === SetupRequest::LIVE) {
                return $row;
            }

            [$role, $user] = $this->theirs($row);
            if (! $role->email_verified_at) {
                $role->forceFill(['email_verified_at' => now()])->save();
            }
            $this->publish($row, $role, $user);
            $row->forceFill(['status' => SetupRequest::LIVE, 'live_at' => now()])->save();
            SetupGuide::start($user, $role);

            return $row;
        });

        $request->setRawAttributes($row->getAttributes(), true);
    }

    /** @return array{0: Role, 1: User} */
    private function theirs(SetupRequest $row): array
    {
        $role = Role::whereKey($row->role_id)->where('is_deleted', false)->first();
        $user = User::find($row->user_id);

        if ($row->status !== SetupRequest::READY || ! $role || ! $user || $user->isBlocked() || (int) $role->user_id !== (int) $user->id) {
            throw new SetupCannotApply(SetupCannotApply::NOT_READY);
        }
        // The account proved this address; a schedule given another one since proves its own.
        if (! $user->email_verified_at || mb_strtolower((string) $role->email) !== mb_strtolower((string) $user->email)) {
            throw new SetupCannotApply(SetupCannotApply::NOT_VERIFIED);
        }

        return [$role, $user];
    }

    private function publish(SetupRequest $row, Role $role, User $user): void
    {
        $timeless = collect($row->setup['events'] ?? [])->whereNull('time')->map(fn (array $event) => ApplySetup::externalId($row, $event['n']))->all();
        $events = ApplySetup::eventsOf($row, $role)->filter(fn (Event $event) => $event->is_draft
            // Its time is still the one we put there for want of another.
            && ! (in_array($event->external_id, $timeless, true) && $event->getStartDateTime(null, true)->format('H:i') === SetupEvent::NO_TIME));

        $this->lifecycle->publishingTogether($events, fn () => $events->each(fn (Event $event) => $this->lifecycle->publish($event, $user->id, $role)));
    }
}
