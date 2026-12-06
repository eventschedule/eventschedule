<?php

namespace Tests\Feature\Characterization;

use App\Models\Newsletter;
use App\Models\NewsletterAbTest;
use App\Models\NewsletterSegment;
use App\Models\NewsletterSegmentUser;
use App\Models\NewsletterTemplate;
use App\Models\Role;
use App\Models\User;
use App\Services\Audience\AudienceMailGuard;
use App\Services\Newsletters\NewsletterService;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The schedule owner's newsletter door (NewsletterController): every route no test requested (CI's
 * route records of 2026-11-30), each requested once before the newsletter split
 * (docs/REFACTOR_PLAN.md, the newsletter domain). The places where it did not do what the
 * platform admin's door does were decided by the owner on 2026-11-30 (the lane 4 map): a clone
 * is by whoever clones it, Schedule asks as Send now does, and a pasted list links its addresses
 * to their accounts as a single add and an import do. The offer block stays the platform's, and
 * uploading an image stays Pro on this door.
 *
 * Of 30 breaks planted in both doors and in the rules they lean on (NewsletterTheme, the events a
 * newsletter lists, AudienceMailGuard's pause and review, the optional-mail default), one is not
 * caught: Send now's own mail-pause check, because NewsletterService::send() asks the pause again
 * and answers it with the same words (its second copy).
 */
class NewsletterOwnerRoutesCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'venue');
    }

    private function newsletter(array $attrs = []): Newsletter
    {
        return Newsletter::create($attrs + [
            'role_id' => $this->role->id,
            'user_id' => $this->owner->id,
            'type' => 'schedule',
            'subject' => 'Schedule news',
            'template' => 'modern',
            'status' => 'draft',
            'blocks' => [['id' => 'b1', 'type' => 'text', 'data' => ['content' => '<p>Hello</p>']]],
        ]);
    }

    private function p(array $more = []): array
    {
        return $more + ['role_id' => UrlUtils::encodeId($this->role->id)];
    }

    private function h($row, array $more = []): array
    {
        return $this->p($more + ['hash' => UrlUtils::encodeId($row->id)]);
    }

    private function blocks(array $extra = []): string
    {
        return json_encode(array_merge([['id' => 'b1', 'type' => 'text', 'data' => ['content' => '<p>Hi</p>']]], $extra));
    }

    public function test_the_event_picker_lists_the_schedules_events_by_hash(): void
    {
        $event = $this->createEvent($this->role, ['name' => 'Open Mic', 'creator_role_id' => $this->role->id]);

        $rows = $this->actingAs($this->owner)->getJson(route('newsletter.events', $this->p()))->assertOk()->json();

        $this->assertSame(['Open Mic'], array_column($rows, 'name'));
        $this->assertSame(UrlUtils::encodeId($event->id), $rows[0]['hash']);
    }

    public function test_previews_render_the_mail_and_an_offer_block_is_dropped(): void
    {
        $newsletter = $this->newsletter();

        $saved = $this->actingAs($this->owner)->postJson(route('newsletter.preview', $this->h($newsletter)))->assertOk()->json('html');
        $this->assertStringContainsString('Hello', $saved);

        $typed = $this->actingAs($this->owner)->postJson(route('newsletter.preview', $this->h($newsletter)), ['subject' => 'Typed', 'blocks' => $this->blocks([['id' => 'o1', 'type' => 'offer', 'data' => ['title' => 'OFFER-MARK']]])])
            ->assertOk()->json('html');
        $this->assertStringContainsString('Hi', $typed);
        $this->assertStringNotContainsString('OFFER-MARK', $typed);
        $this->assertSame('Schedule news', $newsletter->fresh()->subject);
    }

    /** Decided 2026-11-30: the person who will send the copy answers for it (it kept the original author before). */
    public function test_a_clone_is_by_whoever_cloned_it(): void
    {
        $author = $this->createOwner();
        $this->role->users()->attach($author->id, ['level' => 'admin']);
        $sent = $this->newsletter(['user_id' => $author->id, 'status' => 'sent', 'sent_count' => 3]);

        $this->actingAs($this->owner)->post(route('newsletter.clone', $this->h($sent)))->assertRedirect();

        $copy = Newsletter::where('id', '!=', $sent->id)->sole();
        $this->assertSame('draft', $copy->status);
        $this->assertSame(0, $copy->sent_count);
        $this->assertSame($this->owner->id, $copy->user_id);
        $this->assertSame($author->id, $sent->fresh()->user_id);

        // So a paused member's copy of the owner's newsletter is held by the member's pause.
        $member = $this->createOwner();
        $this->role->users()->attach($member->id, ['level' => 'admin']);
        $this->actingAs($member)->post(route('newsletter.clone', $this->h($copy)))->assertRedirect();
        $membersCopy = Newsletter::where('user_id', $member->id)->sole();
        config(['app.hosted' => true, 'app.is_testing' => false]);
        AudienceMailGuard::pause($member, AudienceMailGuard::REASON_ADMIN, $this->createOwner(true));
        $this->assertSame('mail_paused', app(NewsletterService::class)->send($membersCopy->fresh())[0] ?? null);
    }

    /** Decided 2026-11-30: Schedule asks as Send now does (it asked the mail pause first before). */
    public function test_schedule_asks_whether_it_has_gone_before_the_mail_pause_as_send_now_does(): void
    {
        // The guard runs on hosted outside the test switch (as NewsletterAntiAbuseTest sets it),
        // where the app answers on its own host, so the requests go there.
        config(['app.hosted' => true, 'app.is_testing' => false, 'auth.admin_requires_two_factor' => false]);
        $sent = $this->newsletter(['status' => 'sent']);
        AudienceMailGuard::pause($this->owner, AudienceMailGuard::REASON_ADMIN, $this->createOwner(true));
        $from = app_url(route('newsletter.index', $this->p(), false));

        $this->actingAs($this->owner->fresh())->from($from)
            ->post(app_url(route('newsletter.schedule', $this->h($sent), false)), ['scheduled_at' => now()->addDay()->format('Y-m-d H:i')])
            ->assertSessionHas('error', __('messages.newsletter_already_sent'));

        // Send now, the same.
        $this->actingAs($this->owner->fresh())->from($from)
            ->post(app_url(route('newsletter.send', $this->h($sent), false)))
            ->assertSessionHas('error', __('messages.newsletter_already_sent'));
    }

    public function test_a_save_derives_the_events_it_lists_and_a_review_locks_it(): void
    {
        $event = $this->createEvent($this->role, ['creator_role_id' => $this->role->id]);
        $picked = json_encode([['id' => 'e1', 'type' => 'events', 'data' => ['useAllEvents' => false, 'eventIds' => [$event->id]]]]);

        $this->actingAs($this->owner)->post(route('newsletter.store', $this->p()), ['subject' => 'Picked', 'template' => 'modern', 'blocks' => $picked])->assertRedirect();
        $stored = Newsletter::where('subject', 'Picked')->sole();
        $this->assertSame([$event->id], $stored->event_ids);

        $this->actingAs($this->owner)->post(route('newsletter.store', $this->p()), ['subject' => 'No events', 'template' => 'modern', 'blocks' => $this->blocks()])->assertRedirect();
        $this->assertSame([], Newsletter::where('subject', 'No events')->sole()->event_ids);

        $from = route('newsletter.edit', $this->h($stored));
        $this->actingAs($this->owner)->from($from)->put(route('newsletter.update', $this->h($stored)), ['subject' => 'Picked', 'template' => 'modern', 'blocks' => $this->blocks()])
            ->assertSessionHas('status', __('messages.newsletter_saved'));
        $this->assertSame([], $stored->fresh()->event_ids);

        $stored->forceFill(['status' => 'review'])->save();
        $this->actingAs($this->owner)->from($from)->put(route('newsletter.update', $this->h($stored)), ['subject' => 'Changed under review', 'template' => 'modern'])
            ->assertSessionHas('error', __('messages.newsletter_in_review_locked'));
        $this->actingAs($this->owner)->withHeader('X-Save-Before-Action', '1')->putJson(route('newsletter.update', $this->h($stored)), ['subject' => 'Changed under review', 'template' => 'modern'])
            ->assertStatus(409)->assertExactJson(['message' => __('messages.newsletter_in_review_locked')]);
        $this->assertSame('Picked', $stored->fresh()->subject);
    }

    public function test_a_clone_of_an_ab_variant_is_on_no_test(): void
    {
        $abTest = NewsletterAbTest::create(['role_id' => $this->role->id, 'name' => 'T', 'test_field' => 'subject', 'sample_percentage' => 10, 'winner_criteria' => 'open_rate', 'winner_wait_hours' => 4, 'status' => 'pending']);
        $variant = $this->newsletter(['ab_test_id' => $abTest->id, 'ab_variant' => 'B']);

        $this->actingAs($this->owner)->post(route('newsletter.clone', $this->h($variant)))->assertRedirect();

        $copy = Newsletter::where('id', '!=', $variant->id)->sole();
        $this->assertNull($copy->ab_test_id);
        $this->assertNull($copy->ab_variant);
    }

    public function test_send_now_on_the_sync_queue_refuses_more_than_fifty(): void
    {
        config(['queue.default' => 'sync']);
        foreach (range(1, 51) as $i) {
            $fan = User::factory()->create(['email' => 'fan'.$i.'-'.Str::random(4).'@gmail.com', 'is_subscribed' => true, 'email_verified_at' => now()]);
            $this->role->users()->attach($fan->id, ['level' => 'follower']);
        }
        $newsletter = $this->newsletter();

        $this->actingAs($this->owner)->from(route('newsletter.index', $this->p()))->post(route('newsletter.send', $this->h($newsletter)))
            ->assertSessionHas('error', __('messages.newsletter_sync_queue_limit'));
        $this->assertSame('draft', $newsletter->fresh()->status);
    }

    public function test_saving_a_repeat_that_has_outgrown_the_plan_says_so(): void
    {
        $freeOwner = $this->createOwner();
        $free = $this->createFreeRole($freeOwner);
        foreach (range(1, 3) as $i) {
            $fan = User::factory()->create(['email' => 'reader'.$i.'-'.Str::random(4).'@gmail.com', 'is_subscribed' => true, 'email_verified_at' => now()]);
            $free->users()->attach($fan->id, ['level' => 'follower']);
        }
        $weekly = Newsletter::create(['role_id' => $free->id, 'user_id' => $freeOwner->id, 'subject' => 'Weekly', 'status' => 'draft', 'template' => 'modern', 'blocks' => [], 'type' => 'schedule']);
        $weekly->forceFill(['status' => 'scheduled', 'scheduled_at' => now()->addDay(), 'repeat' => ['every' => 'week', 'at' => now()->addDay()->format('Y-m-d H:i')]])->save();
        $params = ['role_id' => UrlUtils::encodeId($free->id), 'hash' => UrlUtils::encodeId($weekly->id)];

        // Four on the list (the three readers and the owner) weekly is twenty emails in a month of
        // five weeks, over Free's ten.
        $this->actingAs($freeOwner)->from(route('newsletter.edit', $params))->put(route('newsletter.update', $params), ['subject' => 'Weekly digest', 'template' => 'modern'])
            ->assertSessionHas('error', __('messages.newsletter_repeat_too_big', ['count' => number_format(20), 'limit' => number_format(10)]));
        $this->assertSame('Weekly digest', $weekly->fresh()->subject);
    }

    public function test_schedule_refuses_a_list_of_only_imported_addresses_on_a_free_plan(): void
    {
        $freeOwner = $this->createOwner();
        $free = $this->createFreeRole($freeOwner);
        // As NewsletterAntiAbuseTest runs it: hosted outside the test switch, on the app's own host.
        config(['app.is_testing' => false, 'auth.admin_requires_two_factor' => false]);
        $imported = NewsletterSegment::create(['role_id' => $free->id, 'name' => 'Imported list', 'type' => 'manual']);
        foreach (['lead1@mailbox.org', 'lead2@mailbox.org'] as $email) {
            NewsletterSegmentUser::create(['newsletter_segment_id' => $imported->id, 'email' => $email, 'name' => null, 'created_at' => now()]);
        }
        $newsletter = Newsletter::create(['role_id' => $free->id, 'user_id' => $freeOwner->id, 'subject' => 'Leads', 'status' => 'draft', 'template' => 'modern', 'blocks' => [], 'type' => 'schedule', 'segment_ids' => [$imported->id]]);
        $params = ['role_id' => UrlUtils::encodeId($free->id), 'hash' => UrlUtils::encodeId($newsletter->id)];

        $this->actingAs($freeOwner)->from(app_url(route('newsletter.edit', $params, false)))
            ->post(app_url(route('newsletter.schedule', $params, false)), ['scheduled_at' => now()->addDays(2)->format('Y-m-d H:i')])
            ->assertSessionHas('error', __('messages.newsletter_imported_unpaid'));
        $this->assertSame('draft', $newsletter->fresh()->status);
    }

    public function test_schedule_asks_for_verification_past_the_unverified_audience(): void
    {
        // The gate runs on hosted outside the test switch, where the app answers on its own host.
        config(['app.hosted' => true, 'app.is_testing' => false, 'auth.admin_requires_two_factor' => false, 'usage.audience_mail_unverified_max_recipients' => 1]);
        $this->owner->forceFill(['phone_verified_at' => null])->save();
        foreach (range(1, 2) as $i) {
            $fan = User::factory()->create(['email' => 'reader'.$i.'-'.Str::random(4).'@gmail.com', 'is_subscribed' => true, 'email_verified_at' => now()]);
            $this->role->users()->attach($fan->id, ['level' => 'follower']);
        }
        $newsletter = $this->newsletter();

        $this->actingAs($this->owner->fresh())->from(app_url(route('newsletter.edit', $this->h($newsletter), false)))
            ->post(app_url(route('newsletter.schedule', $this->h($newsletter), false)), ['scheduled_at' => now()->addDays(2)->format('Y-m-d H:i')])
            ->assertSessionHas('error', __('messages.newsletter_requires_verification', ['limit' => 1]));
        $this->assertSame('draft', $newsletter->fresh()->status);
    }

    /** Decided 2026-11-30: linked as a single add and an import link (it stored no account before). */
    public function test_a_pasted_manual_segment_links_its_addresses_to_their_accounts(): void
    {
        $known = User::factory()->create(['email' => 'known@gmail.com']);

        $this->actingAs($this->owner)->from(route('newsletter.segments', $this->p()))
            ->post(route('newsletter.segment.store', $this->p()), ['name' => 'Pasted', 'type' => 'manual', 'emails' => "Known@Gmail.com, Known\nnew@gmail.com\nnot-an-address\nknown@gmail.com, Twice"])
            ->assertSessionHas('status', __('messages.segment_created'));

        $rows = NewsletterSegmentUser::orderBy('email')->get();
        $this->assertSame(['known@gmail.com', 'new@gmail.com'], $rows->pluck('email')->all());
        $this->assertSame([$known->id, null], $rows->pluck('user_id')->all());
        $this->assertSame('Known', $rows[0]->name);
        $this->assertFalse(User::where('email', 'new@gmail.com')->exists(), 'no account is made for a pasted address');
    }

    public function test_a_manual_segments_members_are_added_with_their_account_edited_and_removed(): void
    {
        $segment = NewsletterSegment::create(['role_id' => $this->role->id, 'name' => 'Hand picked', 'type' => 'manual']);
        $known = User::factory()->create(['email' => 'known@gmail.com']);
        $from = route('newsletter.segment.edit', $this->h($segment));

        $this->actingAs($this->owner)->from($from)->post(route('newsletter.segment.user.store', $this->h($segment)), ['email' => ' Known@Gmail.com ', 'name' => 'Known'])
            ->assertSessionHas('status', __('messages.subscriber_added'));
        $row = NewsletterSegmentUser::sole();
        $this->assertSame(['known@gmail.com', $known->id], [$row->email, $row->user_id]);

        $this->actingAs($this->owner)->from($from)->post(route('newsletter.segment.user.store', $this->h($segment)), ['email' => 'known@gmail.com'])
            ->assertSessionHas('error', __('messages.email_already_in_segment'));

        $other = NewsletterSegmentUser::create(['newsletter_segment_id' => $segment->id, 'email' => 'other@gmail.com', 'name' => '', 'created_at' => now()]);
        $userParams = fn ($r) => $this->h($segment, ['userHash' => UrlUtils::encodeId($r->id)]);
        $this->actingAs($this->owner)->from($from)->put(route('newsletter.segment.user.update', $userParams($row)), ['email' => 'other@gmail.com'])
            ->assertSessionHas('error', __('messages.email_already_in_segment'));
        $this->actingAs($this->owner)->from($from)->put(route('newsletter.segment.user.update', $userParams($row)), ['email' => 'Renamed@Gmail.com', 'name' => 'Renamed'])
            ->assertSessionHas('status', __('messages.subscriber_updated'));
        $this->assertSame(['renamed@gmail.com', 'Renamed'], [$row->fresh()->email, $row->fresh()->name]);

        $this->actingAs($this->owner)->from($from)->delete(route('newsletter.segment.user.delete', $userParams($other)))
            ->assertSessionHas('status', __('messages.subscriber_removed'));
        $this->assertSame(1, NewsletterSegmentUser::count());
    }

    public function test_a_segment_is_deleted_unless_a_draft_or_scheduled_newsletter_uses_it(): void
    {
        $segment = NewsletterSegment::create(['role_id' => $this->role->id, 'name' => 'Followers', 'type' => 'all_followers']);
        $newsletter = $this->newsletter(['segment_ids' => [$segment->id]]);
        $from = route('newsletter.segments', $this->p());

        $this->actingAs($this->owner)->from($from)->delete(route('newsletter.segment.delete', $this->h($segment)))
            ->assertSessionHas('error', __('messages.segment_in_use'));

        $newsletter->update(['status' => 'sent']);
        $this->actingAs($this->owner)->from($from)->delete(route('newsletter.segment.delete', $this->h($segment)))
            ->assertSessionHas('status', __('messages.segment_deleted'));
        $this->assertNull(NewsletterSegment::find($segment->id));
    }

    public function test_templates_are_created_edited_previewed_and_deleted_and_a_system_one_is_left_alone(): void
    {
        $this->actingAs($this->owner)->get(route('newsletter.template.create', $this->p()))->assertOk()->assertViewIs('newsletter.template-edit');

        $template = NewsletterTemplate::create(['role_id' => $this->role->id, 'user_id' => $this->owner->id, 'name' => 'Mine', 'template' => 'modern', 'blocks' => json_decode($this->blocks(), true)]);
        $this->actingAs($this->owner)->get(route('newsletter.template.edit', $this->h($template)))->assertOk()->assertViewHas('events');

        $this->actingAs($this->owner)->from(route('newsletter.templates', $this->p()))
            ->put(route('newsletter.template.update', $this->h($template)), ['name' => 'Mine again', 'template' => 'bold', 'blocks' => $this->blocks([['id' => 'o1', 'type' => 'offer', 'data' => []]])])
            ->assertSessionHas('status', __('messages.template_updated'));
        $this->assertSame(['Mine again', 'bold', ['text']], [$template->fresh()->name, $template->fresh()->template, array_column($template->fresh()->blocks, 'type')]);

        $html = $this->actingAs($this->owner)->postJson(route('newsletter.template.preview', $this->h($template)))->assertOk()->json('html');
        $this->assertStringContainsString('Hi', $html);

        $system = NewsletterTemplate::create(['role_id' => $this->role->id, 'user_id' => $this->owner->id, 'name' => 'Built in', 'template' => 'modern', 'blocks' => [], 'is_system' => true]);
        $this->actingAs($this->owner)->get(route('newsletter.template.edit', $this->h($system)))->assertForbidden();
        $this->actingAs($this->owner)->delete(route('newsletter.template.delete', $this->h($system)))->assertForbidden();

        $this->actingAs($this->owner)->from(route('newsletter.templates', $this->p()))->delete(route('newsletter.template.delete', $this->h($template)))
            ->assertSessionHas('status', __('messages.template_deleted'));
        $this->assertNull(NewsletterTemplate::find($template->id));
    }

    public function test_save_as_template_keeps_the_design_and_empties_the_preview_text(): void
    {
        $newsletter = $this->newsletter(['template' => 'compact', 'style_settings' => ['backgroundColor' => '#112233', 'previewText' => 'Only this one']]);

        $this->actingAs($this->owner)->from(route('newsletter.edit', $this->h($newsletter)))
            ->post(route('newsletter.save_as_template', $this->h($newsletter)), ['template_name' => 'From a send'])
            ->assertSessionHas('status', __('messages.template_saved'));

        $template = NewsletterTemplate::where('role_id', $this->role->id)->sole();
        $this->assertSame(['From a send', 'compact', $this->owner->id], [$template->name, $template->template, $template->user_id]);
        $this->assertEquals($newsletter->blocks, $template->blocks);
        $this->assertSame('', $template->style_settings['previewText']);
        $this->assertSame('#112233', $template->style_settings['backgroundColor']);
    }

    public function test_an_image_upload_needs_pro(): void
    {
        Storage::fake(config('filesystems.default'));

        $this->actingAs($this->owner)->postJson(route('newsletter.upload_image', $this->p()), ['image' => UploadedFile::fake()->image('banner.png', 600, 200)])
            ->assertOk()->assertJsonStructure(['url']);

        $freeOwner = $this->createOwner();
        $free = $this->createFreeRole($freeOwner);
        $this->actingAs($freeOwner)->postJson(route('newsletter.upload_image', ['role_id' => UrlUtils::encodeId($free->id)]), ['image' => UploadedFile::fake()->image('banner.png', 600, 200)])
            ->assertForbidden()->assertExactJson(['error' => __('messages.not_authorized')]);
    }

    public function test_a_viewer_and_a_stranger_are_turned_away(): void
    {
        $newsletter = $this->newsletter();
        $viewer = $this->createOwner();
        $this->role->users()->attach($viewer->id, ['level' => 'viewer']);

        $this->actingAs($viewer)->postJson(route('newsletter.preview', $this->h($newsletter)))->assertForbidden();
        $this->actingAs($this->createOwner())->postJson(route('newsletter.save_as_template', $this->h($newsletter)), ['template_name' => 'X'])->assertForbidden();
        $this->assertSame(0, NewsletterTemplate::count());
    }
}
