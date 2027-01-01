<?php

namespace App\View\Sales;

use App\Models\Event;
use App\Models\SaleTicket;
use App\Models\User;
use App\Utils\UrlUtils;
use Carbon\Carbon;

/**
 * The Subscriptions tab of /sales: the per-subscriber subscription/pass usage rows - who holds a pass,
 * how many visits they've used, and at which events. A page view-model of the Sales tab, moved from
 * SaleAdminController::getSubscriptionsData() with its body unchanged but for the user, which the door
 * now passes in (docs/REFACTOR_PLAN.md, Stage 4).
 */
final class SubscriptionsTab
{
    public function load(User $user)
    {
        $saleTickets = SaleTicket::whereHas('ticket', fn ($q) => $q->where('is_pass', true))
            ->whereHas('sale', function ($q) use ($user) {
                $q->where('is_deleted', false)
                    ->where('status', 'paid')
                    ->whereHas('event', fn ($eq) => $eq->managedBy($user));
            })
            ->with(['sale:id,name,email,event_id,secret', 'ticket:id,type,pass_usage_type,pass_max_uses'])
            ->get();

        // Resolve names for every event referenced in a usage log, in one query.
        $eventIds = $saleTickets->flatMap(fn ($st) => collect($st->pass_usages ?? [])
            ->map(fn ($u) => (int) ($u['event_id'] ?? 0)))->filter()->unique();
        $eventNames = Event::whereIn('id', $eventIds)->pluck('name', 'id');

        return $saleTickets->map(function ($st) use ($eventNames) {
            $usages = collect($st->pass_usages ?? [])->sortByDesc('at')->values();
            $count = $usages->count();
            $type = $st->ticket->pass_usage_type;
            $max = $st->ticket->pass_max_uses;

            if ($type === 'total' && $max) {
                $limitLabel = $count.' / '.$max;
            } else {
                $limitLabel = trans_choice('messages.visits_count', $count, ['count' => $count]);
            }

            if ($st->passIsExpired()) {
                $status = 'expired';
            } elseif ($type === 'total' && $max && $count >= $max) {
                $status = 'used_up';
            } else {
                $status = 'active';
            }

            return [
                'name' => $st->sale->name,
                'email' => $st->sale->email,
                'ticket_type' => $st->ticket->type,
                'limit_label' => $limitLabel,
                'expires_at' => $st->pass_expires_at?->localDate(withWeekday: false, shortMonth: true),
                'status' => $status,
                'ticket_url' => route('ticket.view', [
                    'event_id' => UrlUtils::encodeId($st->sale->event_id),
                    'secret' => $st->sale->secret,
                ]),
                'usages' => $usages->map(fn ($u) => [
                    'event' => $eventNames[(int) ($u['event_id'] ?? 0)] ?? '—',
                    'date' => $u['date'] ?? '',
                    'time' => isset($u['at']) ? Carbon::createFromTimestamp((int) $u['at'])->format(get_use_24_hour_time(null) ? 'M j, H:i' : 'M j, g:i A') : '',
                    'kind' => match ($u['kind'] ?? 'redemption') {
                        'booking' => 'booked',
                        'forfeited' => 'forfeited',
                        default => 'attended',
                    },
                ])->values(),
            ];
        })->sortBy('name')->values();
    }
}
