<?php

namespace Tests\Feature\Setups;

use App\Actions\Setups\EndSetup;
use App\Console\Commands\PruneSetups;
use App\Mail\SetupNotMade;
use App\Models\SetupRequest;
use App\Models\SetupTopic;
use App\Models\User;
use App\Services\Accounts\AccountDeletionService;
use App\Services\Accounts\PersonalDataExportService;
use App\Services\Setups\DescribeIt;
use App\Services\Setups\SetupTopics;
use App\Services\Setups\SetupUploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** What people sent is let go of on time, whoever asks, and no request waits for ever. */
class SetupRetentionTest extends SetupTestCase
{
    private const THEIRS = ['email', 'words', 'refused_words', 'pictures', 'setup', 'setup_hash', 'result', 'address', 'role_id', 'user_id'];

    private function old(string $status, int $days, array $with = []): SetupRequest
    {
        $user = User::factory()->create(['email' => $status.$days.'@example.com', 'email_verified_at' => now()]);
        $then = now()->subDays($days)->subHour();
        $request = $this->request($user, $with + [
            'status' => $status, 'confirmed_at' => $status === SetupRequest::SENT ? null : $then, 'user_id' => $status === SetupRequest::SENT ? null : $user->id,
            'finished_at' => in_array($status, SetupRequest::ENDED, true) ? $then : null, 'refused_words' => 'later', 'setup' => ['name' => 'x'], 'setup_hash' => str_repeat('a', 64),
            'result' => ['topics' => ['till']], 'model_use' => ['calls' => 3], 'pictures' => SetupUploads::keep([UploadedFile::fake()->image('a.png', 90, 90)]),
        ]);
        DB::table('setup_requests')->where('id', $request->id)->update(['created_at' => $then, 'updated_at' => $then]);

        return $request;
    }

    private function left(SetupRequest $request): array
    {
        return array_keys(array_filter($request->fresh()->only(self::THEIRS), filled(...)));
    }

    public function test_each_kind_is_emptied_after_its_days_and_its_numbers_stay(): void
    {
        config(['app.is_testing' => true]);
        $gone = [$this->old('sent', PruneSetups::UNCONFIRMED_DAYS), $this->old('refused', PruneSetups::NOT_MADE_DAYS), $this->old('failed', PruneSetups::NOT_MADE_DAYS),
            $this->old('ready', PruneSetups::REQUEST_DAYS), $this->old('live', PruneSetups::REQUEST_DAYS)];
        $kept = [$this->old('sent', PruneSetups::UNCONFIRMED_DAYS - 1), $this->old('refused', PruneSetups::NOT_MADE_DAYS - 1), $this->old('ready', PruneSetups::PICTURE_DAYS - 1)];
        $half = $this->old('ready', PruneSetups::PICTURE_DAYS);
        $files = fn (SetupRequest $request) => SetupUploads::disk()->exists($request->pictures[0]['path']);
        $stray = SetupUploads::keep([UploadedFile::fake()->image('b.png', 90, 90)])[0]['path'];
        touch(SetupUploads::disk()->path($stray), now()->subDays(2)->getTimestamp());

        $this->artisan('app:prune-setups')->assertSuccessful();

        foreach ($gone as $request) {
            $this->assertSame([], $this->left($request), $request->status);
            $this->assertFalse($files($request));
            $this->assertSame([$request->status, 'words', ['calls' => 3]], [$request->fresh()->status, $request->fresh()->door, $request->fresh()->model_use]);
            $this->get('/setup/'.$request->secret)->assertNotFound();
        }
        foreach ($kept as $request) {
            $this->assertTrue($files($request), $request->status);
            $this->assertContains('words', $this->left($request));
        }
        $this->assertFalse($files($half));
        $this->assertContains('words', $this->left($half));
        $this->assertCount(1, $half->fresh()->pictures, 'a later change still counts them');
        $this->assertFalse(SetupUploads::disk()->exists($stray));
        Mail::assertNothingOutgoing();
    }

    public function test_none_waits_for_ever_and_each_that_ends_is_mailed(): void
    {
        $held = $this->old('held', EndSetup::HELD_DAYS);
        $lost = $this->old('confirmed', 1, ['setup_hash' => null]);
        $young = $this->request($this->person(), ['status' => SetupRequest::HELD]);

        $this->artisan('app:finish-setups')->assertSuccessful();

        $this->assertSame(['refused', 'failed', 'held'], [$held->fresh()->status, $lost->fresh()->status, $young->fresh()->status]);
        Mail::assertSent(SetupNotMade::class, 2);
        $this->artisan('app:finish-setups')->assertSuccessful();
        Mail::assertSent(SetupNotMade::class, 2);
    }

    public function test_an_account_takes_its_requests_with_it_and_the_count_stays(): void
    {
        $user = $this->person();
        $request = $this->request($user, ['status' => SetupRequest::READY, 'result' => ['topics' => ['till']], 'pictures' => SetupUploads::keep([UploadedFile::fake()->image('a.png', 90, 90)])]);
        $unconfirmed = $this->request($user, ['status' => SetupRequest::SENT, 'user_id' => null, 'confirmed_at' => null]);
        SetupTopics::wantMail($request, 'till', true);

        $mine = app(PersonalDataExportService::class)->build($user);
        $this->assertSame([self::WORDS, self::WORDS], array_column($mine['schedules_asked_for'], 'words'));
        $this->assertSame(['till'], array_column($mine['features_to_hear_about'], 'topic'));
        // The one nobody confirmed may have been sent by somebody else, from their network.
        $this->assertSame([true, false], array_map(fn (array $row) => array_key_exists('ip_address', $row), $mine['schedules_asked_for']));

        $deletion = app(AccountDeletionService::class);
        $deletion->prepare($user);
        $user->delete();

        $this->assertSame([[], []], [$this->left($request), $this->left($unconfirmed)]);
        $this->assertFalse(SetupUploads::disk()->exists($request->pictures[0]['path']));
        $this->assertSame([1, null], [SetupTopic::count(), SetupTopic::value('user_id')]);
    }

    public function test_the_policy_says_so_only_while_it_can_be_used(): void
    {
        $says = 'When you ask us on the homepage to set up your schedule, Google (Gemini) reads your words and pictures';
        $this->get('/privacy')->assertOk()->assertDontSee($says);

        config(['app.is_nexus' => true, 'app.hosted' => true, 'services.google.gemini_key' => 'test-key']);
        DescribeIt::save(true, 40);
        $this->get('/privacy')->assertOk()->assertSee($says)->assertSee('3 days if you never confirm your address, 7 days if no schedule was made.');
        $this->assertSame([3, 7, 30, 90, 12], [PruneSetups::UNCONFIRMED_DAYS, PruneSetups::NOT_MADE_DAYS, PruneSetups::PICTURE_DAYS, PruneSetups::REQUEST_DAYS, PruneSetups::WISH_MONTHS]);
    }
}
