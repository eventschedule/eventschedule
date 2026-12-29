<?php

namespace Tests\Feature\Characterization;

use App\Jobs\EvaluateAbTestWinner;
use App\Jobs\SendNewsletterBatch;
use App\Models\Newsletter;
use App\Models\NewsletterAbTest;
use App\Models\NewsletterRecipient;
use App\Models\NewsletterSegment;
use App\Models\Role;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A newsletter's A/B test: made (App\Actions\Newsletters\CreateAbTest), refused, and sent (SendAbTest,
 * then NewsletterService::sendAbTestSample()). Once every refusal has passed: the sample's size, its two
 * halves, each variant claimed with a token and one shared events_as_of, the recipient rows, a
 * variant another send already claimed passed by, the batches and the winner's evaluation
 * dispatched, and a failure inside the transaction handing everything back.
 */
class AbTestSendCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        config(['queue.default' => 'database']);
    }

    /** @return array{0: User, 1: Role, 2: Newsletter, 3: Newsletter, 4: NewsletterAbTest} */
    private function test(int $followers, int $sample, array $bAttrs = []): array
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner);
        foreach (range(1, $followers) as $i) {
            $follower = User::factory()->create(['email' => "reader{$i}@readers.dev", 'name' => "Reader {$i}", 'is_subscribed' => true, 'email_verified_at' => now()]);
            $role->users()->attach($follower->id, ['level' => 'follower']);
        }

        $base = ['role_id' => $role->id, 'user_id' => $owner->id, 'type' => 'schedule', 'status' => 'draft', 'template' => 'modern', 'blocks' => []];
        $test = NewsletterAbTest::create([
            'role_id' => $role->id, 'name' => 'Test', 'test_field' => 'subject', 'sample_percentage' => $sample,
            'winner_criteria' => 'open_rate', 'winner_wait_hours' => 5, 'status' => 'pending',
        ]);
        $a = Newsletter::create($base + ['subject' => 'Version A', 'ab_test_id' => $test->id, 'ab_variant' => 'A']);
        $b = Newsletter::create($bAttrs + $base + ['subject' => 'Version B', 'ab_test_id' => $test->id, 'ab_variant' => 'B']);

        return [$owner, $role, $a, $b, $test];
    }

    /** A job's own field: the two jobs keep their ids protected. */
    private function field(object $job, string $name): mixed
    {
        return (fn () => $this->{$name})->call($job);
    }

    private function send(User $owner, Role $role, Newsletter $from)
    {
        return $this->actingAs($owner)->post(app_url(route('newsletter.ab_send', ['role_id' => UrlUtils::encodeId($role->id), 'hash' => UrlUtils::encodeId($from->id)], false)));
    }

    public function test_the_sample_is_split_and_each_half_queued_for_its_variant(): void
    {
        // Nine followers and the owner: 30% of ten is three, two to A and one to B.
        [$owner, $role, $a, $b, $test] = $this->test(9, 30);

        $this->send($owner, $role, $b)
            ->assertRedirect(route('newsletter.index', ['role_id' => UrlUtils::encodeId($role->id)]))
            ->assertSessionHas('status', __('messages.ab_test_sending'));

        $a->refresh();
        $b->refresh();
        $this->assertSame('sending', $a->status);
        $this->assertSame('sending', $b->status);
        $this->assertSame(64, strlen((string) $a->send_token));
        $this->assertSame(64, strlen((string) $b->send_token));
        $this->assertNotSame($a->send_token, $b->send_token);
        $this->assertNotNull($a->events_as_of);
        $this->assertSame((string) $a->getRawOriginal('events_as_of'), (string) $b->getRawOriginal('events_as_of'));
        $this->assertSame('sending', $test->fresh()->status);

        $rowsA = NewsletterRecipient::where('newsletter_id', $a->id)->get();
        $rowsB = NewsletterRecipient::where('newsletter_id', $b->id)->get();
        $this->assertCount(2, $rowsA);
        $this->assertCount(1, $rowsB);
        $this->assertSame([], array_values(array_intersect($rowsA->pluck('email')->all(), $rowsB->pluck('email')->all())), 'nobody is in both halves');

        $audience = User::whereIn('id', $role->users()->pluck('users.id'))->get()->keyBy('email');
        foreach ($rowsA->concat($rowsB) as $row) {
            $this->assertSame('pending', $row->status);
            $this->assertSame(64, strlen($row->token));
            $this->assertTrue($audience->has($row->email), $row->email);
            $this->assertSame($audience[$row->email]->id, $row->user_id);
            $this->assertSame($audience[$row->email]->name, $row->name);
        }

        Queue::assertPushed(SendNewsletterBatch::class, 2);
        foreach ([$a, $b] as $variant) {
            Queue::assertPushed(SendNewsletterBatch::class, function ($job) use ($variant) {
                $ids = NewsletterRecipient::where('newsletter_id', $variant->id)->pluck('id')->all();

                return $this->field($job, 'newsletterId') === $variant->id && $this->field($job, 'recipientIds') === $ids && $job->delay !== null
                    && abs(now()->diffInSeconds($job->delay)) < 5;
            });
        }
        Queue::assertPushed(EvaluateAbTestWinner::class, function ($job) use ($test) {
            return $this->field($job, 'abTestId') === $test->id && abs(now()->addHours(5)->diffInSeconds($job->delay)) < 5;
        });
    }

    public function test_a_variant_another_send_claimed_is_passed_by(): void
    {
        [$owner, $role, $a, $b, $test] = $this->test(9, 30, ['status' => 'sent']);

        $this->send($owner, $role, $a)->assertSessionHas('status', __('messages.ab_test_sending'));

        $this->assertSame(2, NewsletterRecipient::where('newsletter_id', $a->id)->count());
        $this->assertSame(0, NewsletterRecipient::where('newsletter_id', $b->id)->count());
        $this->assertSame('sent', $b->fresh()->status);
        Queue::assertPushed(SendNewsletterBatch::class, 1);
        Queue::assertPushed(SendNewsletterBatch::class, fn ($job) => $this->field($job, 'newsletterId') === $a->id);
    }

    public function test_more_than_fifty_rows_go_out_in_batches_fifteen_seconds_apart(): void
    {
        // 120 followers and the owner, all sampled: 61 to A, 60 to B.
        [$owner, $role, $a] = $this->test(120, 100);

        $this->send($owner, $role, $a)->assertSessionHas('status', __('messages.ab_test_sending'));

        $this->assertSame(61, NewsletterRecipient::where('newsletter_id', $a->id)->count());
        $sizes = [];
        Queue::assertPushed(SendNewsletterBatch::class, function ($job) use ($a, &$sizes) {
            if ($this->field($job, 'newsletterId') === $a->id) {
                $sizes[] = [count($this->field($job, 'recipientIds')), (int) round(now()->diffInSeconds($job->delay))];
            }

            return true;
        });
        $this->assertSame([[50, 0], [11, 15]], $sizes);
    }

    public function test_a_failure_inside_the_transaction_hands_everything_back(): void
    {
        [$owner, $role, $a, $b, $test] = $this->test(9, 30);
        DB::listen(function ($query) {
            if (str_starts_with($query->sql, 'insert into `newsletter_recipients`')) {
                throw new \RuntimeException('the disk is full');
            }
        });

        $this->send($owner, $role, $a)->assertSessionHas('error', __('messages.newsletter_send_failed'));

        foreach ([$a, $b] as $variant) {
            $variant->refresh();
            $this->assertSame('draft', $variant->status);
            $this->assertNull($variant->send_token);
        }
        $this->assertSame('pending', $test->fresh()->status);
        $this->assertSame(0, NewsletterRecipient::count());
        Queue::assertNothingPushed();
    }

    private const FORM = ['test_field' => 'subject', 'sample_percentage' => 25, 'winner_criteria' => 'click_rate', 'winner_wait_hours' => 12];

    private function make(User $owner, Newsletter $from, array $form = self::FORM)
    {
        return $this->actingAs($owner)->from('/builder')->post(route('newsletter.ab_test', ['role_id' => UrlUtils::encodeId($from->role_id), 'hash' => UrlUtils::encodeId($from->id)]), $form);
    }

    /** @return array{0: User, 1: Newsletter} a newsletter in no test */
    private function newsletter(array $attrs = []): array
    {
        $owner = $this->createOwner();
        $newsletter = new Newsletter;
        $newsletter->forceFill($attrs + ['role_id' => $this->createRole($owner)->id, 'user_id' => $owner->id, 'type' => 'schedule', 'status' => 'draft', 'template' => 'modern', 'subject' => 'May news', 'blocks' => [['type' => 'text']], 'segment_ids' => [7]])->save();

        return [$owner, $newsletter->fresh()];
    }

    public function test_a_test_is_made_of_a_newsletter_and_a_copy_of_it(): void
    {
        [$owner, $a] = $this->newsletter();

        $response = $this->make($owner, $a)->assertSessionHas('status', __('messages.ab_test_created'));

        $test = NewsletterAbTest::sole();
        $this->assertSame([$a->role_id, 'May news - A/B Test', 'subject', 25, 'click_rate', 12, 'pending'], [$test->role_id, $test->name, $test->test_field, (int) $test->sample_percentage, $test->winner_criteria, (int) $test->winner_wait_hours, $test->status]);
        $b = Newsletter::where('ab_variant', 'B')->sole();
        $response->assertRedirect(route('newsletter.edit', ['hash' => UrlUtils::encodeId($b->id), 'role_id' => UrlUtils::encodeId($a->role_id)]));
        $this->assertSame([$test->id, 'A', 'draft'], [$a->fresh()->ab_test_id, $a->fresh()->ab_variant, $a->fresh()->status]);
        $this->assertSame([$test->id, 'draft', null, 'May news', [['type' => 'text']], [7], $owner->id], [$b->ab_test_id, $b->status, $b->send_token, $b->subject, $b->blocks, $b->segment_ids, $b->user_id]);

        $this->make($owner, $a)->assertRedirect('/builder')->assertSessionHas('error', __('messages.ab_test_already_exists'));
        $this->make($owner, $b)->assertSessionHas('error', __('messages.ab_test_already_exists'));
        $this->assertSame([1, 2], [NewsletterAbTest::count(), Newsletter::count()]);
    }

    public function test_what_no_test_is_made_of(): void
    {
        [$owner, $repeating] = $this->newsletter(['status' => 'scheduled', 'scheduled_at' => now()->addWeek(), 'repeat' => ['every' => 'week', 'at' => now()->addWeek()->format('Y-m-d H:i')]]);
        $this->make($owner, $repeating)->assertSessionHas('error', __('messages.newsletter_repeat_no_ab_test'));

        [$owner, $a] = $this->newsletter();
        $this->make($owner, $a, ['sample_percentage' => 51, 'winner_wait_hours' => 73, 'test_field' => 'footer'] + self::FORM)->assertSessionHasErrors(['sample_percentage', 'winner_wait_hours', 'test_field']);
        $this->make($this->createOwner(), $a)->assertStatus(403);
        $theirs = clone $a;
        $theirs->role_id = $this->createRole($owner)->id;
        $this->make($owner, $theirs)->assertNotFound();
        $this->send($owner, Role::find($theirs->role_id), $a)->assertNotFound();
        $this->assertSame([0, 2], [NewsletterAbTest::count(), Newsletter::count()]);
    }

    /** Until 2026-12-29 a newsletter already on its way was made half of a test that could never be sent. */
    public function test_a_newsletter_that_has_gone_or_waits_for_review_is_no_test(): void
    {
        foreach (['sending', 'sent', 'review'] as $status) {
            [$owner, $a] = $this->newsletter(['status' => $status]);
            $this->make($owner, $a)->assertRedirect('/builder')->assertSessionHas('error', __('messages.newsletter_already_sent'));
            $this->assertSame([null, $status], [$a->fresh()->ab_test_id, $a->fresh()->status]);
        }
        $this->assertSame([0, 3], [NewsletterAbTest::count(), Newsletter::count()]);
    }

    /** Until 2026-12-29 it kept its time, and went to the whole audience then, on its own. */
    public function test_a_scheduled_newsletter_made_into_a_test_does_not_go_by_itself(): void
    {
        [$owner, $a] = $this->newsletter(['status' => 'scheduled', 'scheduled_at' => now()->addHour()]);

        $this->make($owner, $a)->assertSessionHas('status', __('messages.ab_test_created'));

        foreach (Newsletter::all() as $variant) {
            $this->assertSame(['draft', null], [$variant->status, $variant->scheduled_at], $variant->ab_variant);
        }
    }

    public function test_a_long_subject_and_two_presses_at_once(): void
    {
        [$owner, $a] = $this->newsletter(['subject' => str_repeat('é', 255)]);
        $this->make($owner, $a)->assertSessionHas('status', __('messages.ab_test_created'));
        $this->assertSame(255, mb_strlen(NewsletterAbTest::sole()->name));

        [$owner, $a] = $this->newsletter();
        $other = NewsletterAbTest::sole();
        $raced = false;
        DB::listen(function ($query) use (&$raced, $a, $other) {
            if (! $raced && str_starts_with($query->sql, 'select * from `newsletters`')) {
                $raced = true;
                DB::table('newsletters')->where('id', $a->id)->update(['ab_test_id' => $other->id, 'ab_variant' => 'A']);
            }
        });
        $this->make($owner, $a)->assertSessionHas('error', __('messages.ab_test_already_exists'));
        $this->assertTrue($raced);
        $this->assertSame([1, 3], [NewsletterAbTest::count(), Newsletter::count()]);
    }

    /** Every refusal, in its words, and the test is there to be sent once what stood in the way is gone. */
    public function test_what_is_refused_leaves_the_test_as_it_was(): void
    {
        [$owner, $role, $a, $b, $test] = $this->test(9, 30);
        $refused = function (string $message, array $params = [], ?Newsletter $from = null) use ($owner, $role, $a, $b, $test) {
            $status = $test->fresh()?->status;
            $this->send($owner, $role, $from ?? $a)->assertSessionHas('error', __('messages.'.$message, $params));
            $this->assertSame($status, $test->fresh()?->status, $message);
            $this->assertNotContains('sending', [$a->fresh()->status, $b->fresh()->status]);
            $this->assertSame(0, NewsletterRecipient::whereIn('newsletter_id', [$a->id, $b->id])->count());
            Queue::assertNothingPushed();
        };

        config(['queue.default' => 'sync']);
        $refused('ab_test_needs_queue');
        config(['queue.default' => 'database']);

        $a->update(['status' => 'sent']);
        $refused('newsletter_already_sent');
        $a->update(['status' => 'draft', 'ab_test_id' => null]);
        $refused('no_ab_test');
        $a->update(['ab_test_id' => $test->id]);

        $b->update(['status' => 'cancelled']);
        $refused('ab_test_needs_variants');
        $b->update(['status' => 'draft']);

        $test->update(['status' => 'completed']);
        $refused('ab_test_already_sent');
        $test->update(['status' => 'pending']);

        // Hosted, where an audience's mail is looked at before it goes.
        config(['app.hosted' => true, 'app.is_testing' => false, 'usage.newsletter_review_threshold' => 5, 'usage.audience_mail_unverified_max_recipients' => 5]);
        Http::preventStrayRequests();
        $refused('ab_test_needs_review');
        config(['usage.newsletter_review_threshold' => 50]);
        $refused('newsletter_requires_verification', ['limit' => 5]);
        config(['usage.audience_mail_unverified_max_recipients' => 50]);

        // The month's allowance: spent, and then too little of it left for the ten of them.
        $spent = $a->replicate(['ab_test_id', 'ab_variant'])->fill(['status' => 'sent', 'sent_at' => now(), 'sent_count' => 1000]);
        $spent->save();
        $refused('newsletter_limit_reached', ['used' => 1000, 'limit' => 1000]);
        $spent->update(['sent_count' => 995]);
        $refused('newsletter_email_limit_exceeded', ['count' => 10, 'remaining' => 5]);
        $spent->update(['sent_count' => 990]);

        // Nobody to send to: a list with no address on it.
        $empty = NewsletterSegment::create(['role_id' => $role->id, 'name' => 'Nobody', 'type' => 'manual']);
        $role->users()->detach();
        $role->users()->attach($owner->id, ['level' => 'owner']);
        User::whereKey($owner->id)->update(['is_subscribed' => false]);
        $a->update(['segment_ids' => [$empty->id]]);
        $refused('newsletter_no_recipients');

        // One person, and room for exactly one.
        $spent->update(['sent_count' => 999]);
        $a->update(['segment_ids' => []]);
        User::whereKey($owner->id)->update(['is_subscribed' => true]);
        $this->send($owner, $role, $a)->assertSessionHas('status', __('messages.ab_test_sending'));
        $this->assertSame('sending', $test->fresh()->status);
    }

    /** Until 2026-12-29 the test stayed "sending" with nothing sent, and could never be sent again. */
    public function test_a_failure_gives_the_test_back_unless_a_variant_is_on_its_way(): void
    {
        [$owner, $role, $a, $b, $test] = $this->test(3, 100);
        $failsAt = '`role_user`';
        DB::listen(function ($query) use (&$failsAt) {
            if ($failsAt && str_contains($query->sql, $failsAt) && DB::table('newsletter_ab_tests')->value('status') === 'sending') {
                $failsAt = null;
                throw new \RuntimeException('the database went away');
            }
        });

        $this->send($owner, $role, $a)->assertStatus(500);
        $this->assertSame(['pending', 'draft', 'draft'], [$test->fresh()->status, $a->fresh()->status, $b->fresh()->status]);

        // After the rows are stored, with its first batch: sent, and not to be sent again.
        $failsAt = 'select * from `newsletter_recipients`';
        $this->send($owner, $role, $a)->assertStatus(500);
        $this->assertSame(['sending', 'sending', 'sending'], [$test->fresh()->status, $a->fresh()->status, $b->fresh()->status]);
    }
}
