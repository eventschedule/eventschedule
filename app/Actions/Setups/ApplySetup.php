<?php

namespace App\Actions\Setups;

use App\Actions\Events\DeleteEvent;
use App\Actions\Events\DeleteEventInput;
use App\Actions\Events\SaveEvent;
use App\Actions\Media\RemovePicture;
use App\Actions\Schedules\CreateSchedule;
use App\Actions\Schedules\CreateScheduleInput;
use App\Actions\Schedules\CreateScheduleRefused;
use App\Actions\Schedules\SaveSubSchedules;
use App\Actions\Schedules\ScheduleForm;
use App\Actions\Schedules\UpdateSchedule\SaveUploadedImages;
use App\Models\Event;
use App\Models\Role;
use App\Models\SetupRequest;
use App\Models\User;
use App\Services\GuestPages\Aurora;
use App\Services\Setups\SetupCannotApply;
use App\Services\Setups\SetupDays;
use App\Services\Setups\SetupFile;
use App\Services\Setups\SetupPictures;
use App\Services\Storage\PendingFiles;
use App\Support\AfterCommit;
use App\Utils\ColorUtils;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Makes what a setup file says: one new schedule for the person who confirmed the request, its
 * sub-schedules and its events. It writes to that schedule and to nothing else, and it is private: the
 * schedule is made without a verified contact (CreateScheduleInput::$heldBack), which is what hides an
 * owned schedule from everybody but its team, and every event is a draft. PutLive opens both. On a
 * schedule that is live, a change is seen at once, and an event it adds is published.
 *
 * The whole of it is one transaction on the request's locked row, so there is a whole schedule or none,
 * and two workers on one request make one. The same file again does nothing (setup_hash). A later file,
 * after the person asked for a change, writes only what differs from the one before it, so what they
 * have changed by hand elsewhere stays. An event is known by its external_id, setup-{request}-{n}.
 */
final class ApplySetup
{
    public function __construct(
        private CreateSchedule $createSchedule,
        private SaveSubSchedules $saveSubSchedules,
        private SaveEvent $saveEvent,
        private DeleteEvent $deleteEvent,
        private SaveUploadedImages $saveImages,
        private RemovePicture $removePicture,
    ) {}

    /** @throws SetupCannotApply */
    public function handle(SetupRequest $request, SetupFile $file, SetupPictures $pictures): Role
    {
        return DB::transaction(function () use ($request, $file, $pictures): Role {
            $row = SetupRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            $user = $this->owner($row);
            $before = (array) $row->setup;
            $role = $row->setup_hash === null ? null : Role::whereKey($row->role_id)->where('is_deleted', false)->first();

            if ($row->setup_hash !== null && ! $role) {
                throw new SetupCannotApply(SetupCannotApply::SCHEDULE_GONE);
            }
            if ($role && $row->setup_hash === $file->hash()) {
                return $role;
            }

            $setup = $file->toArray();
            $role ? $this->change($role, $user, $setup, $before, $pictures) : $role = $this->create($user, $setup, $pictures);
            $this->saveEvents($row, $role, $user, $setup, $row->setup_hash === null ? [] : $before, $pictures);

            $row->forceFill(['setup' => $setup, 'setup_hash' => $file->hash(), 'role_id' => $role->id, 'pictures' => $this->usedPictures($row, $setup)])->save();
            $request->setRawAttributes($row->getAttributes(), true);

            return $role;
        });
    }

    /** The account the confirmed address belongs to: nobody else's, and one that may use the app. */
    private function owner(SetupRequest $row): User
    {
        $user = $row->confirmed_at ? User::find($row->user_id) : null;

        if (! $user || $user->isBlocked() || mb_strtolower((string) $user->email) !== mb_strtolower((string) $row->email)) {
            throw new SetupCannotApply(SetupCannotApply::NO_ACCOUNT);
        }

        return $user;
    }

