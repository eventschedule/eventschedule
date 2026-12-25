<?php

namespace App\Http\Controllers;

use App\Models\DiscoveryHiddenSchedule;
use App\Models\Event;
use App\Models\FederatedEvent;
use App\Models\FederationClicksDaily;
use App\Models\Role;
use App\Queries\Events\DiscoverableEvents;
use App\Queries\Events\EventConstraints;
use App\Services\Admin\AdminReauthUtils;
use App\Services\Admin\AuditService;
use App\Services\Events\EventProvenance;
use App\Services\Events\ScheduleForEvent;
use App\Services\Marketing\BrowseWall;
use App\Services\Marketing\DiscoveryWalls;
use App\Services\Marketing\SiteSearch;
use App\Utils\UrlUtils;
use App\View\Marketing\BrowsePage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Finding events across the whole site (/search, /browse), and a platform admin's say over what is
 * found: hiding an event, a schedule or another site's listing, from the page it stands on.
 */
class DiscoveryController extends Controller
{
    /** The session key a homepage discovery note waits under for discoveryControls(). */
    private const HOME_NOTICE = 'discovery_notice_home';

    /**
     * Search page
     */
    public function search(Request $request)
    {
        // ?q[]=x is a list, which trim() dies on: a 500 on a public page.
        $query = is_string($request->input('q')) ? trim($request->input('q')) : '';
        $found = SiteSearch::find($query);

        return view('marketing.search', [
            'query' => $query,
            'searched' => strlen($query) >= 2,
            'schedules' => $found['schedules'],
            'events' => $found['events'],
            // The date, time, place and source host exactly as /browse's posters from other sites
            // word them, each with its blurb.
            'networkCards' => BrowseWall::remote($found['networkEvents'])['tiles'],
        ]);
    }

    /**
     * Browse page - highlights upcoming public events across the platform.
     */
    public function browse(Request $request)
    {
        $isAdmin = auth()->check() && auth()->user()->isAdmin();

        // Normalise every filter to a scalar BEFORE the query. filled() is true for an array too,
        // so ?country[]=US used to reach strtoupper(array) - a TypeError, i.e. a 500 on this
        // public page.
        $scalar = fn (string $key) => is_scalar($request->input($key)) ? trim((string) $request->input($key)) : '';

        $federatedCountry = strtoupper($scalar('country'));
        // Everything one site publishes here: installs' "See your listings" and the review screen.
        $federatedInstance = $scalar('instance');
        $show = $scalar('show');
        // `language`, not `lang`: ?lang= also sets the page's own language for a guest
        // (SetUserLanguage). An old link's `lang` is read only beside `show` or `instance`, where
        // it can only have meant the filter.
        $federatedLanguage = $scalar('language') !== ''
            ? $scalar('language')
            : ($show !== '' || $federatedInstance !== '' ? $scalar('lang') : '');

        // "From other sites": asked for, or implied by any of its filters or its page size.
        $networkView = $show === 'network'
            || $federatedInstance !== '' || $federatedCountry !== '' || $scalar('language') !== ''
            || $request->has('federated_limit');

        return view('marketing.daylight.browse', BrowsePage::data(
            isAdmin: $isAdmin,
            networkView: $networkView,
            federatedCountry: $federatedCountry,
            federatedLanguage: $federatedLanguage,
            federatedInstance: $federatedInstance,
            askedLimit: (int) $request->input('federated_limit', BrowseWall::LIMIT),
        ));
    }

    /**
     * Record a click sent out to a federated instance.
     *
     * Fired by a beacon rather than by routing the link through a redirect: the
     * card's href must stay a direct, followable link to the origin, because that
     * backlink IS what federation offers operators. A tracking redirect would point
     * the link at this domain and quietly destroy it.
     */
    public function federatedClick(Request $request, string $hash)
    {
        abort_unless(config('app.is_nexus'), 404);

        // Resolved through listable() so counts cannot be inflated by posting hashes for
        // listings that are blocked, expired, or from an unapproved instance.
        $event = FederatedEvent::listable()
            ->whereKey(UrlUtils::decodeId($hash))
            ->first();

        if ($event) {
            FederationClicksDaily::incrementClick($event->federated_instance_id);
        }

        return response()->noContent();
    }

