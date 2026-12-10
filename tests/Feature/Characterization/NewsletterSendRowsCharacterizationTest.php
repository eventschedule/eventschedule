<?php

namespace Tests\Feature\Characterization;

use App\Jobs\SendNewsletterBatch;
use App\Models\Newsletter;
use App\Models\NewsletterRecipient;
use App\Models\Role;
use App\Models\User;
use App\Services\Newsletters\NewsletterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins the recipient rows a newsletter's send writes (NewsletterService::send()), ahead of that part
 * becoming a step of its own: one row per recipient, pending, with its account, address, name and a
 * token of its own, written in chunks of 500 in one transaction, and a failure inside it handing
 * the newsletter back as it was.
 */
class NewsletterSendRowsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => false]);
        Queue::fake();
    }

    private function newsletter(Role $role, User $owner, array $attrs = []): Newsletter
    {
        return Newsletter::create($attrs + [
            'role_id' => $role->id,
            'user_id' => $owner->id,
            'type' => 'schedule',
            'subject' => 'October news',
            'status' => 'draft',
            'template' => 'modern',
            'blocks' => [],
        ]);
    }

    private function subscribers(Role $role, int $count): void
    {
        $rows = [];
        foreach (range(1, $count) as $i) {
            $rows[] = ['role_id' => $role->id, 'email' => "reader{$i}@readers.dev", 'name' => "Reader {$i}", 'source' => 'guest_panel', 'confirmed_at' => now(), 'token' => Str::random(64), 'created_at' => now(), 'updated_at' => now()];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('role_subscribers')->insert($chunk);
        }
    }

    public function test_one_pending_row_per_recipient_with_a_token_of_its_own(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner);
        $follower = User::factory()->create(['email' => 'follower@readers.dev', 'name' => 'Fay Follower', 'is_subscribed' => true, 'email_verified_at' => now()]);
        $role->users()->attach($follower->id, ['level' => 'follower']);
        $this->subscribers($role, 2);
        $newsletter = $this->newsletter($role, $owner);
        $level = DB::transactionLevel();

        $this->assertTrue(app(NewsletterService::class)->send($newsletter));

        $this->assertSame($level, DB::transactionLevel(), 'the rows are committed');
        $rows = NewsletterRecipient::where('newsletter_id', $newsletter->id)->get()->keyBy('email');
        $this->assertSame($follower->id, $rows['follower@readers.dev']->user_id);
        $this->assertSame('Fay Follower', $rows['follower@readers.dev']->name);
        $this->assertNull($rows['reader1@readers.dev']->user_id);
        $this->assertSame('Reader 1', $rows['reader1@readers.dev']->name);
        foreach ($rows as $row) {
            $this->assertSame('pending', $row->status);
            $this->assertSame(64, strlen($row->token));
        }
        $this->assertSame($rows->count(), $rows->pluck('token')->unique()->count(), 'every row has a token of its own');
        $this->assertSame('sending', $newsletter->fresh()->status);
    }

    public function test_more_than_five_hundred_rows_are_all_written_once(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner);
        $this->subscribers($role, 1001);
        $newsletter = $this->newsletter($role, $owner);

        $this->assertTrue(app(NewsletterService::class)->send($newsletter));

        $emails = NewsletterRecipient::where('newsletter_id', $newsletter->id)->pluck('email');
        $this->assertSame($emails->count(), $emails->unique()->count(), 'no row twice');
        $this->assertTrue($emails->contains('reader1@readers.dev'));
        $this->assertTrue($emails->contains('reader500@readers.dev'));
        $this->assertTrue($emails->contains('reader1001@readers.dev'));
        $this->assertGreaterThanOrEqual(1001, $emails->count());
        Queue::assertPushed(SendNewsletterBatch::class);
    }

    /** @return array<string, array{0: array, 1: string}> */
    public static function handedBack(): array
    {
        return [
            'a draft' => [[], 'draft'],
            'a scheduled one' => [['status' => 'scheduled', 'scheduled_at' => '2026-01-01 10:00:00'], 'scheduled'],
        ];
    }

    #[DataProvider('handedBack')]
    public function test_a_failure_inside_the_transaction_hands_the_newsletter_back(array $attrs, string $status): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner);
        $this->subscribers($role, 3);
        $newsletter = $this->newsletter($role, $owner, $attrs);
        DB::listen(function ($query) {
            if (str_starts_with($query->sql, 'insert into `newsletter_recipients`')) {
                throw new \RuntimeException('the disk is full');
            }
        });
        Exceptions::fake();
        $level = DB::transactionLevel();

        $this->assertFalse(app(NewsletterService::class)->send($newsletter));

        $this->assertSame($level, DB::transactionLevel(), 'the transaction is rolled back');
        Exceptions::assertReported(\RuntimeException::class);
        $newsletter->refresh();
        $this->assertSame($status, $newsletter->status);
        $this->assertNull($newsletter->send_token);
        $this->assertNull($newsletter->events_as_of);
        $this->assertSame(0, NewsletterRecipient::count());
        Queue::assertNothingPushed();
    }
}
