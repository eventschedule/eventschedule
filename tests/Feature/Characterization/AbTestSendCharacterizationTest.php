<?php

namespace Tests\Feature\Characterization;

use App\Jobs\EvaluateAbTestWinner;
use App\Jobs\SendNewsletterBatch;
use App\Models\Newsletter;
use App\Models\NewsletterAbTest;
use App\Models\NewsletterRecipient;
use App\Models\Role;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins what an A/B test's send does once every refusal has passed (NewsletterAbTestController::
 * sendAbTest()), ahead of that part going down to NewsletterService: the sample's size, its two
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
        return $this->actingAs($owner)->post(route('newsletter.ab_send', ['role_id' => UrlUtils::encodeId($role->id), 'hash' => UrlUtils::encodeId($from->id)]));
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
}
