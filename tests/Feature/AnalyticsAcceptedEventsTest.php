<?php

namespace Tests\Feature;

use App\Models\BoostCampaign;
use App\Models\Newsletter;
use App\Services\Analytics\AnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Whose event's traffic, takings and check-ins stand on a schedule's Analytics page: its own, and
 * somebody else's once it said yes. A venue or a performer that was only asked, or said no, has no
 * more of it than the event's Sales page gives them, which is nothing.
 */
class AnalyticsAcceptedEventsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_somebody_elses_event_counts_once_the_schedule_accepted_it(): void
    {
        config(['app.hosted' => true, 'app.is_nexus' => true]);

        // Schedule, its answer, and whether the event is on the web tab and on the two private ones.
        $cases = [
            ['talent', true, true, true], ['venue', true, true, true], ['curator', true, true, false],
            ['talent', null, false, false], ['venue', null, false, false], ['curator', null, false, false],
            ['talent', false, false, false], ['venue', false, false, false], ['curator', false, false, false],
        ];

        foreach ($cases as [$type, $answer, $web, $private]) {
            $theirs = $this->createRole($seller = $this->createOwner(), $type === 'venue' ? 'talent' : 'venue');
            $event = $this->createEvent($theirs, ['name' => 'Sold Night', 'creator_role_id' => $theirs->id, 'tickets_enabled' => true]);
            $this->createSale($event, $theirs, ['status' => 'paid', 'payment_amount' => 7315, 'paid_at' => now()], $this->createTicket($event, ['price' => 7315]));
            $schedule = $this->createRole($owner = $this->createOwner(), $type);
            $event->roles()->attach($schedule->id, ['is_accepted' => $answer]);

            $this->assertPage([$web, $private], $owner, $type.' '.json_encode($answer));
            $this->assertPage([true, true], $seller, 'the event\'s own schedule');
        }
    }

    public function test_a_newsletter_or_a_boost_is_credited_with_the_schedules_own_events_and_its_own_sales(): void
    {
        $home = $this->createRole($seller = $this->createOwner(), 'venue');
        $curator = $this->createRole($lister = $this->createOwner(), 'curator');
        $asked = $this->createRole($venue = $this->createOwner(), 'venue');
        $event = $this->createEvent($home, ['creator_role_id' => $home->id]);
        $event->roles()->attach($curator->id, ['is_accepted' => true]);
        $event->roles()->attach($asked->id, ['is_accepted' => false]);

        $amounts = [700, 40, 9];
        foreach ([[$home, $seller], [$curator, $lister], [$asked, $venue]] as $i => [$schedule, $person]) {
            $newsletter = Newsletter::create(['role_id' => $schedule->id, 'user_id' => $person->id, 'subject' => 'News', 'status' => 'sent', 'sent_at' => now(), 'blocks' => []]);
            $boost = BoostCampaign::create(['event_id' => $event->id, 'role_id' => $schedule->id, 'user_id' => $person->id, 'channel' => 'network', 'name' => 'Promo', 'status' => 'active', 'user_budget' => 1]);
            $this->createSale($event, $home, ['status' => 'paid', 'payment_amount' => $amounts[$i]])
                ->forceFill(['newsletter_id' => $newsletter->id, 'boost_campaign_id' => $boost->id])->save();
        }

        $expected = [[$seller, 3, 749.0], [$lister, 1, 40.0], [$venue, 1, 9.0]];
        foreach ($expected as [$person, $sales, $revenue]) {
            $stats = app(AnalyticsService::class);
            $news = $stats->getNewsletterStats($person->fresh(), now()->subDay(), now()->addDay());
            $ads = $stats->getBoostStats($person->fresh(), now()->subDay(), now()->addDay());
            $this->assertSame([$sales, $revenue, $sales, $revenue], [$news['newsletter_sales'], $news['newsletter_revenue'], $ads['boost_sales'], $ads['boost_revenue']]);
        }
    }

    private function assertPage(array $shown, $person, string $who): void
    {
        app()->forgetInstance('userRoles');
        $this->actingAs($person->fresh());

        foreach (['web' => $shown[0], 'revenue' => $shown[1], 'checkins' => $shown[1]] as $tab => $there) {
            $html = $this->get('/analytics?tab='.$tab)->assertOk()->getContent();
            $this->assertSame($there, str_contains($html, 'Sold Night'), "$who, $tab");
            if ($tab === 'revenue') {
                $this->assertSame($there, (bool) preg_match('/\$7,315|[,[]7315[],]/', $html), "$who, the takings");
            }
        }
    }
}
