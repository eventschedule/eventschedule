<?php

namespace Tests\Feature;

use App\Mail\BackupImportComplete;
use App\Models\BackupJob;
use App\Models\EventPoll;
use App\Models\GiftCard;
use App\Models\Role;
use App\Services\Backups\BackupExporter;
use App\Services\Backups\BackupImporter;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Rows a restore used to lose or refuse (the owner's decisions of 2026-12-03).
 */
class BackupRestoreRowsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /** The restore's report, as it came back. */
    private array $report = [];

    private function roundTrip(Role $role, ?callable $mutate = null): Role
    {
        $exportJob = BackupJob::create(['user_id' => $role->user_id, 'type' => 'export', 'status' => 'processing']);
        $data = app(BackupExporter::class)->exportSchedules([$role->fresh()], false, $exportJob)['json'];
        // What the file carries, not what the exporter holds.
        $data = json_decode(json_encode($data), true);

        if ($mutate) {
            $data = $mutate($data);
        }

        $importJob = BackupJob::create(['user_id' => $role->user_id, 'type' => 'import', 'status' => 'processing']);
        $this->report = app(BackupImporter::class)->importSchedules($data, [0], $role->user_id, $importJob);

        return Role::where('user_id', $role->user_id)->where('id', '!=', $role->id)->latest('id')->firstOrFail();
    }

    /** A backup names no voter, so every vote comes back without one; all of them used to be lost. */
    public function test_a_polls_votes_come_back_without_their_voters(): void
    {
        $role = $this->createRole($this->createOwner());
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);
        $poll = EventPoll::create(['event_id' => $event->id, 'question' => 'Which song?', 'options' => ['Blue', 'Green']]);
        foreach ([0, 1, 1] as $option) {
            $poll->votes()->create(['user_id' => $this->createOwner()->id, 'option_index' => $option, 'event_date' => '2031-04-01']);
        }

        $restored = $this->roundTrip($role);

        $copy = EventPoll::whereRelation('event', 'creator_role_id', $restored->id)->sole();
        $this->assertSame([0 => 1, 1 => 2], $copy->getResults('2031-04-01'));
        $this->assertSame([null, null, null], DB::table('event_poll_votes')->where('event_poll_id', $copy->id)->pluck('user_id')->all());

        // One vote a person still holds for the people who vote on it here.
        $voter = $this->createOwner();
        $copy->votes()->create(['user_id' => $voter->id, 'option_index' => 0, 'event_date' => '2031-04-01']);
        $this->expectException(UniqueConstraintViolationException::class);
        $copy->votes()->create(['user_id' => $voter->id, 'option_index' => 1, 'event_date' => '2031-04-01']);
    }

    private function giftCard(Role $role, string $code): GiftCard
    {
        return GiftCard::create([
            'role_id' => $role->id, 'code' => $code, 'secret' => str_repeat('s', 32), 'amount' => 50, 'remaining_amount' => 30,
            'currency_code' => 'USD', 'status' => 'active', 'payment_method' => 'cash', 'purchaser_name' => 'Pat',
            'purchaser_email' => 'pat@example.com', 'recipient_name' => 'Rae', 'recipient_email' => 'rae@example.com',
        ]);
    }

    /**
     * A code is unique on the whole install, and a restore usually lands beside the schedule it was
     * taken from, whose cards still hold theirs: each card was then refused, and its money lost.
     */
    public function test_a_gift_card_whose_code_is_taken_is_given_a_new_one(): void
    {
        $role = $this->createRole($this->createOwner());
        $this->giftCard($role, 'AAAABBBBCCCC');
        $free = $this->giftCard($role, 'DDDDEEEEFFFF');

        $restored = $this->roundTrip($role, function (array $data) use ($free) {
            $free->delete();

            return $data;
        });

        $cards = GiftCard::where('role_id', $restored->id)->orderBy('id')->get();
        $this->assertCount(2, $cards);
        $this->assertSame(['30.000', 'DDDDEEEEFFFF'], [$cards[0]->remaining_amount, $cards[1]->code]);
        $this->assertNotSame('AAAABBBBCCCC', $cards[0]->code);
        $this->assertMatchesRegularExpression('/^['.GiftCard::CODE_ALPHABET.']{12}$/', $cards[0]->code);
        $this->assertSame('AAAABBBBCCCC', GiftCard::where('role_id', $role->id)->sole()->code, 'the original keeps its own');

        // The summary says which, on the page and in the mail.
        $warning = __('messages.backup_gift_card_codes_changed', ['codes' => 'AAAA-BBBB-CCCC → '.$cards[0]->formattedCode()]);
        $this->assertSame([$warning], $this->report[0]['warnings']);
        $mail = new BackupImportComplete($this->report);
        $mail->assertSeeInHtml($warning);
        $mail->assertSeeInText($warning);
    }

    public function test_gift_cards_whose_codes_are_free_keep_them_without_a_word(): void
    {
        $role = $this->createRole($this->createOwner());
        $card = $this->giftCard($role, 'AAAABBBBCCCC');

        $restored = $this->roundTrip($role, function (array $data) use ($card) {
            $card->delete();

            return $data;
        });

        $this->assertSame('AAAABBBBCCCC', GiftCard::where('role_id', $restored->id)->sole()->code);
        $this->assertSame([], $this->report[0]['warnings']);
    }
}