    private function create(User $user, array $setup, SetupPictures $pictures): Role
    {
        $aurora = Aurora::randomStart();
        $form = new ScheduleForm([
            ...self::columns($setup, $user),
            'type' => $setup['type'],
            'email' => $user->email,
            'timezone' => $setup['timezone'],
            'country_code' => $setup['country'],
            'background' => 'aurora',
            'background_colors' => ColorUtils::randomGradient(),
            'accent_color' => $setup['accent'] ?? $aurora['accent'],
            'groups' => self::groups($setup['parts']),
        ], array_filter(['profile_image' => $pictures->file($setup['logo']), 'header_image' => $pictures->file($setup['header'])]));

        $role = $this->createSchedule->handle(new CreateScheduleInput(
            user: $user,
            form: $form,
            translationEnabled: false,
            // Their own colour lights the page; without one, one of the palettes does.
            auroraStart: $setup['accent'] ? ['palette' => 'accent'] + $aurora : $aurora,
            heldBack: true,
        ));
        if ($role instanceof CreateScheduleRefused) {
            throw new SetupCannotApply(SetupCannotApply::SCHEDULE_LIMIT);
        }
        // The one thing everything here stands on, asked of the row and not assumed.
        if ($role->refresh()->email_verified_at || $role->phone_verified_at) {
            throw new SetupCannotApply(SetupCannotApply::NOT_PRIVATE);
        }

        return $role;
    }

    /** What a file says of the schedule itself and a later one may change, as its columns. */
    private static function columns(array $setup, User $user): array
    {
        $place = (array) ($setup['place'] ?? []);

        return [
            'name' => $setup['name'] ?? $place['name'] ?? __('messages.new_schedule', [], $setup['language']),
            'short_description' => $setup['line'],
            'description' => $setup['about'],
            'language_code' => $setup['language'],
            'address1' => $place['address'] ?? null,
            'city' => $place['city'] ?? null,
            'accept_requests' => $setup['requests'],
            'require_approval' => true,
            'use_24_hour_time' => self::longClock($setup, $user),
        ];
    }

    /**
     * 19:00 or 7 pm: as they write it themselves, then as the account has it, then as the language does.
     * An account that says no has not been asked: that is what its time zone was taken to mean when it
     * was made, and the settings page stores yes or nothing.
     */
    private static function longClock(array $setup, User $user): bool
    {
        return match (true) {
            ($setup['clock'] ?? null) !== null => $setup['clock'] === 24,
            (bool) $user->use_24_hour_time, $setup['language'] !== 'en' => true,
            default => (bool) detect_24_hour_time($setup['timezone'], $setup['language']),
        };
    }

    /** @param  list<string>  $parts */
    private static function groups(array $parts): array
    {
        // An empty second name says the translator need not be asked: there is one language.
        return collect($parts)->mapWithKeys(fn (string $name, int $at) => ["new_$at" => ['name' => $name, 'name_en' => '']])->all();
    }

    private function change(Role $role, User $user, array $setup, array $before, SetupPictures $pictures): void
    {
        $this->changePictures($role, $setup, $before, $pictures);
        [$columns, $were] = [self::columns($setup, $user), self::columns($before, $user)];
        $changed = array_filter($columns, fn ($value, string $key) => $value !== ($were[$key] ?? null), ARRAY_FILTER_USE_BOTH);
        if ($setup['accent'] && $setup['accent'] !== ($before['accent'] ?? null)) {
            $changed['accent_color'] = $setup['accent'];
            Aurora::saveSettings($role, 'accent', null, Aurora::randomStart()['seed'], true);
        }
        if ($changed) {
            $role->fill($changed);
            if (array_key_exists('language_code', $changed)) {
                $role->translation_language_code = $role->language_code;
            }
            $role->save();
        }

        $new = array_values(array_diff($setup['parts'], $role->groups()->pluck('name')->all()));
        $this->saveSubSchedules->handle($role, self::groups($new), removeOthers: false, translations: []);
    }

    /** The logo and the picture at the top: another of theirs, or none any more. */
    private function changePictures(Role $role, array $setup, array $before, SetupPictures $pictures): void
    {
        $new = [];
        foreach (['logo' => 'profile_image', 'header' => 'header_image_url'] as $key => $input) {
            if ($setup[$key] === ($before[$key] ?? null)) {
                continue;
            }
            $setup[$key] === null
                ? AfterCommit::run(fn () => $this->removePicture->handle($role, $key === 'logo' ? 'profile_image_url' : $input))
                : $new[$input] = $pictures->file($setup[$key]);
        }
        if ($new = array_filter($new)) {
            $files = new PendingFiles;
            if ($this->saveImages->handle(new ScheduleForm([], $new), $role, $files) === null) {
                $role->save();
                AfterCommit::run($files->settle(...));
            }
        }
    }

