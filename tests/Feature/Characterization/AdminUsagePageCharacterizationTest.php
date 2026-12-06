<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\EventPart;
use App\Models\Role;
use App\Models\UsageDaily;
use App\Services\Demo\DemoService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Characterization\Concerns\AdminReportGolden;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The platform admin's usage page (/admin/usage), held before its reads move to a page view-model
 * (lane 14h): the totals per category and operation over each range, today's figures and the
 * anomalies over a limit, the schedules that use the most and the newsletter senders, with the
 * demo left out, and the four lists of stuck translations with what each counts as stuck.
 * A golden master: see AdminReportGolden.
 *
 * Plants in usage() no test can see, on purpose: its own isAdmin() check (the `admin` middleware
 * turns a non-admin away first, as the member's request here shows); the operations listed from
 * today's rows as well as the window's (today is always inside the window, so they are the same
 * operations); and the sort of that list (MySQL hands the window's groups back in operation order
 * already).
 */
class AdminUsagePageCharacterizationTest extends TestCase
{
    use AdminReportGolden;
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['app.hosted' => true, 'app.is_nexus' => true]);
        config(['usage.email_daily_limit' => 500, 'usage.ai_daily_limit' => 200, 'usage.gcal_daily_limit' => 1000,
            'usage.stripe_daily_limit' => 3, 'usage.invoice_ninja_daily_limit' => 200, 'usage.caldav_daily_limit' => 500,
            'usage.stuck_translation_attempts' => 3]);
        Carbon::setTestNow(Carbon::parse('2026-12-02 15:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_usage_page_shows_what_it_did(): void
    {
        $admin = $this->goldenAdmin();
        $owner = $this->createOwner();

        $role = function (string $subdomain, array $attrs = [], array $raw = []) use ($owner): Role {
            $role = $this->createRole($owner, $attrs['type'] ?? 'talent', ['subdomain' => $subdomain, 'name' => ucfirst($subdomain)] + $attrs);
            // Translations written past the model's hooks, so each row is stuck (or not) exactly as set.
            DB::table('roles')->where('id', $role->id)->update($raw + ['name_en' => ucfirst($subdomain)]);

            return $role->fresh();
        };

        $alpha = $role('alpha', ['plan_type' => 'pro']);
        $beta = $role('beta', ['plan_type' => 'free', 'plan_expires' => null]);
        $gamma = $role('gamma', ['plan_type' => 'enterprise']);
        $gamma->email_settings = (['host' => 'smtp.example.org', 'port' => 587, 'username' => 'u', 'password' => 'p', 'encryption' => 'tls', 'from_address' => 'g@example.org', 'from_name' => 'G']);
        $gamma->save();
        $demo = $role(DemoService::DEMO_ROLE_SUBDOMAIN);
        $demoX = $role('demo-x');
        $fillers = [];
        for ($i = 1; $i <= 21; $i++) {
            $fillers[$i] = $role(sprintf('filler%02d', $i), ['plan_type' => $i % 2 ? 'pro' : 'free']);
        }

        $use = function (string $date, string $operation, int $roleId, int $count): void {
            UsageDaily::create(['date' => $date, 'operation' => $operation, 'role_id' => $roleId, 'count' => $count]);
        };
        $today = '2026-12-02';
        $use($today, 'email_ticket', $alpha->id, 600);
        $use($today, 'gemini_parse', $alpha->id, 10);
        $use($today, 'gcal_sync', 0, 5);
        $use($today, 'youtube_search', $beta->id, 7);
        $use($today, 'other_thing', $beta->id, 3);
        $use($today, 'stripe_charge', $beta->id, 4);
        // An operation that only CONTAINS a category's prefix belongs to no category.
        $use($today, 'bulk_email_digest', $beta->id, 2);
        // Usage by a schedule that no longer exists is listed under 'unknown'.
        $use('2026-11-22', 'gcal_sync', 999999, 500);
        $use('2026-11-29', 'stripe_charge', $alpha->id, 2);
        $use('2026-11-22', 'invoiceninja_invoice', $beta->id, 2);
        $use('2026-11-22', 'caldav_sync', $beta->id, 1);
        $use('2026-11-12', 'gemini_translate', $beta->id, 30);
        $use('2026-10-01', 'email_ticket', $gamma->id, 1000);
        $use('2025-06-01', 'email_newsletter', $gamma->id, 77);
        $use('2026-11-22', 'email_newsletter', $gamma->id, 40);
        $use('2026-11-22', 'email_ticket', $demo->id, 5000);
        $use('2026-11-22', 'email_newsletter', $demoX->id, 4000);
        $use('2026-11-22', 'email_newsletter', 0, 3000);
        foreach ($fillers as $i => $filler) {
            $use('2026-11-25', 'email_newsletter', $filler->id, 100 + $i);
            $use('2026-11-25', 'gcal_sync', $filler->id, 50 + $i);
        }

        // Stuck translations: each row stuck on one field, at attempts no other row shares.
        $role('stuckname', ['translation_attempts' => 60], ['name_en' => null, 'last_translated_at' => '2026-12-01 10:00:00', 'language_code' => 'he']);
        $role('stuckdesc', ['translation_attempts' => 59, 'description' => 'Une description'], ['description_en' => null]);
        $role('stuckaddr', ['translation_attempts' => 58, 'address1' => 'Rue 1'], ['address1_en' => null]);
        $role('stuckcity', ['translation_attempts' => 57, 'city' => 'Paris'], ['city_en' => null]);
        $role('stuckstate', ['translation_attempts' => 56, 'state' => 'IDF'], ['state_en' => null]);
        $role('stuckterms', ['translation_attempts' => 55, 'request_terms' => 'Termes'], ['request_terms_en' => null]);
        $role('stuckdone', ['translation_attempts' => 54, 'description' => 'Done', 'city' => 'Lyon'], ['description_en' => 'Done', 'city_en' => 'Lyon']);
        $role('stuckempty', ['translation_attempts' => 53, 'description' => ''], ['description_en' => null]);
        $role('stuckbelow', ['translation_attempts' => 2], ['name_en' => null]);
        $role('stuckat', ['translation_attempts' => 3], ['name_en' => null]);
        $role('demo-stuck', ['translation_attempts' => 61], ['name_en' => null]);
        // Twenty stuck rows in all, the last of them at exactly the threshold ('stuckat').
        for ($i = 1; $i <= 13; $i++) {
            $role(sprintf('stuckmore%02d', $i), ['translation_attempts' => 10 + $i], ['name_en' => null]);
        }

        $venue = $role('venuehe', ['type' => 'venue', 'language_code' => 'he']);
        $event = function (string $name, Role $on, array $raw, array $attrs = []): Event {
            $event = $this->createEvent($on, ['name' => $name, 'slug' => $name] + $attrs);
            DB::table('events')->where('id', $event->id)->update($raw + ['name_en' => $name]);

            return $event->fresh();
        };
        $event('ev-name', $alpha, ['translation_attempts' => 40, 'name_en' => null, 'last_translated_at' => '2026-11-30 09:00:00']);
        DB::table('event_role')->insert(['event_id' => Event::where('slug', 'ev-name')->value('id'), 'role_id' => $venue->id, 'is_accepted' => true]);
        $event('ev-desc', $alpha, ['translation_attempts' => 39, 'description' => 'Texte', 'description_en' => null]);
        $event('ev-done', $alpha, ['translation_attempts' => 38, 'description' => 'Texte', 'description_en' => 'Text']);
        $event('ev-private', $alpha, ['translation_attempts' => 41, 'name_en' => null, 'is_private' => true]);
        $event('ev-demo', $demo, ['translation_attempts' => 42, 'name_en' => null]);
        $event('ev-demox', $demoX, ['translation_attempts' => 43, 'name_en' => null]);
        $event('ev-below', $alpha, ['translation_attempts' => 2, 'name_en' => null]);
        $event('ev-emptydesc', $alpha, ['translation_attempts' => 37, 'description' => '', 'description_en' => null]);

        $host = $event('ev-host', $beta, ['translation_attempts' => 0]);
        $private = $event('ev-host-private', $beta, ['translation_attempts' => 0, 'is_private' => true]);
        $demoHost = $event('ev-host-demo', $demo, ['translation_attempts' => 0]);
        $part = function (Event $on, string $name, array $raw): void {
            $part = EventPart::create(['event_id' => $on->id, 'name' => $name, 'sort_order' => 0]);
            DB::table('event_parts')->where('id', $part->id)->update($raw + ['name_en' => $name]);
        };
        $part($host, 'part-name', ['translation_attempts' => 20, 'name_en' => null, 'last_translated_at' => '2026-11-29 08:00:00']);
        $part($host, 'part-desc', ['translation_attempts' => 19, 'description' => 'Desc', 'description_en' => null]);
        $part($host, 'part-done', ['translation_attempts' => 18, 'description' => 'Desc', 'description_en' => 'Desc']);
        $part($host, 'part-below', ['translation_attempts' => 2, 'name_en' => null]);
        $part($private, 'part-private', ['translation_attempts' => 21, 'name_en' => null]);
        $part($demoHost, 'part-demo', ['translation_attempts' => 22, 'name_en' => null]);

        // Curator rows: each event_role row stuck (or not) on its own.
        $pivot = fn (Event $on, Role $r, array $raw) => DB::table('event_role')->insert($raw + ['event_id' => $on->id, 'role_id' => $r->id, 'is_accepted' => true]);
        $described = $event('ev-described', $beta, ['translation_attempts' => 0, 'description' => 'Beschreibung', 'description_en' => 'Description']);
        $pivot($host, $alpha, ['translation_attempts' => 9, 'name_translated' => null, 'last_translated_at' => '2026-11-28 07:00:00']);
        $pivot($described, $alpha, ['translation_attempts' => 8, 'name_translated' => 'Named', 'description_translated' => null]);
        $pivot($described, $gamma, ['translation_attempts' => 7, 'name_translated' => 'Named', 'description_translated' => 'Done']);
        $pivot($host, $gamma, ['translation_attempts' => 2, 'name_translated' => null]);
        $pivot($private, $alpha, ['translation_attempts' => 10, 'name_translated' => null]);
        $pivot($described, $demoX, ['translation_attempts' => 11, 'name_translated' => null]);
        $pivot($host, $fillers[1], ['translation_attempts' => 6, 'name_translated' => 'Named', 'description_translated' => null]);

        $this->goldenLabel(['users', 'roles', 'events', 'event_parts', 'event_role']);

        foreach ([null, 'last_7_days', 'last_90_days', 'all'] as $range) {
            $url = '/admin/usage'.($range ? '?range='.$range : '');
            $this->goldenRecordResponse($url, $this->goldenGet($admin, $url));
        }
        $this->goldenRecordResponse('/admin/usage as a member', $this->goldenGet($owner, '/admin/usage'));

        $this->goldenAssert('admin_usage_page.json');
    }
}
