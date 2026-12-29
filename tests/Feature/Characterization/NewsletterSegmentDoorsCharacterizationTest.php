<?php

namespace Tests\Feature\Characterization;

use App\Models\Newsletter;
use App\Models\NewsletterSegment;
use App\Models\NewsletterSegmentUser;
use App\Models\Role;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the newsletter segments of a schedule and of the platform share: the addresses a manual one
 * holds, however they come (typed, pasted, imported, an account picked), what one is narrowed to, and
 * that one in use is kept (App\Actions\Newsletters\AddSegmentAddresses, UpdateSegmentAddress,
 * UpdateSegment, DeleteSegment). The routes themselves are requested in NewsletterOwnerRoutes- and
 * AdminNewsletterRoutesCharacterizationTest.
 */
class NewsletterSegmentDoorsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'venue');
    }

    private function segment(array $attrs = []): NewsletterSegment
    {
        return NewsletterSegment::create($attrs + ['role_id' => $this->role->id, 'name' => 'Regulars', 'type' => 'manual']);
    }

    private function p(array $more = []): array
    {
        return $more + ['role_id' => UrlUtils::encodeId($this->role->id)];
    }

    private function import(array $data, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->owner)->from(route('newsletter.import', $this->p()))->post(route('newsletter.import.store', $this->p()), $data);
    }

    private function update(NewsletterSegment $segment, array $data): TestResponse
    {
        return $this->actingAs($this->owner)->from(route('newsletter.segments', $this->p()))
            ->put(route('newsletter.segment.update', $this->p(['hash' => UrlUtils::encodeId($segment->id)])), $data);
    }

    /** @return list<array{0: string, 1: ?string, 2: ?int}> */
    private function rows(NewsletterSegment $segment): array
    {
        return $segment->segmentUsers()->orderBy('id')->get()->map(fn (NewsletterSegmentUser $row) => [$row->email, $row->name, $row->user_id])->all();
    }

    public function test_an_import_makes_a_segment_or_adds_to_one(): void
    {
        $known = User::factory()->create(['email' => 'known@gmail.com']);

        $this->import(['segment_target' => 'new', 'segment_name' => 'Imported', 'entries' => [
            ['email' => 'Known@Gmail.com', 'name' => 'Known'],
            ['email' => 'new@gmail.com'],
            ['email' => 'NEW@gmail.com', 'name' => 'Again'],
        ]])->assertRedirect(route('newsletter.segments', $this->p()))->assertSessionHas('status', __('messages.emails_imported', ['count' => 2]));

        $segment = NewsletterSegment::sole();
        $this->assertSame([$this->role->id, 'Imported', 'manual', null], [$segment->role_id, $segment->name, $segment->type, $segment->filter_criteria]);
        $this->assertSame([['known@gmail.com', 'Known', $known->id], ['new@gmail.com', '', null]], $this->rows($segment));
        $this->assertNotNull($segment->segmentUsers()->first()->created_at);
        $this->assertFalse(User::where('email', 'new@gmail.com')->exists(), 'an import makes nobody an account');

        $into = ['segment_target' => 'existing', 'segment_id' => UrlUtils::encodeId($segment->id)];
        $this->import($into + ['entries' => [['email' => 'new@gmail.com'], ['email' => 'third@gmail.com', 'name' => 'Third']]])
            ->assertSessionHas('status', __('messages.emails_imported', ['count' => 1]));
        $this->assertSame(['third@gmail.com', 'Third', null], $this->rows($segment)[2]);

        $this->import($into + ['entries' => [['email' => 'third@gmail.com']]])
            ->assertRedirect(route('newsletter.import', $this->p()))->assertSessionHas('error', __('messages.emails_already_in_segment'));
        $this->assertCount(3, $this->rows($segment));
    }

    /** The box for pasted addresses is posted with every kind of segment, and is a manual one's. */
    public function test_pasted_addresses_are_kept_for_a_manual_segment_alone(): void
    {
        foreach (['all_followers' => 0, 'manual' => 1] as $type => $kept) {
            $this->actingAs($this->owner)->post(route('newsletter.segment.store', $this->p()), ['name' => $type, 'type' => $type, 'emails' => 'a@gmail.com'])->assertSessionHasNoErrors();
            $this->assertCount($kept, $this->rows(NewsletterSegment::where('type', $type)->sole()));
        }
    }

    public function test_an_import_goes_only_into_a_manual_segment_of_this_schedule(): void
    {
        $entries = ['entries' => [['email' => 'new@gmail.com']]];
        $elsewhere = $this->segment(['role_id' => $this->createRole($this->owner, 'curator')->id]);

        foreach ([$elsewhere, $this->segment(['type' => 'all_followers']), $this->segment(['role_id' => null])] as $segment) {
            $this->import(['segment_target' => 'existing', 'segment_id' => UrlUtils::encodeId($segment->id)] + $entries)->assertNotFound();
        }
        $this->import(['segment_target' => 'new', 'segment_name' => 'Theirs'] + $entries, $this->createOwner())->assertForbidden();
        $this->import(['segment_target' => 'new'] + $entries)->assertSessionHasErrors('segment_name');
        $this->import(['segment_target' => 'new', 'segment_name' => 'x', 'entries' => [['email' => 'not one']]])->assertSessionHasErrors('entries.0.email');

        $this->assertSame(0, NewsletterSegmentUser::count());
        $this->assertSame(3, NewsletterSegment::count());
    }

    /**
     * MySQL reads "jose" and "josé" as one, and the pair (segment, address) is unique: until
     * 2026-12-29 the second of two such addresses was a 500, and the whole import was lost.
     */
    public function test_two_addresses_that_are_one_to_the_database_are_one(): void
    {
        $this->import(['segment_target' => 'new', 'segment_name' => 'Imported', 'entries' => [['email' => 'jose@gmail.com'], ['email' => 'josé@gmail.com'], ['email' => 'ana@gmail.com']]])
            ->assertSessionHas('status', __('messages.emails_imported', ['count' => 2]));

        $segment = NewsletterSegment::sole();
        $this->assertSame(['jose@gmail.com', 'ana@gmail.com'], array_column($this->rows($segment), 0));

        $this->import(['segment_target' => 'existing', 'segment_id' => UrlUtils::encodeId($segment->id), 'entries' => [['email' => 'josé@gmail.com']]])
            ->assertSessionHas('error', __('messages.emails_already_in_segment'));
    }

    /** Until 2026-12-29 each was a 500, the pasted list's with an empty segment left behind. */
    public function test_a_line_too_long_for_its_column_does_not_fail_the_list(): void
    {
        $long = str_repeat('n', 300);

        $this->actingAs($this->owner)->post(route('newsletter.segment.store', $this->p()), ['name' => 'Pasted', 'type' => 'manual', 'emails' => "a@gmail.com, {$long}\nb@gmail.com"])
            ->assertSessionHas('status', __('messages.segment_created'));
        $rows = $this->rows(NewsletterSegment::sole());
        $this->assertSame(['a@gmail.com', 'b@gmail.com'], array_column($rows, 0));
        $this->assertSame([255, null], [mb_strlen((string) $rows[0][1]), $rows[1][1]]);
    }

    /** Until 2026-12-29 the row kept the old address's account, and later mail to the new one was filed under it. */
    public function test_an_address_changed_to_another_is_that_ones_account(): void
    {
        $old = User::factory()->create(['email' => 'old@gmail.com']);
        $new = User::factory()->create(['email' => 'new@gmail.com']);
        $segment = $this->segment();
        // The same person on another list is not in the way.
        $this->segment()->segmentUsers()->create(['email' => 'new@gmail.com', 'name' => '', 'created_at' => now()]);
        $row = $segment->segmentUsers()->create(['email' => 'old@gmail.com', 'name' => 'Old', 'user_id' => $old->id, 'created_at' => now()]);
        $url = route('newsletter.segment.user.update', $this->p(['hash' => UrlUtils::encodeId($segment->id), 'userHash' => UrlUtils::encodeId($row->id)]));

        $this->actingAs($this->owner)->put($url, ['email' => 'Old@gmail.com', 'name' => 'Older'])->assertSessionHas('status', __('messages.subscriber_updated'));
        $this->assertSame([['old@gmail.com', 'Older', $old->id]], $this->rows($segment));

        $this->actingAs($this->owner)->put($url, ['email' => 'new@gmail.com'])->assertSessionHas('status', __('messages.subscriber_updated'));
        $this->assertSame([['new@gmail.com', '', $new->id]], $this->rows($segment));

        $this->actingAs($this->owner)->put($url, ['email' => 'nobody@gmail.com'])->assertSessionHas('status', __('messages.subscriber_updated'));
        $this->assertSame([['nobody@gmail.com', '', null]], $this->rows($segment));
    }

    public function test_what_a_segment_is_narrowed_to_changes_only_when_the_page_sent_it(): void
    {
        $event = $this->createEvent($this->role);
        $theirs = $this->createEvent($this->createRole($this->createOwner(), 'venue'));
        $group = $this->createGroup($this->role, ['name' => 'Jazz']);
        $theirGroup = $this->createGroup($this->createRole($this->createOwner(), 'venue'), ['name' => 'Rock']);
        $refused = __('messages.not_authorized');

        $buyers = $this->segment(['type' => 'ticket_buyers', 'filter_criteria' => ['event_id' => $event->id, 'date_from' => '2026-01-01']]);
        $this->update($buyers, ['name' => 'Renamed'])->assertSessionHas('status', __('messages.segment_updated'));
        $this->assertEquals(['Renamed', ['event_id' => $event->id, 'date_from' => '2026-01-01']], [$buyers->fresh()->name, $buyers->fresh()->filter_criteria]);

        $this->update($buyers, ['name' => 'Theirs', 'filter_criteria' => ['event_id' => UrlUtils::encodeId($theirs->id)]])->assertSessionHasErrors(['filter_criteria.event_id' => $refused]);
        $this->assertSame('Renamed', $buyers->fresh()->name);

        $this->update($buyers, ['name' => 'All', 'filter_criteria' => ['event_id' => '']])->assertSessionHas('status');
        $this->assertSame(['date_from' => '2026-01-01'], $buyers->fresh()->filter_criteria);
        $this->update($buyers, ['name' => 'One', 'filter_criteria' => ['event_id' => UrlUtils::encodeId($event->id)]])->assertSessionHas('status');
        $this->assertEquals(['date_from' => '2026-01-01', 'event_id' => $event->id], $buyers->fresh()->filter_criteria);

        // The event it already has stays a choice, though it is no longer one of the schedule's.
        $waiting = $this->segment(['type' => 'waitlist', 'filter_criteria' => ['event_id' => $theirs->id]]);
        $this->update($waiting, ['name' => 'Same', 'filter_criteria' => ['event_id' => UrlUtils::encodeId($theirs->id)]])->assertSessionHas('status');
        $this->update($waiting, ['name' => 'Everyone', 'filter_criteria' => ['event_id' => '']])->assertSessionHas('status');
        $this->assertSame(['Everyone', null], [$waiting->fresh()->name, $waiting->fresh()->filter_criteria]);

        $part = $this->segment(['type' => 'group', 'filter_criteria' => ['group_id' => 0]]);
        $this->update($part, ['name' => 'Theirs', 'filter_criteria' => ['group_id' => $theirGroup->id]])->assertSessionHasErrors(['filter_criteria.group_id' => $refused]);
        $this->update($part, ['name' => 'Jazz', 'filter_criteria' => ['group_id' => $group->id]])->assertSessionHas('status');
        $this->assertSame(['Jazz', ['group_id' => $group->id]], [$part->fresh()->name, $part->fresh()->filter_criteria]);

        // A kind with nothing to narrow keeps its row as it is.
        $everyone = $this->segment(['type' => 'all_followers']);
        $this->update($everyone, ['name' => 'Fans', 'filter_criteria' => ['event_id' => UrlUtils::encodeId($event->id)]])->assertSessionHas('status');
        $this->assertSame(['Fans', null], [$everyone->fresh()->name, $everyone->fresh()->filter_criteria]);
    }

    public function test_one_in_use_is_kept_by_the_newsletters_of_its_own_side(): void
    {
        config(['auth.admin_requires_two_factor' => false]);
        $admin = $this->createOwner(true);
        $own = $this->segment();
        $platforms = $this->segment(['role_id' => null, 'type' => 'admins']);
        $letter = fn (array $attrs) => Newsletter::create($attrs + ['user_id' => $admin->id, 'subject' => 'News', 'template' => 'modern', 'blocks' => []]);
        $sides = [
            [$own, fn () => $this->actingAs($this->owner)->from('/x')->delete(route('newsletter.segment.delete', $this->p(['hash' => UrlUtils::encodeId($own->id)]))), ['role_id' => $this->role->id, 'type' => 'schedule']],
            [$platforms, fn () => $this->withSession(['admin_password_confirmed_at' => now()->timestamp])->actingAs($admin)->from('/x')->delete(route('admin.newsletters.segment.delete', ['hash' => UrlUtils::encodeId($platforms->id)])), ['role_id' => null, 'type' => 'admin']],
        ];

        foreach ($sides as [$segment, $delete, $side]) {
            foreach (['draft', 'scheduled'] as $status) {
                $newsletter = $letter($side + ['status' => $status, 'segment_ids' => [$segment->id]]);
                $delete()->assertRedirect('/x')->assertSessionHas('error', __('messages.segment_in_use'));
                $newsletter->delete();
            }
            $letter($side + ['status' => 'sent', 'segment_ids' => [$segment->id]]);
            $letter($side + ['status' => 'draft', 'segment_ids' => [$segment->id + 1000]]);
            $delete()->assertRedirect('/x')->assertSessionHas('status', __('messages.segment_deleted'));
            $this->assertNull($segment->fresh());
        }
    }
}