    /**
     * @param  array<string, mixed>  $setup
     * @param  array<string, mixed>  $file  the one that was applied before this one, or nothing
     */
    private function saveEvents(SetupRequest $row, Role $role, User $user, array $setup, array $file, SetupPictures $pictures): void
    {
        $stored = self::eventsOf($row, $role)->keyBy('external_id');
        $before = array_column($file['events'] ?? [], null, 'n');
        $now = array_column($setup['events'], null, 'n');
        $places = new SetupPlaces;
        $role->load('groups');
        foreach ($before as $n => $was) {
            $places->remember($was['place'], $stored->get(self::externalId($row, $n)));
        }

        foreach ($now as $n => $wanted) {
            [$id, $was] = [self::externalId($row, $n), $before[$n] ?? null];
            $event = $stored->get($id);
            // One they have deleted by hand stays deleted, and one that did not change is not touched.
            [$picture, $had] = [SetupFile::pictureOf($wanted, $setup), $was ? SetupFile::pictureOf($was, $file) : null];
            if ($was && (! $event || ($was == $wanted && $picture === $had))) {
                continue;
            }
            $closes = $was && SetupFile::takesSignUps($was) && ! SetupFile::takesSignUps($wanted);
            if ($event && $was && ($closes || self::moves($was, $wanted))) {
                $this->holdForGuests($event);
            }
            $flyer = $picture === $had ? null : $pictures->file($picture);
            $saved = $this->saveEvent->handle(SetupEvent::input($role, $user, $wanted, $was, $event, $id, $places, $flyer, $row->live_at !== null));
            // A worker has nobody signed in, so the save leaves it waiting for an answer, as a request from
            // a stranger would: on nobody's page, and mailed to the owner as one to approve.
            if (! $event) {
                $saved->event->roles()->updateExistingPivot($role->id, ['is_accepted' => true]);
            }
            $places->remember($wanted['place'], $saved->event);
            if ($had !== null && $picture === null) {
                AfterCommit::run(fn () => $this->removePicture->handle($saved->event, 'flyer_image_url'));
            }
        }

        foreach (array_diff_key($before, $now) as $n => $gone) {
            if ($event = $stored->get(self::externalId($row, $n))) {
                $this->holdForGuests($event);
                $this->deleteEvent->handle(new DeleteEventInput($event, $user->id));
            }
        }
    }

    private static function moves(array $was, array $wanted): bool
    {
        foreach ([...SetupDays::KEYS, 'place'] as $key) {
            if (($was[$key] ?? null) != $wanted[$key]) {
                return true;
            }
        }

        return false;
    }

    /** An event people have signed up for is moved or taken away on its own form, which asks and tells them. */
    private function holdForGuests(Event $event): void
    {
        if ($event->sales()->exists()) {
            throw new SetupCannotApply(SetupCannotApply::HAS_GUESTS);
        }
    }

    public static function externalId(SetupRequest $row, int $n): string
    {
        return "setup-{$row->id}-{$n}";
    }

    /** @return Collection<int, Event> */
    public static function eventsOf(SetupRequest $row, Role $role): Collection
    {
        return Event::with(['tickets', 'addons', 'parts', 'roles'])
            ->where('creator_role_id', $role->id)
            ->where('external_id', 'like', "setup-{$row->id}-%")
            ->get();
    }

    /** @return list<array<string, mixed>>|null */
    private function usedPictures(SetupRequest $row, array $setup): ?array
    {
        if (! $row->pictures) {
            return $row->pictures;
        }

        $flyers = array_column($setup['events'], 'picture');

        return array_map(fn (array $picture, int $at) => ['used_as' => match (true) {
            $setup['logo'] === $at + 1 => 'logo',
            in_array($at + 1, [$setup['header'], $setup['photo']], true) => 'photo',
            in_array($at + 1, $flyers, true) => 'flyer',
            // What the reader took the words of it for (SetupReader), or nothing.
            default => in_array($picture['used_as'] ?? null, ['timetable', 'prices'], true) ? $picture['used_as'] : null,
        }] + $picture, $row->pictures, array_keys($row->pictures));
    }
}
