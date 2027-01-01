<?php

namespace App\Services\Dashboard;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Utils\UrlUtils;

/**
 * A person's setup guide (SetupGuide) on one page: which shape of it belongs there, and what the
 * component, the sidebar's line and the dashboard's suggestions are told.
 *
 * TWO QUESTIONS, ASKED SEPARATELY. state() is "what does this person's guide say", independent of
 * the page; surface() is "which shape, if any, belongs on this page". They are split because
 * the layout's view composer runs after the page body has rendered, so anything that needs the
 * guide outside the layout (the dashboard, "Dismiss all", the publish redirect) must be able to
 * ask for it directly. "Dismiss all" is the one that matters: a guide it could not see would
 * have permanently dismissed the Next steps rows the guide was hiding, and silenced their mail.
 *
 * One of these serves a whole request (App\Support\CurrentSetupGuide), so the guide is resolved
 * once however many of its parts ask.
 */
final class SetupGuideOnPage
{
    /**
     * The only pages that can carry a shape. surface() reads this before it asks what the guide
     * says, so every other admin page costs the guide one ownership check (line()) and not the
     * half-dozen queries state() runs.
     */
    private const ROUTES = ['home', 'event.create', 'event.edit', 'event.clone', 'role.edit', 'role.audit_log', 'role.view_admin'];

    /** What state() answered, and the stored answers it was read from; null before it was asked. */
    private ?array $asked = null;

    public function __construct(
        private readonly SetupGuideVisit $visit,
        private readonly ?User $user,
    ) {}

    /**
     * What this person's guide says right now, or null when they have none to show.
     *
     * Kept until their stored answers change (every write puts them on the model in hand), or
     * until forget().
     */
    public function state(): ?array
    {
        $stored = [$this->user?->setup_guide, $this->user?->suggestions_off_at?->getTimestamp()];

        if (($this->asked['stored'] ?? null) !== $stored) {
            $this->asked = ['stored' => $stored, 'state' => SetupGuide::state($this->user, $this->visit)];
        }

        return $this->asked['state'];
    }

    /** Ask again: something the guide counts has changed within the same request. */
    public function forget(): void
    {
        $this->asked = null;
    }

    /**
     * Which shape belongs on this page: section, panel, strip, dock, pill, ring or none.
     *
     * An explicit list that defaults to none. "Every page of the schedule" would float the pill
     * over the seating designer, the box office and the scanner, and over the import list's own
     * "Add N events" button, which is exactly where the guide sends people.
     */
    public function surface(): string
    {
        $name = $this->visit->routeName;

        // By page first, and only then by what the guide says: most admin pages can never carry
        // a shape, and none of them should pay for resolving one. The installation's own admin
        // pages are refused by path as well as by name: the blog editor lives under /admin but
        // is named blog.*.
        if (! in_array($name, self::ROUTES, true) || $this->visit->installationPage) {
            return 'none';
        }

        $state = $this->state();

        if (! $state || ! empty($state['hidden'])) {
            return 'none';
        }

        if ($name === 'home') {
            return 'section';
        }

        // Everything else is a page of ONE schedule, and the guide keeps to its own.
        if ($this->visit->subdomain !== $state['subdomain']) {
            return 'none';
        }

        if ($name === 'event.create') {
            return $state['live'] ? 'ring' : 'dock';
        }

        if (in_array($name, ['role.edit', 'event.edit', 'event.clone'], true)) {
            return 'ring';
        }

        if ($name === 'role.audit_log') {
            return 'pill';
        }

        if ($name !== 'role.view_admin') { // @phpstan-ignore notIdentical.alwaysFalse (kept for a route added to ROUTES later)
            return 'none';
        }

        $tab = $this->visit->tab;

        if ($tab === 'availability') {
            return 'ring';
        }

        if ($tab !== 'schedule') {
            return 'pill';
        }

        // The Schedule tab is where an event save and an import land, and so where the app
        // already says "that worked". The guide speaks there, in the page, and nowhere else on
        // that view: one stage rather than a panel, a pill and a toast.
        //
        // It speaks when the schedule has just gone live, and after every event that lands
        // while the page still wants events or has not been shared - which includes the save
        // that completes "add more events", whose forward button is then "Copy link".
        if ($state['celebrate'] || ($this->visit->landed() && in_array($state['current'], ['events', 'share'], true))) {
            return $this->visit->fromImport ? 'strip' : 'panel';
        }

        return 'pill';
    }

