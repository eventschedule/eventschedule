<?php

namespace App\View\Schedules;

use App\Models\Event;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\TicketPreset;
use App\Models\User;
use App\Services\Schedules\SchedulePlan;
use App\Services\Ticketing\TicketPresets;
use App\Utils\MoneyUtils;
use App\Utils\UrlUtils;
use App\View\RefusedPost;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What Tickets > Ticket presets on the schedule form starts with (resources/js/components/
 * TicketPresetsEditor.vue): the presets, what each currency and payment method allows, the owner's
 * team switch and the words. After a refused save the rows come back as they were posted, laid
 * over the stored ones, so nothing typed is lost and the row with the problem opens again.
 */
final class TicketPresetsEditor
{
    public function __construct(private Role $role, private User $user, private RefusedPost $refused) {}

    /** @return array<string, mixed> */
    public function state(): array
    {
        $role = $this->role;
        $owner = $role->user;
        $presets = TicketPresets::for($role);
        $fallbackCurrency = $this->fallbackCurrency();
        $rows = $this->stored($presets, $fallbackCurrency);
        $refused = (bool) $this->refused->input('ticket_presets_submitted');

        $currencies = collect(json_decode((string) file_get_contents(base_path('storage/currencies.json')), true) ?: [])
            ->map(fn ($currency) => ['code' => $currency['value'], 'label' => $currency['label']])->values();

        $methods = collect(payment_gateways()->configuredFor($owner))
            ->filter(fn ($driver) => $driver->isSelectableForEvents())
            ->map(fn ($driver, $key) => ['key' => $key, 'label' => $driver->label($owner)])
            ->values()->all();

        return [
            'presets' => $refused ? $this->asPosted($rows) : $rows,
            'canEdit' => TicketPresets::mayEdit($this->user, $role),
            'copyFrom' => $presets->isEmpty() ? $this->fromNewestEvent($fallbackCurrency) : null,
            'defaults' => [
                'currency_code' => $fallbackCurrency,
                'payment_method' => payment_gateways()->defaultMethodFor($owner, $fallbackCurrency),
            ],
            'currencies' => $currencies->all(),
            'methods' => $methods,
            'instructionMethods' => array_values(array_filter(payment_gateways()->selectableKeys(), fn ($key) => payment_gateways()->usesPaymentInstructions($key))),
            'symbols' => $currencies->mapWithKeys(fn ($currency) => [$currency['code'] => MoneyUtils::symbol($currency['code'])])->all(),
            'zeroDecimal' => $currencies->pluck('code')->filter(fn ($code) => MoneyUtils::decimalsFor($code) === 0)->values()->all(),
            'planNote' => config('app.hosted') && ! (new SchedulePlan($role))->canSellPaidTickets() ? __('messages.ticket_preset_plan_note') : '',
            // While it is on, the owner keeps it even after a plan that no longer offers it (a
            // hosted downgrade), or it could never be turned off; only off is taken then.
            'switchOffered' => (int) $role->user_id === (int) $this->user->id && (TicketPresets::teamSwitchOffered($role) || TicketPresets::teamUsesPresets($role)),
            'switchSaved' => TicketPresets::teamUsesPresets($role),
            'maxPresets' => TicketPresets::MAX_PRESETS,
            // After a refused save, what the page showed when it was FIRST opened: the redrawn rows
            // leave out a preset that was removed there, and a seen list built from them would keep it.
            'seen' => $refused ? array_values(array_filter((array) $this->refused->input('ticket_presets_seen', []), 'is_scalar')) : null,
            'defaultSeenId' => $refused ? (string) $this->refused->input('ticket_presets_default_seen', '') : null,
            't' => $this->words(),
        ];
    }

    /**
     * The currency of the schedule's own newest priced event, by its owning column: through events()
     * a curator listing many thousands of events sorted all of them on every load of the page.
     */
    private function fallbackCurrency(): string
    {
        $currency = strtoupper((string) Event::where('creator_role_id', $this->role->id)->whereNotNull('ticket_currency_code')->orderByDesc('id')->value('ticket_currency_code'));

        return in_array($currency, MoneyUtils::currencyCodes(), true) ? $currency : MoneyUtils::getCurrencyForCountry($this->role->country_code);
    }

    /**
     * @param  Collection<int, TicketPreset>  $presets
     * @return list<array<string, mixed>>
     */
    private function stored(Collection $presets, string $fallbackCurrency): array
    {
        $uses = DB::table('events')
            ->whereIn('ticket_preset_id', $presets->pluck('id'))
            ->where(fn ($q) => $q->where('starts_at', '>=', now())->orWhere(fn ($r) => $r->whereNotNull('days_of_week')->where('days_of_week', '!=', '')))
            ->groupBy('ticket_preset_id')
            ->selectRaw('ticket_preset_id, COUNT(*) as uses')
            ->pluck('uses', 'ticket_preset_id');

        return $presets->map(fn (TicketPreset $preset) => [
            'id' => $preset->encodeId(),
            'name' => (string) $preset->name,
            'label' => $preset->label(),
            'kind' => $preset->kind,
            'is_default' => (bool) $preset->is_default,
            'currency_code' => $preset->currency($fallbackCurrency),
            'payment_method' => $preset->paymentMethod(),
            'payment_instructions' => (string) ($preset->settings['payment_instructions'] ?? ''),
            'rsvp_limit' => $preset->rsvpLimit(),
            'tickets' => array_map(fn ($row) => ['src' => $row['src'], 'type' => $row['type'], 'price' => $row['price'], 'quantity' => $row['quantity']], $preset->ticketRows()),
            // Passes are kept as saved and not edited here (saveFromSchedule() puts them back).
            'passes' => count(array_filter((array) ($preset->settings['tickets'] ?? []), fn ($row) => is_array($row) && ! empty($row['is_pass']))),
            'uses' => (int) ($uses[$preset->id] ?? 0),
            'uses_text' => ($uses[$preset->id] ?? 0) > 0
                ? trans_choice('messages.ticket_preset_uses', (int) $uses[$preset->id], ['count' => (int) $uses[$preset->id], 'preset' => $preset->label()])
                : '',
        ])->values()->all();
    }

