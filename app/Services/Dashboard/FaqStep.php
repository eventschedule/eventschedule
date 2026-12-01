<?php

namespace App\Services\Dashboard;

use App\Models\Role;
use App\Utils\UrlUtils;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The dashboard's "Answer common questions" row (NextSteps, the step after the social accounts
 * one): each schedule's next public event of its own with no FAQ yet. Found for every schedule in
 * one query. Never a booking, which is named after its guest and has no FAQ.
 */
final class FaqStep
{
    /** @var Collection<int, object> each schedule's next event without questions, keyed by schedule */
    private Collection $next;

    public function __construct(Collection $roles)
    {
        $ids = $roles->pluck('id');

        $this->next = $ids->isEmpty() ? collect() : DB::table('events')
            ->whereIn('events.creator_role_id', $ids)
            ->where('events.is_draft', false)
            ->where('events.is_private', false)
            ->where('events.is_internal', false)
            ->whereNull('events.appointment_type_id')
            ->where('events.starts_at', '>', now())
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                ->from('event_faqs')
                ->whereColumn('event_faqs.event_id', 'events.id'))
            ->orderBy('events.starts_at')
            ->get(['events.creator_role_id', 'events.id', 'events.name'])
            ->unique('creator_role_id')
            ->keyBy('creator_role_id');
    }

    /** Adds the row for $role when it has such an event and has not said no to it. */
    public function push(Collection $items, Role $role, bool $dismissed): bool
    {
        $event = $this->next[$role->id] ?? null;
        if (! $event || $dismissed) {
            return false;
        }

        $items->push([
            'type' => 'next_step_faq',
            'count' => 1,
            'title' => __('messages.next_step_faq', ['event' => $event->name]),
            'subtitle' => $role->name,
            'url' => route('event.edit', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($event->id)]).'#section-faq',
            'color' => 'blue',
            'dismiss_schedule' => UrlUtils::encodeId($role->id),
        ]);

        return true;
    }
}