    /**
     * Block or unblock a federated listing from the browse page.
     *
     * Lives here rather than on AdminFederationController because /browse is served
     * from the base domain, while the admin routes sit behind the app-subdomain group:
     * posting there gets 302'd by RedirectToAppSubdomain, which browsers replay as GET
     * (405). Same shape as toggleEventDiscovery below, which solves this for local events.
     *
     * Being outside the admin route group means EnsureUserIsAdmin never runs, and isAdmin()
     * alone knows nothing about the password re-confirmation window - so this action, a
     * verbatim duplicate of the in-gate AdminFederationController::blockEvent(), would
     * otherwise be the one way to moderate the platform without a current confirmation.
     * Ask AdminReauthUtils directly instead. The session reaches here because
     * AppServiceProvider::defaultHostedSessionDomain() scopes the cookie to the base domain.
     */
    public function toggleFederatedBlock(string $hash)
    {
        abort_unless(config('app.is_nexus'), 404);
        abort_unless(auth()->check() && auth()->user()->isAdmin(), 403);

        if (! AdminReauthUtils::isCurrent(request()->session())) {
            return back()->with('error', __('messages.admin_confirm_password'));
        }

        $listing = FederatedEvent::findOrFail(UrlUtils::decodeIdOrFail($hash));
        $listing->isBlocked() ? $listing->unblock() : $listing->block();

        AuditService::log(
            AuditService::ADMIN_FEDERATION_BLOCK_EVENT,
            auth()->id(),
            'FederatedEvent',
            $listing->id,
            null,
            ['blocked' => $listing->isBlocked()],
            $listing->isBlocked() ? 'Blocked federated listing' : 'Unblocked federated listing',
        );

        return back()->with('message', __('messages.saved'));
    }

    /**
     * Hide or unhide a local event from the browse wall.
     *
     * Same gate reasoning as toggleFederatedBlock above: served from the base domain, outside the
     * admin route group, so the re-confirmation window has to be checked by hand.
     */
    public function toggleEventDiscovery(Request $request, string $hash)
    {
        abort_unless(auth()->check() && auth()->user()->isAdmin(), 403);

        if (! AdminReauthUtils::isCurrent($request->session())) {
            return $this->discoveryRefused($request);
        }

        $event = Event::findOrFail(UrlUtils::decodeIdOrFail($hash));
        // The pills and Undo say which state they want, so a double press cannot flip it back; a
        // post that does not say still flips, as this action always has.
        $event->is_hidden_from_discovery = $request->has('hide')
            ? $request->boolean('hide')
            : ! $event->is_hidden_from_discovery;
        $event->save();

        // The save() above already busts it through Event's saved hook. Repeated here because
        // this button is rendered ON the cached page: the redirect below re-renders the wall
        // immediately, and a stale one would show the badge and the flash contradicting each
        // other and flip the event back the next time it is clicked.
        DiscoveryWalls::forget();

        AuditService::log(
            'event.toggle_discovery',
            auth()->id(),
            Event::class,
            $event->id,
            null,
            ['is_hidden_from_discovery' => $event->is_hidden_from_discovery],
        );

        $said = $event->is_hidden_from_discovery
            ? 'Event hidden from discovery'
            : 'Event restored to discovery';

        return $this->backToDiscovery($request, 'message', $said, [
            'undo' => [
                'action' => route('marketing.discovery.toggle', $event->hashedId()),
                'hide' => ! $event->is_hidden_from_discovery,
            ],
        ]);
    }

