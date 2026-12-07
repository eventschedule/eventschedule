<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Models\VendorMap;
use App\Models\VendorMapArea;
use App\Models\VendorMapOccupant;
use App\Models\VendorMapSpot;
use App\Services\Accounts\GuestAccountService;
use App\Services\VendorMaps\VendorMapClaims;
use App\Services\VendorMaps\VendorMapKinds;
use App\Services\VendorMaps\VendorMapOccupancy;
use App\Services\VendorMaps\VendorMapPresenter;
use App\Services\VendorMaps\VendorMapSchematic;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The vendor link of a vendor map: everything its page is given, what a vendor's home and the "Not
 * coming" page say, which page a request is made for and which stall it may name, before they left
 * VendorSpotController (docs/REFACTOR_PLAN.md, lane C2). VendorSpotClaimTest and
 * VendorSpotAccountTest hold the rules a vendor meets.
 */
class VendorSpotPageCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private Role $market;

    private VendorMap $map;

    private Event $event;

    /** @var array<string, VendorMapSpot> */
    private array $spots = [];

    private User $vendor;

    private Role $page;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.hosted' => false, 'services.google.client_id' => null]);
        Http::preventStrayRequests();
        Storage::fake(config('filesystems.default'));
        $this->withoutMiddleware(ThrottleRequests::class);
        // A Wednesday, noon in New York.
        $this->travelTo(Carbon::parse('2030-06-05 16:00:00', 'UTC'));

        $owner = $this->createOwner();
        $owner->update(['name' => 'Dana Levi']);
        $this->market = $this->createRole($owner, 'venue', ['name' => 'Riverside', 'language_code' => 'en', 'timezone' => 'America/New_York']);
        $this->event = $this->createRecurringEvent($this->market, [
            'name' => 'Friday market', 'days_of_week' => '0000010', 'recurring_frequency' => 'weekly',
            'starts_at' => '2030-05-03 12:00:00', 'creator_role_id' => $this->market->id,
        ]);
        $this->map = VendorMap::create(['role_id' => $this->market->id, 'kind' => 'market', 'event_id' => $this->event->id, 'width' => 1000, 'height' => 700]);
        $this->map->ensureClaimToken();
        $area = VendorMapArea::create(['vendor_map_id' => $this->map->id, 'name' => 'North', 'sort_order' => 0]);
        foreach (['12', '13', '14', '15'] as $i => $label) {
            $this->spots[$label] = VendorMapSpot::create(['vendor_map_id' => $this->map->id, 'label' => $label, 'x' => 100 + $i * 90, 'y' => 100, 'w' => 70, 'h' => 50, 'area_id' => $label === '12' ? $area->id : null]);
        }

        $this->vendor = $this->createOwner();
        $this->vendor->update(['name' => 'Avi Cohen']);
        $this->page = $this->createRole($this->vendor, 'talent', ['name' => "Avi's Bread"]);
    }

    private function row(string $spot, array $attrs = [], string $status = 'approved'): VendorMapOccupant
    {
        $row = new VendorMapOccupant($attrs + ['vendor_map_id' => $this->map->id, 'spot_id' => $this->spots[$spot]->id, 'event_date' => '*', 'kind' => 'present']);
        $row->status = $status;
        $row->decided_at = now();
        $row->save();

        return $row->fresh();
    }

    private function url(string $route = 'vendor_map.claim'): string
    {
        return route($route, ['subdomain' => $this->market->subdomain, 'token' => $this->map->fresh()->claim_token]);
    }

    private function claim(array $over = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->vendor)->postJson($this->url('vendor_map.claim.submit'), $over + [
            'action' => 'claim', 'spot' => $this->spots['12']->id, 'name' => "Avi's Bread", 'categories' => ['bread'], 'sells' => 'Sourdough', 'every' => true,
        ]);
    }

    private function props(?User $as = null): array
    {
        $as ? $this->actingAs($as) : auth()->logout();
        $html = $this->get($this->url())->assertOk()->getContent();
        preg_match('#<script type="application/json" id="vendor-claim-props">(.*?)</script>#s', $html, $m);
        $this->assertNotEmpty($m, 'the page carries its props');

        return json_decode($m[1], true);
    }

    /** As JSON reads it back. */
    private function asJson(mixed $value): mixed
    {
        return json_decode(json_encode($value), true);
    }

    private function day(string $date): array
    {
        return ['date' => $date, 'label' => Carbon::parse($date)->translatedFormat('l j F')];
    }

    public function test_everything_the_page_is_given(): void
    {
        $held = $this->row('13', ['vendor_role_id' => $this->page->id, 'sells' => 'Not shown', 'categories' => ['bread']]);
        $this->row('14', ['placeholder_name' => 'A name only', 'sells' => 'Honey', 'categories' => ['honey']]);
        $other = $this->createRole($this->createOwner(), 'talent', ['name' => 'Asked']);
        $this->row('15', ['vendor_role_id' => $other->id, 'user_id' => $other->user_id], 'pending');
        // Asked of 12 by the viewer, which is not "somebody asked".
        $mine = $this->createRole($this->vendor, 'talent', ['name' => 'Second page']);
        $this->row('12', ['vendor_role_id' => $mine->id, 'user_id' => $this->vendor->id], 'pending');

        $guest = $this->props();
        $spot = fn (string $label, array $says) => $says + ['id' => $this->spots[$label]->id, 'label' => $label, 'area' => null, 'name' => null, 'page' => false, 'mine' => false, 'sells' => null, 'categories' => [], 'waiting' => false];
        $by = fn (array $props) => array_combine(array_column($props['spots'], 'label'), $props['spots']);

        $this->assertEquals([
            '12' => $spot('12', ['area' => 'North', 'waiting' => true]),
            '13' => $spot('13', ['name' => "Avi's Bread", 'page' => true]),
            '14' => $spot('14', ['name' => 'A name only', 'sells' => 'Honey', 'categories' => ['honey']]),
            '15' => $spot('15', ['waiting' => true]),
        ], $by($guest));

        $map = VendorMap::find($this->map->id);
        $payload = VendorMapPresenter::publicPayload($this->market, $map, VendorMapOccupancy::currentDate($map));
        $this->assertEquals($this->asJson($payload), $guest['map']);
        $this->assertEquals($this->asJson(VendorMapSchematic::build($map, $payload)), $guest['schematic']);

        $at = ['subdomain' => $this->market->subdomain, 'token' => $map->claim_token];
        $rest = array_diff_key($guest, array_flip(['map', 'schematic', 'spots', 't', 'strings', 'categories', 'areaMap']));
        $this->assertEquals([
            'kind' => 'market',
            'dates' => array_map(fn ($week) => $this->day(Carbon::parse('2030-06-07')->addWeeks($week)->format('Y-m-d')), range(0, 11)),
            'multiDay' => false,
            'oneDay' => false,
            'marketName' => 'Riverside',
            'ownerFirstName' => 'Dana',
            'rtl' => false,
            'signedIn' => false,
            'userName' => null,
            'pages' => [],
            'home' => null,
            'waiting' => null,
            'error' => null,
            'google' => false,
            'turnstileSiteKey' => null,
            'honeypotField' => 'website',
            'storageKey' => 'vm-claim:'.substr(hash('sha256', $this->market->subdomain.'|'.$map->id), 0, 16),
            'terms' => null,
            'loginUrl' => app_url(route('login', [], false)),
            'publicUrl' => VendorMapPresenter::publicUrl($this->market),
            'linkBack' => VendorMapPresenter::claimUrl($this->market, $map),
            'codeMinutes' => GuestAccountService::CODE_MINUTES,
            'urls' => [
                'submit' => route('vendor_map.claim.submit', $at, false),
                'photo' => route('vendor_map.claim.photo', $at, false),
                'home' => route('vendor_map.claim.home', $at, false),
            ],
        ], $rest);
        $this->assertEquals(VendorMapKinds::stringsFor('market'), $guest['strings']);
        $this->assertEquals(VendorMapKinds::categoryLabels('market'), $guest['categories']);
        $this->assertSame(['allAreas', 'tapArea', 'areaFree', 'zoomIn', 'zoomOut', 'map', 'results'], array_keys($guest['areaMap']));
        foreach ($guest['t'] as $key => $words) {
            $this->assertSame(__('messages.vm_claim_'.$key), $words);
        }
        $this->assertGreaterThan(80, count($guest['t']));

        // The vendor's own pages, and which stalls are theirs.
        $held->delete();
        $this->row('13', ['vendor_role_id' => $mine->id]);
        $seen = $this->props($this->vendor);
        $this->assertTrue($by($seen)['13']['mine']);
        $this->assertFalse($by($seen)['12']['waiting'], 'their own request does not stand in their way');
        $this->assertTrue($by($seen)['15']['waiting']);
        $this->assertTrue($seen['signedIn']);
        $this->assertSame('Avi Cohen', $seen['userName']);
        $this->assertEqualsCanonicalizing([["Avi's Bread", UrlUtils::encodeId($this->page->id)], ['Second page', UrlUtils::encodeId($mine->id)]], array_map(fn ($p) => [$p['name'], $p['id']], $seen['pages']));

        // A vendor whose page is gone is not named, and the stall is still theirs.
        Role::whereKey($mine->id)->update(['is_deleted' => true]);
        $gone = $by($this->props())['13'];
        $this->assertNull($gone['name']);
        $this->assertTrue($gone['page']);
    }

    public function test_what_the_page_is_given_on_the_hosted_install_and_for_a_one_day_event(): void
    {
        config(['app.hosted' => true, 'services.google.client_id' => 'x', 'app.allow_registration' => true]);
        $props = $this->props();
        $this->assertSame(['terms' => policy_url('terms'), 'privacy' => policy_url('privacy')], $props['terms']);
        $this->assertSame(public_registration_enabled(), $props['google']);

        config(['app.hosted' => false]);
        $this->event->forceFill(['days_of_week' => null, 'recurring_frequency' => null, 'starts_at' => '2030-06-20 12:00:00', 'duration' => 5])->save();
        $one = $this->props();
        $this->assertSame([false, true], [$one['multiDay'], $one['oneDay']]);
        $this->assertSame([$this->day('2030-06-20')], $one['dates']);

        $this->event->forceFill(['duration' => 60])->save();
        $several = $this->props();
        $this->assertSame([true, false], [$several['multiDay'], $several['oneDay']]);
    }

    public function test_what_the_link_says_of_a_request_held_for_google(): void
    {
        $this->actingAs($this->vendor)->withSession(['vendor_claim_error' => 'Somebody was quicker']);
        $this->assertSame('Somebody was quicker', $this->props($this->vendor)['error']);

        $this->row('12', ['vendor_role_id' => $this->page->id, 'user_id' => $this->vendor->id], 'pending');
        $this->assertFalse($this->props($this->vendor)['waiting']['justSent']);
        $this->withSession(['vendor_claim_sent' => true]);
        $this->assertTrue($this->props($this->vendor)['waiting']['justSent']);
    }

    private function share(string $label, string $sentence = 'vm_claim_share_text_day'): array
    {
        return [
            'url' => VendorMapPresenter::publicUrl($this->market).'?s='.$label,
            'text' => __('messages.'.$sentence, ['day' => 'Friday', 'name' => 'Riverside', 'spot' => VendorMapKinds::say('market', 'spot', ['number' => $label])]),
        ];
    }

    public function test_a_request_that_waits(): void
    {
        $answer = $this->claim(['page' => UrlUtils::encodeId($this->page->id)])->assertOk()->json();
        $waiting = [
            'justSent' => true,
            'spotId' => $this->spots['12']->id,
            'spot' => VendorMapKinds::say('market', 'spot', ['number' => '12']),
            'pageUrl' => $this->page->getGuestUrl(),
            'pageName' => "Avi's Bread",
            'share' => $this->share('12'),
        ];
        $this->assertEquals(['waiting' => $waiting], $answer);
        $this->assertEquals(['justSent' => false] + $waiting, $this->props($this->vendor)['waiting']);

        // Asked under another of their pages: still theirs. The newest is the one shown.
        VendorMapOccupant::query()->delete();
        $this->row('13', ['vendor_role_id' => $this->page->id], 'pending');
        $this->assertSame($this->spots['13']->id, $this->props($this->vendor)['waiting']['spotId']);
        $this->row('14', ['user_id' => $this->vendor->id, 'placeholder_name' => 'By name'], 'pending');
        $shown = $this->props($this->vendor)['waiting'];
        $this->assertSame([$this->spots['14']->id, null, null], [$shown['spotId'], $shown['pageUrl'], $shown['pageName']]);
        $this->assertNull($this->props($this->createOwner())['waiting']);

        VendorMapOccupant::query()->delete();
        $this->row('13', ['vendor_role_id' => $this->page->id], 'pending');
        Role::whereKey($this->page->id)->update(['is_deleted' => true]);
        VendorMapOccupant::query()->update(['user_id' => $this->vendor->id]);
        $this->assertNull($this->props($this->vendor)['waiting']['pageUrl']);
    }

    public function test_the_vendors_home(): void
    {
        $season = $this->row('12', ['vendor_role_id' => $this->page->id, 'sells' => 'Sourdough', 'categories' => ['bread']]);
        // Not coming on the second Friday; another vendor's absence, and a day past the four shown.
        $this->row('12', ['vendor_role_id' => $this->page->id, 'kind' => 'absent', 'event_date' => '2030-06-14']);
        $other = $this->createRole($this->createOwner(), 'talent');
        $this->row('12', ['vendor_role_id' => $other->id, 'kind' => 'absent', 'event_date' => '2030-06-21']);

        $this->assertEquals([
            'spotId' => $this->spots['12']->id,
            'spot' => VendorMapKinds::say('market', 'spot', ['number' => '12']),
            'label' => '12',
            'name' => "Avi's Bread",
            'pageUrl' => $this->page->getGuestUrl(),
            'every' => __('messages.vm_claim_every_day_at', ['day' => 'Friday', 'name' => 'Riverside']),
            'sells' => 'Sourdough',
            'categories' => ['bread'],
            'dates' => [
                $this->day('2030-06-07') + ['absent' => false],
                $this->day('2030-06-14') + ['absent' => true],
                $this->day('2030-06-21') + ['absent' => false],
                $this->day('2030-06-28') + ['absent' => false],
            ],
            'share' => $this->share('12'),
        ], $this->props($this->vendor)['home']);
        $this->assertNull($this->props($this->vendor)['waiting']);

        // Moved elsewhere for a day: coming.
        VendorMapClaims::move($this->map, $season, $this->spots['13'], '2030-06-28');
        $this->assertFalse($this->props($this->vendor)['home']['dates'][3]['absent']);

        // A market on two days of the week has no day of its own.
        $this->event->forceFill(['days_of_week' => '0100010'])->save();
        $two = $this->props($this->vendor)['home'];
        $this->assertSame(VendorMapKinds::say('market', 'every_date'), $two['every']);
        $this->assertSame($this->share('12', 'vm_claim_share_text'), $two['share']);
        $this->event->forceFill(['days_of_week' => '0000010'])->save();

        // Closed to new vendors, the home is still theirs; a retired stall is nobody's home.
        $this->map->forceFill(['claims_open' => false])->save();
        $this->assertSame('12', $this->props($this->vendor)['home']['label']);
        $this->map->forceFill(['claims_open' => true])->save();
        $this->spots['12']->forceFill(['retired_at' => now()])->save();
        $this->assertNull($this->props($this->vendor)['home']);
    }

    public function test_the_home_shuts_with_the_map_and_its_event(): void
    {
        $this->row('12', ['vendor_role_id' => $this->page->id]);
        $act = fn () => $this->actingAs($this->vendor)->postJson($this->url('vendor_map.claim.home'), ['action' => 'present', 'date' => '2030-06-07']);

        $act()->assertOk();
        $act2 = fn (array $fields) => $this->actingAs($this->vendor)->postJson($this->url('vendor_map.claim.home'), $fields);
        $act2(['action' => 'absent', 'date' => ['2030-06-07']])->assertStatus(422)->assertJsonPath('errors.date.0', __('messages.vm_claim_pick_date'));
        // Twelve market days ahead, and no further.
        $act2(['action' => 'absent', 'date' => '2030-08-23'])->assertOk();
        $act2(['action' => 'absent', 'date' => '2030-08-30'])->assertStatus(422);

        $this->event->forceFill(['is_cancelled' => true])->save();
        $act()->assertStatus(410)->assertExactJson(['message' => __('messages.vm_claim_link_closed'), 'closed' => true]);
        $this->event->forceFill(['is_cancelled' => false])->save();
        $this->map->forceFill(['enabled' => false])->save();
        $act()->assertStatus(410);
    }

    public function test_the_not_coming_page(): void
    {
        $season = $this->row('12', ['vendor_role_id' => $this->page->id]);
        $this->row('12', ['vendor_role_id' => $this->page->id, 'kind' => 'absent', 'event_date' => '2030-06-14']);
        $this->row('13', ['vendor_role_id' => $this->page->id, 'kind' => 'absent', 'event_date' => '2030-06-21']);
        $other = $this->createRole($this->createOwner(), 'talent');
        $this->row('12', ['vendor_role_id' => $other->id, 'kind' => 'absent', 'event_date' => '2030-06-28']);
        $at = fn (VendorMapOccupant $row) => ['subdomain' => $this->market->subdomain, 'occupant' => UrlUtils::encodeId($row->id), 'hash' => $row->stateHash()];

        $data = $this->get(route('vendor_map.away', $at($season)))->assertOk()->original->getData();
        $this->assertSame($this->market->id, $data['role']->id);
        $this->assertSame($this->map->id, $data['map']->id);
        $this->assertSame($season->id, $data['row']->id);
        $this->assertSame(VendorMapKinds::say('market', 'spot', ['number' => '12']), $data['spotLabel']);
        $this->assertSame([
            $this->day('2030-06-07') + ['absent' => false],
            $this->day('2030-06-14') + ['absent' => true],
            $this->day('2030-06-21') + ['absent' => false],
            $this->day('2030-06-28') + ['absent' => false],
        ], $data['dates']);
        $this->assertSame('Dana', $data['ownerFirstName']);
        $this->assertSame(route('vendor_map.away.submit', $at($season)), $data['action']);

        // A name with no page: its own absences are the nameless ones.
        $name = $this->row('14', ['placeholder_name' => 'A name only']);
        $this->row('14', ['kind' => 'absent', 'event_date' => '2030-06-07', 'placeholder_name' => 'A name only']);
        $this->assertTrue($this->get(route('vendor_map.away', $at($name)))->original->getData()['dates'][0]['absent']);
        $this->post(route('vendor_map.away.submit', $at($name)), ['dates' => ['2030-06-14']])->assertSessionHas('vm_status', 'absent');
        $mark = VendorMapOccupant::where('spot_id', $this->spots['14']->id)->where('event_date', '2030-06-14')->sole();
        $this->assertSame(['absent', 'vendor', null], [$mark->kind, $mark->note, $mark->vendor_role_id]);

        $this->post(route('vendor_map.away.submit', $at($season)), ['dates' => ['2030-07-05']])->assertSessionHas('error', __('messages.vm_claim_pick_date'));

        // A link that no longer speaks for a stall.
        $stale = fn (array $at) => $this->assertSame('vendor-map.away-stale', $this->get(route('vendor_map.away', $at))->assertOk()->original->name());
        $dated = $this->row('15', ['vendor_role_id' => $this->page->id, 'event_date' => '2030-06-07']);
        $stale($at($dated));
        $stale($at($this->row('15', ['placeholder_name' => 'Waiting'], 'pending')));
        $stale(['occupant' => 'no-such-id'] + $at($season));
        $this->map->forceFill(['enabled' => false])->save();
        $stale($at($season));
        $this->map->forceFill(['enabled' => true])->save();
        $this->spots['12']->forceFill(['retired_at' => now()])->save();
        $stale($at($season));
        $this->spots['12']->forceFill(['retired_at' => null])->save();
        $this->event->forceFill(['is_draft' => true])->save();
        $stale($at($season));
    }

    /** Only the vendor's own mark is stamped as theirs. */
    public function test_an_absence_the_organizer_marked_stays_the_organizers(): void
    {
        $this->row('12', ['vendor_role_id' => $this->page->id]);
        $this->row('12', ['vendor_role_id' => $this->page->id, 'kind' => 'absent', 'event_date' => '2030-06-14', 'note' => 'organizer']);

        $this->actingAs($this->vendor)->postJson($this->url('vendor_map.claim.home'), ['action' => 'absent', 'date' => '2030-06-14'])->assertOk();
        $this->assertSame('organizer', VendorMapOccupant::where('event_date', '2030-06-14')->sole()->note);
    }

    public function test_the_page_a_request_is_made_for(): void
    {
        $askedAs = function (array $fields) {
            $this->claim($fields)->assertOk();
            $row = VendorMapOccupant::where('status', 'pending')->sole();

            return $row->vendor;
        };

        // One of theirs by that name, however it is written; a page they own is theirs to choose.
        $this->assertSame($this->page->id, $askedAs(['name' => 'AVIS bread'])->id);
        $this->assertSame($this->page->id, $askedAs(['name' => 'Whatever', 'page' => UrlUtils::encodeId($this->page->id)])->id);

        // A new one: asked for, or no page by that name. In the market's language and timezone.
        $new = $askedAs(['page' => 'new']);
        $this->assertNotSame($this->page->id, $new->id);
        $this->assertSame(["Avi's Bread", 'talent', $this->vendor->id, 'America/New_York', 'en'], [$new->name, $new->type, $new->user_id, $new->timezone, $new->language_code]);
        $this->assertSame('Pickles', $askedAs(['name' => 'Pickles'])->name);

        foreach (['no-such-id', UrlUtils::encodeId($this->market->id)] as $page) {
            $this->claim(['page' => $page])->assertStatus(422)->assertJsonPath('errors.page.0', __('messages.vm_claim_page_unavailable'));
        }
        Role::whereKey($this->page->id)->update(['is_deleted' => true]);
        $this->claim(['page' => UrlUtils::encodeId($this->page->id)])->assertStatus(422)->assertJsonPath('errors.page.0', __('messages.vm_claim_page_unavailable'));
    }

    public function test_the_stall_a_request_may_name(): void
    {
        $refused = fn (string $words, string $spot = '12') => $this->claim(['spot' => $this->spots[$spot]->id])->assertStatus(422)->assertJsonPath('errors.spot.0', __('messages.'.$words));

        $this->claim(['spot' => 0])->assertStatus(422)->assertJsonPath('errors.spot.0', __('messages.vm_claim_spot_gone'));
        $this->spots['15']->forceFill(['retired_at' => now()])->save();
        $refused('vm_claim_spot_gone', '15');

        $other = $this->createRole($this->createOwner(), 'talent');
        $this->row('13', ['vendor_role_id' => $other->id]);
        $refused('vm_claim_spot_has_page', '13');
        $this->row('14', ['vendor_role_id' => $other->id, 'user_id' => $other->user_id], 'pending');
        $refused('vm_claim_spot_waiting', '14');

        // A vendor there for one day, or away for one, holds nothing.
        $this->row('12', ['vendor_role_id' => $other->id, 'event_date' => '2030-06-07']);
        $this->row('12', ['vendor_role_id' => $other->id, 'event_date' => '2030-06-14', 'kind' => 'absent']);
        $this->claim()->assertOk();
        // Their own request, asked again.
        $this->claim(['sells' => 'Rye'])->assertOk();
        $this->assertSame('Rye', VendorMapOccupant::where('status', 'pending')->where('spot_id', $this->spots['12']->id)->sole()->sells);

        // At this market for the season already.
        VendorMapOccupant::where('status', 'pending')->delete();
        $this->row('12', ['vendor_role_id' => $this->page->id]);
        $refused('vm_claim_already_here');
    }

    public function test_the_photo_is_made_smaller_and_plain(): void
    {
        $send = fn (UploadedFile $file) => $this->actingAs($this->vendor)->post($this->url('vendor_map.claim.photo'), ['photo' => $file], ['Accept' => 'application/json']);
        $stored = fn () => array_values(array_filter(Storage::disk(config('filesystems.default'))->allFiles(), fn ($f) => str_contains($f, 'vendor-maps')));

        $send(UploadedFile::fake()->image('tall.png', 900, 3200))->assertOk();
        $send(UploadedFile::fake()->image('small.png', 300, 200))->assertOk();
        $sizes = array_map(function ($file) {
            $size = getimagesizefromstring(Storage::disk(config('filesystems.default'))->get($file));

            return [$size[0], $size[1], $size['mime']];
        }, $stored());
        sort($sizes);
        $this->assertSame([[300, 200, 'image/jpeg'], [450, 1600, 'image/jpeg']], $sizes);

        // A see-through picture lies on white.
        $clear = imagecreatetruecolor(10, 10);
        imagesavealpha($clear, true);
        imagefill($clear, 0, 0, imagecolorallocatealpha($clear, 0, 0, 0, 127));
        $path = tempnam(sys_get_temp_dir(), 'clear');
        imagepng($clear, $path);
        $before = $stored();
        $send(new UploadedFile($path, 'clear.png', 'image/png', null, true))->assertOk();
        $new = array_values(array_diff($stored(), $before));
        $im = imagecreatefromstring(Storage::disk(config('filesystems.default'))->get($new[0]));
        $this->assertGreaterThan(250, imagecolorat($im, 5, 5) & 0xFF);

        // Not a picture, and one that says it is bigger than the server would hold.
        $bytes = tempnam(sys_get_temp_dir(), 'torn');
        file_put_contents($bytes, "\xFF\xD8\xFF\xE0".str_repeat('x', 50));
        $send(new UploadedFile($bytes, 'torn.jpg', 'image/jpeg', null, true))->assertStatus(422)->assertJsonPath('errors.photo.0', __('messages.vm_claim_photo_failed'));
        $huge = file_get_contents($path);
        $huge = substr($huge, 0, 16).pack('NN', 60000, 60000).substr($huge, 24);
        file_put_contents($bytes, $huge);
        $send(new UploadedFile($bytes, 'huge.png', 'image/png', null, true))->assertStatus(422)->assertJsonPath('errors.photo.0', __('messages.vm_claim_photo_failed'));
    }

    /** A photo picked so long ago that it was cleaned up: the request goes without it. */
    public function test_a_photo_that_is_gone_does_not_hold_the_request_up(): void
    {
        $ref = $this->actingAs($this->vendor)->post($this->url('vendor_map.claim.photo'), ['photo' => UploadedFile::fake()->image('a.jpg', 30, 30)], ['Accept' => 'application/json'])->json('ref');
        $kept = $this->post($this->url('vendor_map.claim.photo'), ['photo' => UploadedFile::fake()->image('b.jpg', 30, 30)], ['Accept' => 'application/json'])->json('ref');
        Storage::disk(config('filesystems.default'))->delete(session('vendor_claim_photos')[$ref]);

        $this->claim(['photo' => $ref])->assertOk();
        $this->assertNull(VendorMapOccupant::where('status', 'pending')->sole()->photo_path);
        $this->assertArrayHasKey($ref, session('vendor_claim_photos'));

        // One that is there belongs to the request from then on.
        $this->claim(['photo' => $kept])->assertOk();
        $this->assertNotNull(VendorMapOccupant::where('status', 'pending')->sole()->photo_path);
        $this->assertArrayNotHasKey($kept, session('vendor_claim_photos'));
    }
}
