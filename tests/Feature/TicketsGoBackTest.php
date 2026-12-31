<?php

namespace Tests\Feature;

use App\Jobs\NotifyWaitlist;
use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Support\AfterCommit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/** What happens outside the database when a cancelled, refunded or expired sale gives its tickets back. */
class TicketsGoBackTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private Role $role;

    private Event $event;

    /** @var list<bool> whether a transaction was still open, for each time the waitlist was told */
    private array $told = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->role = $this->createRole($this->createOwner());
        $this->event = $this->createEvent($this->role, ['creator_role_id' => $this->role->id, 'tickets_enabled' => true, 'payment_method' => 'cash']);
        Queue::before(function ($job) {
            if ($job->job->resolveName() === NotifyWaitlist::class) {
                $this->told[] = AfterCommit::waits();
            }
        });
    }

    private function release(Sale $sale): void
    {
        $sale->status = 'cancelled';
        $sale->save();
    }

    /** With no queue worker the job runs, and mails, where it is dispatched. */
    public function test_the_waitlist_is_told_once_the_release_is_stored(): void
    {
        $sale = $this->createSale($this->event, $this->role);

        DB::transaction(function () use ($sale) {
            $this->release($sale);
            $this->assertSame([], $this->told);
        });

        $this->assertSame([false], $this->told);
    }

    public function test_the_waitlist_hears_nothing_of_a_release_that_was_taken_back(): void
    {
        $sale = $this->createSale($this->event, $this->role);

        rescue(fn () => DB::transaction(function () use ($sale) {
            $this->release($sale);

            throw new \RuntimeException('undone');
        }), report: false);

        $this->assertSame([], $this->told);
        $this->assertSame('paid', $sale->fresh()->status);
    }
}