    /**
     * Whether the guide stands on this page with a step open, whose button is then the page's one
     * solid button.
     */
    public function asksHere(): bool
    {
        return in_array($this->surface(), ['section', 'panel'], true) && ($this->state()['current'] ?? null) !== null;
    }

    /**
     * The sidebar's line, asked on every admin page (SetupGuide::line()). A page that asked what
     * the guide says already is told the same thing again.
     */
    public function line(): ?array
    {
        if ($this->asked === null) {
            return SetupGuide::line($this->user, $this->visit);
        }

        $state = $this->state();

        return $state && empty($state['retired']) ? ['hidden' => ! empty($state['hidden'])] : null;
    }

    /**
     * What the component is handed: the state, the shape for this page, and every string it can
     * show. The strings go over raw, placeholders and all, and the component fills in the
     * schedule's and the event's names itself, each inside a bidi isolate, so a Hebrew name in an
     * English sentence (or the reverse) cannot reorder the words around it.
     */
    public function payload(array $state, string $surface): array
    {
        $route = $this->visit->routeName;

        // On the schedule's own form the social step points into the page, not at a reload of it
        // (which would ask about unsaved changes): role/edit's own jump opens Page content there.
        $urls = $state['urls'] ?? [];

        if (isset($urls['social']) && $route === 'role.edit' && $this->visit->subdomain === ($state['subdomain'] ?? null)) {
            $urls['social'] = '#links-tab-social_links';
        }

        return array_merge($state, [
            'urls' => $urls,
            'surface' => $surface,
            't' => SetupGuide::strings(),
            // The page that IS the current step shows "You are here" rather than a button back to
            // itself.
            'here' => $state['current'] === 'event' && $route === 'event.create',
            // Arriving from the wizard's save: the moment the schedule step is acknowledged.
            'arrived' => $surface === 'dock' && $this->visit->fromWizard,
            // An event (or an import) has just landed on the page.
            'saved' => in_array($surface, ['panel', 'strip'], true),
            // Its name, for "... is on your page". Asked for separately because the strip shows
            // the NEXT three events, and the one just added may be a fourth, months away.
            'landed' => $surface === 'panel' ? $this->latestName((int) $state['role_id']) : null,
            // Below 1280px the pill has no room, and only the Schedule tab keeps a chip.
            'chip' => $surface === 'pill' && $route === 'role.view_admin'
                && $this->visit->tab === 'schedule' && ! $state['quiet'],
            'locale' => app()->getLocale(),
            // This install's own copy: never a CDN.
            'confetti' => asset('vendor/canvas-confetti/confetti.browser.min.js'),
        ]);
    }

    /**
     * Whether the page's success toast should stay quiet because the guide is about to say the
     * same thing: arriving at the first-event form from the wizard, and the going-live view.
     * The session flash itself is never removed before this point, so a test asserting on the
     * redirect still sees it.
     */
    public function speaksForToast(): bool
    {
        $surface = $this->surface();

        if ($surface === 'dock') {
            return $this->visit->fromWizard;
        }

        // Only for the redirect that brought the event the panel is about. The panel also shows
        // on any first visit to the Schedule tab after going live, and a toast that arrives with
        // that visit ("Schedule updated") is somebody else's news: the panel does not say it.
        return in_array($surface, ['panel', 'strip'], true) && $this->visit->landed();
    }