    /**
     * Hide or unhide every event FROM a schedule (EventConstraints::constrainFromSchedule()) on the homepage,
     * /browse, /search, /for-talent and the global sitemap, and the schedule from /search's
     * schedule results. Its own pages are not touched.
     *
     * The same gate as toggleEventDiscovery() and for the same reason. Not a flip: the form says
     * hide=1 or hide=0, so a double press, or Undo pressed twice, lands where it was meant to.
     * The row lives in its own table, whose write fires no model hook, so the wall's cache is
     * dropped here by hand.
     */
    public function toggleScheduleDiscovery(Request $request, string $hash)
    {
        abort_unless(auth()->check() && auth()->user()->isAdmin(), 403);

        if (! AdminReauthUtils::isCurrent($request->session())) {
            return $this->discoveryRefused($request);
        }

        $role = Role::findOrFail(UrlUtils::decodeIdOrFail($hash));
        $hide = $request->boolean('hide');

        if ($hide) {
            DiscoveryHiddenSchedule::firstOrCreate(['role_id' => $role->id]);
        } else {
            DiscoveryHiddenSchedule::where('role_id', $role->id)->delete();
        }

        DiscoveryWalls::forget();

        AuditService::log(
            AuditService::ADMIN_DISCOVERY_HIDE_SCHEDULE,
            auth()->id(),
            'Role',
            $role->id,
            null,
            ['hidden' => $hide],
            $hide ? 'Hid a schedule from discovery' : 'Restored a schedule to discovery',
        );

        // What the press moved: its upcoming events that discovery would otherwise list. Counted
        // with the hidden schedules left in, so the number is the same before and after the write.
        $count = EventConstraints::constrainFromSchedule(DiscoverableEvents::upcoming(hiddenSchedulesToo: true), $role->id)
            ->where('is_hidden_from_discovery', false)
            ->count();
        $events = $count === 1 ? '1 upcoming event' : $count.' upcoming events';

        $said = match (true) {
            $hide && $count > 0 => $events.' from '.$role->name.($count === 1 ? ' is' : ' are').' now hidden from the homepage, Browse and search.',
            $hide => $role->name.' is now hidden from the homepage, Browse and search. It has no upcoming events listed.',
            $count > 0 => $role->name.' is back on the homepage, Browse and search, with '.$events.'.',
            default => $role->name.' is back on the homepage, Browse and search.',
        };

        return $this->backToDiscovery($request, 'message', $said, [
            'undo' => [
                'action' => route('marketing.discovery.schedule', UrlUtils::encodeId($role->id)),
                'hide' => ! $hide,
            ],
            // The lasting way back: /search leaves a hidden schedule out even for an admin.
            'list' => $hide ? route('marketing.browse').'#hidden-schedules' : null,
        ]);
    }

