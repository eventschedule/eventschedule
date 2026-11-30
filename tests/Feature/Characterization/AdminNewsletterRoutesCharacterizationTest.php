<?php

namespace Tests\Feature\Characterization;

use App\Models\Newsletter;
use App\Models\NewsletterRecipient;
use App\Models\NewsletterSegment;
use App\Models\NewsletterSegmentUser;
use App\Models\NewsletterTemplate;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The platform admin's newsletter door (AdminNewsletterController): every route no test requested
 * (CI's route records of 2026-11-30), each requested once before the newsletter split
 * (docs/REFACTOR_PLAN.md, the newsletter domain), pinning its answer and its effect. The owner's
 * door has a file of its own (NewsletterOwnerRoutesCharacterizationTest).
 */
class AdminNewsletterRoutesCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->admin = $this->createOwner(true);
    }

    private function asAdmin()
    {
        return $this->withSession(['admin_password_confirmed_at' => now()->timestamp])->actingAs($this->admin);
    }

    private function newsletter(array $attrs = []): Newsletter
    {
        return Newsletter::create($attrs + [
            'role_id' => null,
            'user_id' => $this->admin->id,
            'type' => 'admin',
            'subject' => 'Platform news',
            'template' => 'modern',
            'status' => 'draft',
            'blocks' => [['id' => 'b1', 'type' => 'text', 'data' => ['content' => '<p>Hello</p>']]],
        ]);
    }

    private function hash($row): array
    {
        return ['hash' => UrlUtils::encodeId($row->id)];
    }

    private function blocks(array $extra = []): string
    {
        return json_encode(array_merge([['id' => 'b1', 'type' => 'text', 'data' => ['content' => '<p>Hi</p>']]], $extra));
    }

    public function test_update_saves_and_keeps_an_offer_block_and_refuses_once_sent(): void
    {
        $newsletter = $this->newsletter();
        $from = route('admin.newsletters.edit', $this->hash($newsletter));

        $this->asAdmin()->from($from)->put(route('admin.newsletters.update', $this->hash($newsletter)), [
            'subject' => 'Renamed',
            'template' => 'classic',
            'blocks' => $this->blocks([['id' => 'o1', 'type' => 'offer', 'data' => []]]),
        ])->assertRedirect($from)->assertSessionHas('status', __('messages.newsletter_saved'));

        $newsletter->refresh();
        $this->assertSame('Renamed', $newsletter->subject);
        $this->assertSame('classic', $newsletter->template);
        $this->assertSame(['text', 'offer'], array_column($newsletter->blocks, 'type'));
        $this->assertNull($newsletter->event_ids);

        $newsletter->update(['status' => 'sent']);
        $this->asAdmin()->withHeader('X-Save-Before-Action', '1')
            ->putJson(route('admin.newsletters.update', $this->hash($newsletter)), ['subject' => 'Late', 'template' => 'modern'])
            ->assertStatus(409)
            ->assertExactJson(['message' => __('messages.newsletter_already_sent')]);
    }

    public function test_delete_cancels_and_is_refused_while_sending(): void
    {
        $sending = $this->newsletter(['status' => 'sending']);
        $this->asAdmin()->from(route('admin.newsletters.index'))->delete(route('admin.newsletters.delete', $this->hash($sending)))
            ->assertSessionHas('error', __('messages.newsletter_is_sending'));
        $this->assertSame('sending', $sending->fresh()->status);

        $draft = $this->newsletter();
        $this->asAdmin()->delete(route('admin.newsletters.delete', $this->hash($draft)))
            ->assertRedirect(route('admin.newsletters.index'))
            ->assertSessionHas('status', __('messages.newsletter_deleted'));
        $this->assertSame('cancelled', $draft->fresh()->status);
    }

    public function test_schedule_and_cancel(): void
    {
        $newsletter = $this->newsletter();
        $from = route('admin.newsletters.edit', $this->hash($newsletter));

        $this->asAdmin()->from($from)->post(route('admin.newsletters.schedule', $this->hash($newsletter)), ['scheduled_at' => now()->subDays(2)->format('Y-m-d H:i')])
            ->assertSessionHasErrors('scheduled_at');

        $this->asAdmin()->from($from)->post(route('admin.newsletters.schedule', $this->hash($newsletter)), ['scheduled_at' => now()->addDay()->format('Y-m-d H:i')])
            ->assertRedirect($from)->assertSessionHas('status', __('messages.newsletter_scheduled'));
        $this->assertSame('scheduled', $newsletter->fresh()->status);
        $this->assertNotNull($newsletter->fresh()->scheduled_at);

        $this->asAdmin()->from($from)->post(route('admin.newsletters.cancel', $this->hash($newsletter)))
            ->assertSessionHas('status', __('messages.newsletter_cancelled'));
        $this->assertSame('draft', $newsletter->fresh()->status);
        $this->assertNull($newsletter->fresh()->scheduled_at);

        $this->asAdmin()->from($from)->post(route('admin.newsletters.cancel', $this->hash($newsletter)))
            ->assertSessionHas('error', __('messages.newsletter_not_scheduled'));
    }

    public function test_clone_is_a_fresh_draft_by_whoever_cloned_it(): void
    {
        $author = $this->createOwner(true);
        $sent = $this->newsletter(['user_id' => $author->id, 'status' => 'sent', 'sent_count' => 9, 'open_count' => 4]);

        $response = $this->asAdmin()->post(route('admin.newsletters.clone', $this->hash($sent)));

        $copy = Newsletter::where('id', '!=', $sent->id)->sole();
        $response->assertRedirect(route('admin.newsletters.edit', $this->hash($copy)))->assertSessionHas('status', __('messages.newsletter_cloned'));
        $this->assertSame('draft', $copy->status);
        $this->assertSame(0, $copy->sent_count);
        $this->assertSame(0, $copy->open_count);
        $this->assertSame($this->admin->id, $copy->user_id);
        $this->assertSame('Platform news', $copy->subject);
    }

    public function test_previews_render_the_mail_with_an_offer_block(): void
    {
        $newsletter = $this->newsletter();

        $draft = $this->asAdmin()->postJson(route('admin.newsletters.preview_draft'), ['subject' => 'Draft', 'template' => 'modern', 'blocks' => $this->blocks()])
            ->assertOk()->json('html');
        $this->assertStringContainsString('Hi', $draft);

        $saved = $this->asAdmin()->postJson(route('admin.newsletters.preview', $this->hash($newsletter)))->assertOk()->json('html');
        $this->assertStringContainsString('Hello', $saved);

        $typed = $this->asAdmin()->postJson(route('admin.newsletters.preview', $this->hash($newsletter)), ['subject' => 'Typed', 'blocks' => $this->blocks()])->assertOk()->json('html');
        $this->assertStringContainsString('Hi', $typed);
        $this->assertSame('Platform news', $newsletter->fresh()->subject);
    }

    public function test_a_test_send_goes_to_the_admin_alone_and_is_marked_a_test(): void
    {
        $newsletter = $this->newsletter();

        $this->asAdmin()->postJson(route('admin.newsletters.test_send', $this->hash($newsletter)), ['to' => 'schedule'])
            ->assertOk()
            ->assertExactJson(['message' => __('messages.newsletter_test_sent_to', ['email' => $this->admin->email])]);

        $row = NewsletterRecipient::where('newsletter_id', $newsletter->id)->sole();
        $this->assertSame('test', $row->status);
        $this->assertSame($this->admin->email, $row->email);
        $this->assertSame($this->admin->id, $row->user_id);

        $this->asAdmin()->postJson(route('admin.newsletters.test_send', $this->hash($newsletter)))->assertOk();
        $this->asAdmin()->postJson(route('admin.newsletters.test_send', $this->hash($newsletter)))->assertOk();
        $this->asAdmin()->postJson(route('admin.newsletters.test_send', $this->hash($newsletter)))
            ->assertStatus(429)
            ->assertExactJson(['message' => __('messages.please_wait').'...']);

        // Counted per admin: another admin can still send a test.
        $other = $this->createOwner(admin: true);
        $this->withSession(['admin_password_confirmed_at' => now()->timestamp])->actingAs($other)
            ->postJson(route('admin.newsletters.test_send', $this->hash($newsletter)))
            ->assertOk()
            ->assertExactJson(['message' => __('messages.newsletter_test_sent_to', ['email' => $other->email])]);
    }

    public function test_the_audience_line_counts_platform_users_and_names_no_allowance(): void
    {
        $this->asAdmin()->getJson(route('admin.newsletters.audience'))
            ->assertOk()
            ->assertJson([
                'label' => __('messages.all_platform_users'),
                'allowance' => null,
                'ab' => null,
                'now_refusal' => null,
            ])
            ->assertJsonStructure(['count', 'refusal', 'timezone']);

        $segment = NewsletterSegment::create(['role_id' => null, 'name' => 'Admins only', 'type' => 'admins']);
        $this->asAdmin()->getJson(route('admin.newsletters.audience', ['segment_ids' => [$segment->id]]))
            ->assertOk()
            ->assertJsonPath('label', 'Admins only')
            ->assertJsonPath('count', 1);
    }

    public function test_stats_lists_recipients_without_the_tests(): void
    {
        $newsletter = $this->newsletter(['status' => 'sent']);
        NewsletterRecipient::create(['newsletter_id' => $newsletter->id, 'email' => 'reader@gmail.com', 'name' => 'Reader', 'token' => str_repeat('a', 64), 'status' => 'sent']);
        NewsletterRecipient::create(['newsletter_id' => $newsletter->id, 'email' => 'tester@gmail.com', 'name' => 'Tester', 'token' => str_repeat('b', 64), 'status' => 'test']);

        $response = $this->asAdmin()->get(route('admin.newsletters.stats', $this->hash($newsletter)))->assertOk();

        $this->assertSame(['reader@gmail.com'], $response->viewData('recipients')->pluck('email')->all());
    }

    public function test_search_users_finds_by_name_or_email_and_escapes_wildcards(): void
    {
        $found = User::factory()->create(['name' => 'Findable Person', 'email' => 'findme@gmail.com']);

        $this->asAdmin()->getJson(route('admin.users.search', ['q' => 'findme']))
            ->assertOk()
            ->assertJsonPath('0.id', $found->id);

        $this->asAdmin()->getJson(route('admin.users.search', ['q' => '%%']))
            ->assertOk()
            ->assertExactJson([]);

        $this->asAdmin()->getJson(route('admin.users.search', ['q' => 'x']))->assertStatus(422);
    }

    public function test_a_segment_is_renamed_given_members_by_account_and_deleted_unless_in_use(): void
    {
        $segment = NewsletterSegment::create(['role_id' => null, 'name' => 'Hand picked', 'type' => 'manual']);
        $member = User::factory()->create(['email' => 'Member@Gmail.com', 'name' => 'Member']);
        $from = route('admin.newsletters.segment.edit', $this->hash($segment));

        $this->asAdmin()->from($from)->put(route('admin.newsletters.segment.update', $this->hash($segment)), ['name' => 'Chosen'])
            ->assertSessionHas('status', __('messages.segment_updated'));
        $this->assertSame('Chosen', $segment->fresh()->name);

        $this->asAdmin()->from($from)->post(route('admin.newsletters.segment.user.store', $this->hash($segment)), ['user_id' => $member->id])
            ->assertSessionHas('status', __('messages.subscriber_added'));
        $row = NewsletterSegmentUser::where('newsletter_segment_id', $segment->id)->sole();
        $this->assertSame(['member@gmail.com', 'Member', $member->id], [$row->email, $row->name, $row->user_id]);

        $this->asAdmin()->from($from)->post(route('admin.newsletters.segment.user.store', $this->hash($segment)), ['user_id' => $member->id])
            ->assertSessionHas('error', __('messages.email_already_in_segment'));

        $this->asAdmin()->from($from)->delete(route('admin.newsletters.segment.user.delete', ['hash' => UrlUtils::encodeId($segment->id), 'userHash' => UrlUtils::encodeId($row->id)]))
            ->assertSessionHas('status', __('messages.subscriber_removed'));
        $this->assertSame(0, NewsletterSegmentUser::count());

        $this->newsletter(['segment_ids' => [$segment->id]]);
        $this->asAdmin()->from($from)->delete(route('admin.newsletters.segment.delete', $this->hash($segment)))
            ->assertSessionHas('error', __('messages.segment_in_use'));
        Newsletter::query()->update(['status' => 'sent']);
        $this->asAdmin()->from($from)->delete(route('admin.newsletters.segment.delete', $this->hash($segment)))
            ->assertSessionHas('status', __('messages.segment_deleted'));
        $this->assertNull(NewsletterSegment::find($segment->id));
    }

    public function test_templates_are_stored_edited_previewed_and_deleted_and_a_system_one_is_left_alone(): void
    {
        $this->asAdmin()->post(route('admin.newsletters.template.store'), ['name' => 'Monthly', 'template' => 'bold', 'blocks' => $this->blocks([['id' => 'o1', 'type' => 'offer', 'data' => []]])])
            ->assertRedirect(route('admin.newsletters.templates'))
            ->assertSessionHas('status', __('messages.template_saved'));
        $template = NewsletterTemplate::whereNull('role_id')->sole();
        $this->assertSame(['text', 'offer'], array_column($template->blocks, 'type'));

        $this->asAdmin()->get(route('admin.newsletters.template.edit', $this->hash($template)))->assertOk()->assertViewIs('admin.newsletters.template-edit');

        $this->asAdmin()->from(route('admin.newsletters.templates'))->put(route('admin.newsletters.template.update', $this->hash($template)), ['name' => 'Monthly digest', 'template' => 'minimal', 'blocks' => $this->blocks()])
            ->assertSessionHas('status', __('messages.template_updated'));
        $this->assertSame(['Monthly digest', 'minimal'], [$template->fresh()->name, $template->fresh()->template]);

        $html = $this->asAdmin()->postJson(route('admin.newsletters.template.preview', $this->hash($template)))->assertOk()->json('html');
        $this->assertStringContainsString('Hi', $html);

        $system = NewsletterTemplate::create(['role_id' => null, 'user_id' => $this->admin->id, 'name' => 'Built in', 'template' => 'modern', 'blocks' => [], 'is_system' => true]);
        $this->asAdmin()->get(route('admin.newsletters.template.edit', $this->hash($system)))->assertForbidden();
        $this->asAdmin()->delete(route('admin.newsletters.template.delete', $this->hash($system)))->assertForbidden();

        $this->asAdmin()->from(route('admin.newsletters.templates'))->delete(route('admin.newsletters.template.delete', $this->hash($template)))
            ->assertSessionHas('status', __('messages.template_deleted'));
        $this->assertNull(NewsletterTemplate::find($template->id));
    }

    public function test_save_as_template_keeps_the_design_without_its_preview_text(): void
    {
        $newsletter = $this->newsletter(['template' => 'compact', 'style_settings' => ['backgroundColor' => '#112233', 'previewText' => 'Only this one']]);

        $this->asAdmin()->from(route('admin.newsletters.edit', $this->hash($newsletter)))
            ->post(route('admin.newsletters.save_as_template', $this->hash($newsletter)), ['template_name' => 'From a send'])
            ->assertSessionHas('status', __('messages.template_saved'));

        $template = NewsletterTemplate::whereNull('role_id')->sole();
        $this->assertSame(['From a send', 'compact'], [$template->name, $template->template]);
        $this->assertEquals($newsletter->blocks, $template->blocks);
        $this->assertEquals(Newsletter::designSettings($newsletter->style_settings), $template->style_settings);
        $this->assertSame('', $template->style_settings['previewText']);
        $this->assertSame('#112233', $template->style_settings['backgroundColor']);
    }

    public function test_an_image_upload_needs_no_plan_and_refuses_what_is_not_an_image(): void
    {
        Storage::fake(config('filesystems.default'));

        $this->asAdmin()->postJson(route('admin.newsletters.upload_image'))
            ->assertStatus(400)->assertExactJson(['error' => __('messages.no_file_uploaded')]);

        $this->asAdmin()->postJson(route('admin.newsletters.upload_image'), ['image' => UploadedFile::fake()->create('notes.txt', 1, 'text/plain')])
            ->assertStatus(400)->assertExactJson(['error' => __('messages.invalid_file_type')]);

        $this->asAdmin()->postJson(route('admin.newsletters.upload_image'), ['image' => UploadedFile::fake()->image('banner.png', 600, 200)])
            ->assertOk()->assertJsonStructure(['url']);
    }

    public function test_send_now_on_the_sync_queue_refuses_more_than_fifty(): void
    {
        config(['queue.default' => 'sync']);
        User::factory()->count(51)->create(['is_subscribed' => true]);
        $newsletter = $this->newsletter();

        $this->asAdmin()->from(route('admin.newsletters.index'))->post(route('admin.newsletters.send', $this->hash($newsletter)))
            ->assertSessionHas('error', __('messages.newsletter_sync_queue_limit'));
        $this->assertSame('draft', $newsletter->fresh()->status);
    }

    public function test_the_admin_door_is_closed_to_a_schedule_owner(): void
    {
        $owner = $this->createOwner();
        $newsletter = $this->newsletter();

        // The admin group turns anybody else away before the controller.
        $this->actingAs($owner)->get(route('admin.newsletters.stats', $this->hash($newsletter)))->assertRedirect();
        $this->actingAs($owner)->post(route('admin.newsletters.clone', $this->hash($newsletter)))->assertRedirect();
        $this->assertSame(1, Newsletter::count());
    }
}
