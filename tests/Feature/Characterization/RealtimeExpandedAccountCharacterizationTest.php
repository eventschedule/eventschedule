<?php

namespace Tests\Feature\Characterization;

use App\Models\Role;
use App\Models\Setting;
use App\Models\SupportConversation;
use App\Models\User;
use App\Services\Admin\PublicPageUrl;
use App\Services\Realtime\RealtimeDashboard;
use App\Services\Realtime\RealtimeTracker;
use App\Services\Schedules\SchedulePlan;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins the account part of an expanded visitor on the operator's live view
 * (RealtimeDashboard::expanded()), ahead of its becoming a step of its own: up to ten of the live
 * schedules the person owns, oldest first, each with its plan on a hosted install, its admin page
 * and its guest page, and the person's support conversation (one a person).
 */
class RealtimeExpandedAccountCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Setting::set('realtime_enabled', '1');
    }

    private function expanded(User $user): array
    {
        DB::table('realtime_hits')->insert([
            'hit_key' => str_pad(dechex($user->id), 32, '0', STR_PAD_LEFT),
            'visitor_key' => 'f1f1f1f1f1f1f1f1',
            'user_id' => $user->id,
            'consented' => true,
            'surface' => 'ap',
            'path' => '/dashboard',
            'title' => 'Dashboard',
            'device' => 'desktop',
            'browser' => 'Chrome',
            'os' => 'macOS',
            'country' => 'US',
            'hb' => 60,
            'started_at' => RealtimeTracker::ts(now()),
            'last_seen_at' => RealtimeTracker::ts(now()),
            'engaged_at' => RealtimeTracker::ts(now()),
        ]);

        return RealtimeDashboard::fromRequest(Request::create('/', 'GET', ['expand' => 'u:'.UrlUtils::encodeId($user->id)]))->payload()['expanded'];
    }

    public function test_the_live_schedules_the_person_owns_oldest_first_and_ten_at_most(): void
    {
        config(['app.hosted' => false]);
        $this->createRole($this->createOwner(), 'venue', ['name' => 'Somebody else']);
        $user = $this->createOwner();
        $mine = [];
        foreach (range(1, 11) as $i) {
            $mine[] = $this->createRole($user, 'venue', ['name' => "Venue {$i}"]);
        }
        Role::where('id', $mine[1]->id)->update(['is_deleted' => true]);

        $schedules = $this->expanded($user)['schedules'];

        $this->assertSame(['Venue 1', 'Venue 3', 'Venue 4', 'Venue 5', 'Venue 6', 'Venue 7', 'Venue 8', 'Venue 9', 'Venue 10', 'Venue 11'], array_column($schedules, 'name'));
        $first = $mine[0]->fresh();
        $this->assertSame(route('admin.schedules.edit', ['role' => UrlUtils::encodeId($first->id)]), $schedules[0]['admin_url']);
        $this->assertSame(PublicPageUrl::schedule($first), $schedules[0]['public_url']);
        $this->assertNull($schedules[0]['plan'], 'no plan off hosted');
    }

    public function test_a_hosted_install_names_each_schedules_plan(): void
    {
        config(['app.hosted' => true]);
        $user = $this->createOwner();
        $pro = $this->createRole($user, 'venue', ['plan_type' => 'pro']);
        $free = $this->createFreeRole($user);

        $plans = array_column($this->expanded($user)['schedules'], 'plan');

        $this->assertSame([__('messages.'.(new SchedulePlan($pro->fresh()))->actualPlanTier()), __('messages.'.(new SchedulePlan($free->fresh()))->actualPlanTier())], $plans);
        $this->assertNotSame($plans[0], $plans[1]);
    }

    public function test_the_persons_own_support_conversation(): void
    {
        Route::get('/admin/support', fn () => '')->name('admin.support');
        app('router')->getRoutes()->refreshNameLookups();
        $user = $this->createOwner();
        $this->createRole($user, 'venue');
        $theirs = SupportConversation::create(['user_id' => $user->id, 'status' => 'open']);
        SupportConversation::create(['user_id' => $this->createOwner()->id, 'status' => 'open']);

        $this->assertSame(route('admin.support', ['c' => UrlUtils::encodeId($theirs->id)]), $this->expanded($user)['chat_url']);
    }

    public function test_no_conversation_is_no_link(): void
    {
        Route::get('/admin/support', fn () => '')->name('admin.support');
        app('router')->getRoutes()->refreshNameLookups();
        $user = $this->createOwner();
        $this->createRole($user, 'venue');

        $this->assertNull($this->expanded($user)['chat_url']);
    }
}