    /**
     * A platform admin's pills for the homepage rail's cards, and the note left by the last one
     * pressed there, as HTML for the page to put in place.
     *
     * The homepage is served from the edge's one anonymous copy to everyone, signed-in visitors
     * included (docs/CACHING.md), so anything drawn for an admin on the server never reaches them.
     * The page asks here after it loads, when the browser holds es_signed_in (MarkSignedIn). Named
     * outside marketing.*, so CacheableMarketingResponse can never mark it public, and said
     * private besides. Each card's state is read now, not from the copy: the edge can show a card
     * for up to ten minutes after it was hidden, and its pill then offers the way back.
     */
    public function discoveryControls(Request $request)
    {
        $private = ['Cache-Control' => 'private, no-store'];

        // An ordinary signed-in visitor asks too (the cookie does not say who is an admin). Their
        // flash is kept for the page it was meant for.
        $request->session()->reflash();

        if (! $request->user()?->isAdmin()) {
            return response()->noContent(204, $private);
        }

        $ids = collect(explode(',', (string) $request->query('events')))
            ->take(30)
            ->map(fn ($hash) => UrlUtils::decodeId(trim($hash)))
            ->filter()
            ->all();

        $events = Event::with(['roles', 'creatorRole'])->whereIn('id', $ids)->get();
        $cardRoles = $events->mapWithKeys(fn (Event $event) => [$event->id => (new ScheduleForEvent($event))->getViewableRole()]);
        $hiddenSchedules = DiscoveryHiddenSchedule::whereIn('role_id', $cardRoles->filter()->pluck('id'))
            ->pluck('role_id')
            ->flip();

        $cards = [];

        foreach ($events as $event) {
            $cardRole = $cardRoles[$event->id];
            // Offered only where hiding the schedule takes this card away: never a curator's listing.
            $schedule = $cardRole && (new EventProvenance($event))->isFromSchedule($cardRole) ? $cardRole : null;
            $scheduleHidden = $schedule && $hiddenSchedules->has($schedule->id);

            $cards[$event->hashedId()] = [
                'html' => view('marketing.partials.home-discovery-pills', [
                    'event' => $event,
                    'schedule' => $schedule,
                    'scheduleHidden' => $scheduleHidden,
                ])->render(),
                'dim' => $event->is_hidden_from_discovery || $scheduleHidden,
            ];
        }

        $notice = $request->session()->pull(self::HOME_NOTICE);

        return response()->json([
            'cards' => (object) $cards,
            'notice' => is_array($notice) ? view('marketing.partials.home-discovery-notice', ['notice' => $notice])->render() : null,
        ], 200, $private);
    }

    /**
     * Where a discovery pill returns the admin to: a fixed page for each anchor the forms send,
     * never the Referer. back() reads the Referer and then the session's last page, and the hosted
     * session is shared with the app's subdomains, so without one it could land on the admin
     * area. A post that names no anchor goes back() as it always has.
     */
    private function discoveryTarget(Request $request): ?string
    {
        return match ($request->input('anchor')) {
            'discover' => route('marketing.index').'#discover',
            'events' => route('marketing.browse').'#events',
            'hidden-events' => route('marketing.browse').'#hidden-events',
            'hidden-schedules' => route('marketing.browse').'#hidden-schedules',
            default => null,
        };
    }

    /**
     * Back to where the pill was pressed, with the flash /browse has always printed ($key) and the
     * notice the homepage and /browse's sections print: $said, plus Undo or a link, and the anchor
     * it was pressed at ('at'), so the section the page lands on is the one that says it.
     */
    private function backToDiscovery(Request $request, string $key, string $said, array $notice): RedirectResponse
    {
        $target = $this->discoveryTarget($request);

        // The homepage is the edge's anonymous copy, so nothing reads a flash there: the page asks
        // discoveryControls() for the note after it loads. Kept until that request takes it, not
        // flashed, because the page's own beacons reach the session first and would age a flash.
        if ($request->input('anchor') === 'discover') {
            $request->session()->put(self::HOME_NOTICE, $notice + ['text' => $said]);

            return redirect()->to($target);
        }

        return ($target ? redirect()->to($target) : back())
            ->with($key, $said)
            ->with('discovery_notice', $notice + ['text' => $said, 'at' => $target ? $request->input('anchor') : null]);
    }

    /**
     * A lapsed password confirmation. The homepage printed nothing at all for this, and /browse
     * said "to access the admin area" with no way to do it: the notice links to the confirm page,
     * which returns through url.intended to the place the pill was pressed.
     */
    private function discoveryRefused(Request $request): RedirectResponse
    {
        $target = $this->discoveryTarget($request);

        if ($target) {
            $request->session()->put('url.intended', $target);
        }

        return $this->backToDiscovery($request, 'error', __('messages.admin_confirm_password'), [
            'text' => 'Confirm your password to hide or restore events, then press the button again.',
            'bad' => true,
            'confirm' => route('admin.password.confirm.show'),
        ]);
    }
}