    /** Whether saving or publishing just made this user's guide schedule live for the first time. */
    public function shouldCelebrate(Role $role): bool
    {
        $this->forget();
        $state = $this->state();

        return $state
            && empty($state['hidden'])
            && $state['role_id'] === (int) $role->id
            && $state['celebrate'];
    }

    /**
     * The dashboard's suggestions, minus the ones the guide speaks for. The dashboard has ONE
     * card for "what next", and inside one card a second voice asking the guide's own question
     * (or one it has just been answered) reads as the app not listening.
     *
     *   - "No tickets needed" is an answer, for good: that schedule's tickets row never comes
     *     back, guide or no guide (SetupGuide::declinedTicketsFor()).
     *   - A HIDDEN guide holds every row about its schedule. Hiding it used to release the rows
     *     it was holding back, so the thing just dismissed was replaced on the spot. Nothing is
     *     written as dismissed: when the guide's 30 days are up the schedule is suggested to
     *     like any other, and no reminder email is silenced by hiding a widget. The stub does
     *     not re-check ownership, so somebody who handed the schedule on but still edits it
     *     loses those rows until then; the check would cost a query on every dashboard load.
     *   - A SHOWING guide holds what it is asking, or has been answered: every "add or publish
     *     an event" row before the schedule is live; "add your next date" while its "Add more
     *     events" step is open; and the tickets row whatever state its tickets step is in. The
     *     guide ticks that step for an event that takes sign-ups, which the suggestion does not
     *     count, so held only while the step was open it came back under the tick. A row saying
     *     people are waiting to buy always gets through: the guide does not know to say that.
     *
     * "Dismiss all" goes through this too, so it never dismisses a row nobody was shown.
     */
    public function withoutCoveredSteps($items)
    {
        if ($declined = SetupGuide::declinedTicketsFor($this->user)) {
            $schedule = UrlUtils::encodeId($declined);

            $items = $items->reject(fn ($item) => $item['type'] === 'next_step_tickets'
                && ($item['dismiss_schedule'] ?? null) === $schedule)->values();
        }

        $state = $this->state();

        if (! $state) {
            return $items;
        }

        $schedule = UrlUtils::encodeId($state['role_id']);

        if (! empty($state['hidden'])) {
            return $items->reject(fn ($item) => ($item['dismiss_schedule'] ?? null) === $schedule)->values();
        }

        $events = $state['steps']['events'] ?? null;
        $covered = match (true) {
            ! $state['live'] => ['next_step_first_event', 'next_step_publish_event', 'next_step_next_event'],
            $events && ! $events['done'] && ! $events['skipped'] => ['next_step_next_event'],
            default => [],
        };

        return $items->reject(function ($item) use ($schedule, $covered, $state) {
            if (($item['dismiss_schedule'] ?? null) !== $schedule) {
                return false;
            }

            if ($item['type'] === 'next_step_tickets') {
                return isset($state['steps']['tickets']) && empty($item['waiting']);
            }

            // The guide asks for the accounts itself, in every state of its step: skipped there is
            // "not now", and the dashboard asking again the same day would be a nag.
            if ($item['type'] === 'next_step_social') {
                return isset($state['steps']['social']);
            }

            return in_array($item['type'], $covered, true);
        })->values();
    }

    /** The name of the event most recently added to the schedule's public page. */
    private function latestName(int $roleId): ?string
    {
        $name = Event::query()
            ->join('event_role', 'event_role.event_id', '=', 'events.id')
            ->where('event_role.role_id', $roleId)
            ->where(fn ($q) => $q->whereColumn('event_role.role_id', 'events.creator_role_id')
                ->orWhere('event_role.is_accepted', true))
            ->where('events.is_draft', false)
            ->where('events.is_private', false)
            ->where('events.is_internal', false)
            ->whereNull('events.appointment_type_id')
            ->orderByDesc('events.id')
            ->value('events.name');

        return $name === null ? null : (string) $name;
    }
}