    /**
     * The rows as they were posted, each over the preset it was drawn from.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function asPosted(array $rows): array
    {
        $posted = (array) $this->refused->input('ticket_presets', []);
        $stored = collect($rows)->keyBy('id');
        $wrong = $this->refused->errors()->keys();

        return array_values(array_map(function ($row, $index) use ($stored, $wrong) {
            $before = ! empty($row['id']) ? ($stored[$row['id']] ?? []) : [];

            return array_merge($before, [
                'id' => (string) ($row['id'] ?? ''),
                'name' => (string) ($row['name'] ?? ''),
                'kind' => $row['kind'] ?? ($before['kind'] ?? null),
                'is_default' => ! empty($row['is_default']),
                'currency_code' => $row['currency_code'] ?? ($before['currency_code'] ?? null),
                'payment_method' => $row['payment_method'] ?? ($before['payment_method'] ?? null),
                'payment_instructions' => (string) ($row['payment_instructions'] ?? ''),
                'rsvp_limit' => $row['rsvp_limit'] ?? null,
                'tickets' => array_values((array) ($row['tickets'] ?? ($before['tickets'] ?? []))),
                'copy_event' => $row['copy_event'] ?? '',
                'failed' => collect($wrong)->contains(fn ($key) => str_starts_with($key, "ticket_presets.{$index}.")),
            ]);
        }, $posted, array_keys($posted)));
    }

    /**
     * The first preset starts from the tickets of the schedule's newest event, so an owner who
     * already sells does not type them again.
     *
     * @return array<string, mixed>|null
     */
    private function fromNewestEvent(string $fallbackCurrency): ?array
    {
        $newest = Event::where('creator_role_id', $this->role->id)->with('tickets')->orderByDesc('id')->first();

        if (! $newest || (! $newest->tickets_enabled && ! $newest->rsvp_enabled)) {
            return null;
        }

        return [
            'kind' => TicketPresets::kindOf($newest),
            'currency_code' => $newest->ticket_currency_code ?: $fallbackCurrency,
            'payment_method' => $newest->payment_method ?: 'cash',
            'payment_instructions' => (string) $newest->payment_instructions,
            'rsvp_limit' => $newest->rsvp_limit,
            'tickets' => $newest->tickets->reject(fn (Ticket $ticket) => (bool) $ticket->is_pass)->map(fn (Ticket $ticket) => ['type' => $ticket->type, 'price' => (float) $ticket->price, 'quantity' => $ticket->quantity])->values()->all(),
            'copy_event' => UrlUtils::encodeId($newest->id),
            'copied_note' => __('messages.ticket_preset_copied_from', ['event' => $newest->translatedName() ?? $newest->name]),
        ];
    }

    /** @return array<string, string> */
    private function words(): array
    {
        return [
            'empty' => __('messages.ticket_presets_empty'),
            'default' => __('messages.ticket_preset_default'),
            'make_default' => __('messages.ticket_preset_make_default'),
            'edit' => __('messages.edit'),
            'remove' => __('messages.remove'),
            'name' => __('messages.name'),
            'how' => __('messages.ticket_preset_how'),
            'kind_rsvp' => __('messages.free_registration'),
            'kind_tickets' => __('messages.sell_tickets'),
            'kind_none' => __('messages.not_needed'),
            'no_kind' => __('messages.ticket_preset_no_kind'),
            'price' => __('messages.price'),
            'quantity' => __('messages.quantity'),
            'type' => __('messages.type'),
            'type_placeholder' => __('messages.ticket_type_placeholder'),
            'required' => __('messages.required'),
            'unlimited' => __('messages.unlimited'),
            'add_type' => __('messages.ticket_preset_add_type'),
            'price_help' => __('messages.ticket_preset_price_help'),
            'payment' => __('messages.payment'),
            'currency' => __('messages.currency'),
            'instructions' => __('messages.payment_instructions'),
            'limit' => __('messages.ticket_preset_limit'),
            'done' => __('messages.done'),
            'free' => __('messages.free'),
            'untitled' => __('messages.ticket_preset_untitled'),
            'price_needed' => __('messages.ticket_preset_price_needed'),
            'passes_only' => __('messages.ticket_preset_passes'),
            'saved_with' => __('messages.ticket_preset_saved_with_schedule'),
            'switch_needs_preset' => __('messages.ticket_preset_team_needs_presets'),
            'switch_needs_kind' => __('messages.ticket_preset_needs_kind', ['preset' => ':preset']),
            'switch_bar_on' => __('messages.ticket_presets_team_bar_on'),
            'switch_bar_off' => __('messages.ticket_presets_team_bar_off'),
        ];
    }
}
