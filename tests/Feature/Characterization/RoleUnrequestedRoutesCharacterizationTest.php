<?php

namespace Tests\Feature\Characterization;

use App\Mail\ScheduleTransferInvite;
use App\Models\DismissedTimezoneWarning;
use App\Models\Role;
use App\Models\RoleTransfer;
use App\Models\User;
use App\Services\Ai\GeminiClient;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The RoleController routes no test requested (CI's route records of 2026-11-30), each requested
 * once before S2.6 splits the controller (docs/REFACTOR_PLAN.md): the twelve AI style and details
 * endpoints (on a schedule and on the new-schedule form), the two account-wide merge previews,
 * the curator's merge preview and dismiss, the venue search, back to the free plan, "this is not
 * me", the phone code pair, the link preview, the video search and save, resending an ownership
 * offer, the auto import test and dismissing the timezone notice. Nothing here reaches a
 * provider: the AI answers come from GeminiClient::fakeResponses(), the image endpoints stop at
 * the missing key, the link preview stops at an address it will not fetch, SMS is not set up,
 * and stray HTTP fails.
 */
class RoleUnrequestedRoutesCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config(['services.openai.api_key' => null, 'services.google.gemini_key' => null]);

        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'talent', ['name' => 'The Wanderers']);
    }

    protected function tearDown(): void
    {
        GeminiClient::fakeResponses(null);

        parent::tearDown();
    }

    private function sub(?Role $role = null): array
    {
        return ['subdomain' => ($role ?? $this->role)->subdomain];
    }

    private function stub(string $type, string $name, array $attrs = []): Role
    {
        $role = new Role;
        $role->subdomain = 'stub'.strtolower(Str::random(10));
        $role->type = $type;
        $role->name = $name;
        $role->address1 = $type === 'venue' ? $name : null;

        foreach ($attrs as $key => $value) {
            $role->{$key} = $value;
        }

        $role->save();

        return $role->fresh();
    }

    // The AI endpoints on a schedule.

    public function test_the_style_prompt_is_built_for_an_editor_and_refused_to_anyone_else(): void
    {
        $this->actingAs($this->createOwner())
            ->postJson(route('role.get_style_prompt', $this->sub()), ['elements' => ['accent_color']])
            ->assertStatus(403)
            ->assertExactJson(['error' => __('messages.not_authorized')]);

        $response = $this->actingAs($this->owner)
            ->postJson(route('role.get_style_prompt', $this->sub()), ['elements' => ['accent_color', 'header_image'], 'accent_color' => '#112233'])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertStringContainsString('The Wanderers', $response->json('prompt'));
        $this->assertSame(['header_image'], array_keys($response->json('image_prompts')));
    }

    public function test_the_details_prompt_names_the_schedule_it_is_for(): void
    {
        $this->actingAs($this->owner)
            ->postJson(route('role.get_schedule_details_prompt', $this->sub()), ['elements' => ['description'], 'name' => 'Night Owls'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJson(fn ($json) => $json->where('prompt', fn ($prompt) => str_contains($prompt, 'Night Owls'))->etc());

        $this->actingAs($this->owner)
            ->postJson(route('role.get_schedule_details_prompt', $this->sub()), ['elements' => ['nonsense'], 'name' => 'Night Owls'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('elements.0');
    }

    public function test_generating_the_style_returns_what_the_model_chose_and_counts_it(): void
    {
        GeminiClient::fakeResponses(fn () => [['accent_color' => '#123456']]);

        $this->actingAs($this->owner)
            ->postJson(route('role.generate_style', $this->sub()), ['elements' => ['accent_color'], 'style_instructions' => 'Dark and moody', 'save_instructions' => true])
            ->assertOk()
            ->assertExactJson(['success' => true, 'accent_color' => '#123456']);

        $this->assertSame('Dark and moody', $this->role->fresh()->ai_style_instructions);

        GeminiClient::fakeResponses(fn () => null);

        $this->actingAs($this->owner)
            ->postJson(route('role.generate_style', $this->sub()), ['elements' => ['accent_color']])
            ->assertStatus(500)
            ->assertExactJson(['error' => __('messages.ai_style_generation_failed')]);
    }

    public function test_generating_the_details_returns_what_the_model_wrote(): void
    {
        GeminiClient::fakeResponses(fn () => [['short_description' => 'Folk from the hills', 'description' => 'Long']]);

        $this->actingAs($this->owner)
            ->postJson(route('role.generate_schedule_details', $this->sub()), ['elements' => ['short_description'], 'name' => 'The Wanderers'])
            ->assertOk()
            ->assertExactJson(['success' => true, 'short_description' => 'Folk from the hills']);

        $this->actingAs($this->createOwner())
            ->postJson(route('role.generate_schedule_details', $this->sub()), ['elements' => ['short_description'], 'name' => 'The Wanderers'])
            ->assertStatus(403);
    }

    public function test_a_style_image_needs_an_ai_key_and_its_poll_reads_the_cache(): void
    {
        $this->actingAs($this->owner)
            ->postJson(route('role.generate_style_image', $this->sub()), ['image_type' => 'header_image', 'accent_color' => '#112233'])
            ->assertStatus(422)
            ->assertExactJson(['error' => __('messages.openai_key_required')]);

        Cache::put('ai_style_image_req-1', ['status' => 'processing'], 300);

        $this->actingAs($this->owner)
            ->getJson(route('role.poll_style_image', $this->sub() + ['requestId' => 'req-1']))
            ->assertOk()
            ->assertExactJson(['status' => 'processing']);

        $this->actingAs($this->owner)
            ->getJson(route('role.poll_style_image', $this->sub() + ['requestId' => 'req-2']))
            ->assertStatus(404)
            ->assertExactJson(['status' => 'not_found']);

        $this->actingAs($this->createOwner())
            ->getJson(route('role.poll_style_image', $this->sub() + ['requestId' => 'req-1']))
            ->assertStatus(403);
    }

    // The same endpoints on the new-schedule form, before there is a schedule. On a hosted
    // install (the suite's) they are the platform admin's alone.

    public function test_the_new_schedule_prompts_are_built_from_what_was_typed(): void
    {
        $admin = $this->createOwner(true);

        $this->actingAs($this->owner)
            ->postJson(route('role.get_style_prompt_new'), ['name' => 'Brass Night', 'type' => 'venue', 'elements' => ['font']])
            ->assertStatus(403)
            ->assertExactJson(['error' => __('messages.not_authorized')]);

        $response = $this->actingAs($admin)
            ->postJson(route('role.get_style_prompt_new'), ['name' => 'Brass Night', 'type' => 'venue', 'elements' => ['font', 'profile_image']])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertStringContainsString('Brass Night', $response->json('prompt'));
        $this->assertSame(['profile_image'], array_keys($response->json('image_prompts')));

        $this->actingAs($admin)
            ->postJson(route('role.get_schedule_details_prompt_new'), ['name' => 'Brass Night', 'elements' => ['short_description']])
            ->assertOk()
            ->assertJson(fn ($json) => $json->where('success', true)->where('prompt', fn ($prompt) => str_contains($prompt, 'Brass Night')));

        $this->actingAs($admin)
            ->postJson(route('role.get_style_prompt_new'), ['name' => 'Brass Night', 'type' => 'band', 'elements' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors('type');
    }

    public function test_the_new_schedule_generators_answer_from_the_model(): void
    {
        $admin = $this->createOwner(true);
        GeminiClient::fakeResponses(fn () => [['accent_color' => '#654321', 'short_description' => 'Horns', 'description' => 'More horns']]);

        $this->actingAs($admin)
            ->postJson(route('role.generate_style_new'), ['name' => 'Brass Night', 'type' => 'venue', 'elements' => ['accent_color']])
            ->assertOk()
            ->assertExactJson(['success' => true, 'accent_color' => '#654321']);

        $this->actingAs($admin)
            ->postJson(route('role.generate_schedule_details_new'), ['name' => 'Brass Night', 'elements' => ['description']])
            ->assertOk()
            ->assertExactJson(['success' => true, 'description' => 'More horns']);

        GeminiClient::fakeResponses(fn () => null);

        $this->actingAs($admin)
            ->postJson(route('role.generate_schedule_details_new'), ['name' => 'Brass Night', 'elements' => ['description']])
            ->assertStatus(500)
            ->assertExactJson(['error' => __('messages.ai_details_generation_failed')]);
    }

    public function test_the_new_schedule_image_needs_an_ai_key_and_its_poll_reads_the_cache(): void
    {
        $admin = $this->createOwner(true);
        $this->actingAs($admin)
            ->postJson(route('role.generate_style_image_new'), ['name' => 'Brass Night', 'type' => 'venue', 'image_type' => 'profile_image', 'accent_color' => '#112233'])
            ->assertStatus(422)
            ->assertExactJson(['error' => __('messages.openai_key_required')]);

        Cache::put('ai_style_image_req-3', ['status' => 'failed'], 300);

        $this->actingAs($admin)
            ->getJson(route('role.poll_style_image_new', ['requestId' => 'req-3']))
            ->assertOk()
            ->assertExactJson(['status' => 'failed']);

        $this->actingAs($admin)
            ->getJson(route('role.poll_style_image_new', ['requestId' => 'req-4']))
            ->assertStatus(404);
    }

    // Merging duplicates.

    public function test_the_account_wide_previews_count_a_group_and_refuse_a_mixed_one(): void
    {
        $real = $this->createRole($this->owner, 'venue', ['name' => 'Ozen Bar', 'city' => 'Tel Aviv', 'country_code' => 'il']);
        $orphan = $this->stub('venue', 'Ozen Bar', ['city' => 'Tel Aviv', 'country_code' => 'il']);
        $this->followRole($this->owner, $orphan);
        $this->createEvent($real)->roles()->attach($orphan->id, ['is_accepted' => true]);

        $this->actingAs($this->owner)
            ->getJson(route('following.merge_venues_preview', ['target_id' => UrlUtils::encodeId($real->id), 'source_ids' => [UrlUtils::encodeId($orphan->id)]]))
            ->assertOk()
            ->assertExactJson([
                'source_count' => 1,
                'total_events' => 1,
                'overlap_events' => 1,
                'target_name' => 'Ozen Bar',
                'target_is_deleted' => false,
            ]);

        $a = $this->stub('talent', 'DJ Sam', ['country_code' => 'us']);
        $b = $this->stub('talent', 'DJ Sam', ['country_code' => 'us']);
        $this->followRole($this->owner, $a);
        $this->followRole($this->owner, $b);

        $this->actingAs($this->owner)
            ->getJson(route('following.merge_participants_preview', ['target_id' => UrlUtils::encodeId($a->id), 'source_ids' => [UrlUtils::encodeId($b->id)]]))
            ->assertOk()
            ->assertJsonPath('source_count', 1)
            ->assertJsonPath('target_name', 'DJ Sam');

        // A venue is not in the participants' groups.
        $this->actingAs($this->owner)
            ->getJson(route('following.merge_participants_preview', ['target_id' => UrlUtils::encodeId($a->id), 'source_ids' => [UrlUtils::encodeId($orphan->id)]]))
            ->assertStatus(403);

        $this->actingAs($this->owner)
            ->getJson(route('following.merge_participants_preview', ['target_id' => UrlUtils::encodeId($a->id)]))
            ->assertStatus(422);
    }

    public function test_the_curators_preview_and_dismiss_read_its_coming_events(): void
    {
        $curator = $this->createRole($this->owner, 'curator');
        $target = $this->createRole($this->owner, 'venue', ['name' => 'Dup Venue']);
        $source = $this->createRole($this->owner, 'venue', ['name' => 'Dup Venue', 'email_verified_at' => null]);
        $this->createEvent($curator)->roles()->attach($source->id, ['is_accepted' => false]);
        $this->createEvent($curator)->roles()->attach($target->id, ['is_accepted' => false]);

        $ids = ['target_id' => UrlUtils::encodeId($target->id), 'source_ids' => [UrlUtils::encodeId($source->id)]];

        $this->actingAs($this->owner)
            ->getJson(route('role.merge_venues_preview', $this->sub($curator) + $ids))
            ->assertOk()
            ->assertExactJson([
                'source_count' => 1,
                'total_events' => 1,
                'overlap_events' => 0,
                'target_name' => 'Dup Venue',
                'target_is_deleted' => false,
            ]);

        $this->actingAs($this->owner)
            ->getJson(route('role.merge_venues_preview', $this->sub($this->role) + $ids))
            ->assertStatus(403);

        $this->actingAs($this->owner)
            ->post(route('role.merge_venues_dismiss', $this->sub($curator)), ['venue_ids' => [UrlUtils::encodeId($target->id), UrlUtils::encodeId($source->id)]])
            ->assertRedirect(route('role.merge_venues', $this->sub($curator)));

        $this->assertDatabaseHas('dismissed_venue_merge_suggestions', ['user_id' => $this->owner->id, 'role_id' => $curator->id]);

        $this->actingAs($this->owner)
            ->getJson(route('role.merge_venues_preview', $this->sub($curator) + $ids))
            ->assertStatus(403);
    }

    // The rest of the schedule's own routes.

    public function test_the_venue_search_matches_an_email_or_a_phone_exactly(): void
    {
        $venue = $this->createRole($this->owner, 'venue', ['name' => 'Corner Hall', 'email' => 'hall@gmail.com']);

        $this->actingAs($this->owner)
            ->getJson(route('role.search', ['type' => 'venue', 'search' => 'hall@gmail.com']))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.name', 'Corner Hall')
            ->assertJsonPath('0.subdomain', $venue->subdomain);

        $this->actingAs($this->owner)
            ->getJson(route('role.search', ['type' => 'venue', 'search' => 'hall']))
            ->assertOk()
            ->assertExactJson([]);
    }

    public function test_back_to_the_free_plan_is_the_owners_and_only_free(): void
    {
        $this->role->forceFill(['plan_source' => 'admin'])->save();

        $this->actingAs($this->owner)
            ->post(route('role.change_plan', $this->sub() + ['plan_type' => 'pro']))
            ->assertStatus(422);

        $this->actingAs($this->createOwner())
            ->from('/somewhere')
            ->post(route('role.change_plan', $this->sub() + ['plan_type' => 'free']))
            ->assertRedirect('/somewhere')
            ->assertSessionHas('error', __('messages.unauthorized'));

        $this->actingAs($this->owner)
            ->from('/somewhere')
            ->post(route('role.change_plan', $this->sub() + ['plan_type' => 'free']))
            ->assertRedirect('/somewhere')
            ->assertSessionHas('message', __('messages.plan_changed'));

        $role = $this->role->fresh();
        $this->assertSame('free', $role->plan_type);
        $this->assertNull($role->plan_expires);
        $this->assertNull($role->plan_source);
    }

    public function test_this_is_not_me_shows_its_page_for_a_placeholder_only(): void
    {
        $placeholder = $this->stub('talent', 'The Wandering Few', ['timezone' => 'America/New_York', 'plan_type' => 'free']);

        $this->get(route('role.claim.not_me', ['subdomain' => $placeholder->subdomain]))
            ->assertOk()
            ->assertViewIs('role.claim-not-me')
            ->assertSee('The Wandering Few');

        $this->get(route('role.claim.not_me', $this->sub()))
            ->assertRedirect(app_url());
    }

    public function test_the_phone_code_pair_refuses_strangers_and_verifies_the_stored_code(): void
    {
        $this->role->forceFill(['phone' => '+14155550100'])->save();

        $this->actingAs($this->createOwner())
            ->postJson(route('role.phone.send_code', $this->sub()))
            ->assertStatus(403);

        // SMS is not set up on this install, so the code cannot go out.
        $this->actingAs($this->owner)
            ->postJson(route('role.phone.send_code', $this->sub()))
            ->assertStatus(500)
            ->assertExactJson(['success' => false, 'message' => __('messages.failed_to_send_sms')]);

        $this->actingAs($this->owner)
            ->postJson(route('role.phone.verify_code', $this->sub()), ['code' => '111111'])
            ->assertStatus(422)
            ->assertExactJson(['success' => false, 'message' => __('messages.phone_verification_code_invalid')]);

        Cache::put('role_phone_verify_code_'.$this->role->id, '123456', now()->addMinutes(10));

        $this->actingAs($this->owner)
            ->postJson(route('role.phone.verify_code', $this->sub()), ['code' => '123456'])
            ->assertOk()
            ->assertExactJson(['success' => true, 'message' => __('messages.phone_verified')]);

        $this->assertNotNull($this->role->fresh()->phone_verified_at);
        $this->assertNull(Cache::get('role_phone_verify_code_'.$this->role->id));
    }

    public function test_the_link_preview_refuses_a_stranger_and_an_address_it_will_not_fetch(): void
    {
        $this->actingAs($this->createOwner())
            ->postJson(route('role.preview_link', $this->sub()), ['url' => 'https://www.instagram.com/band/'])
            ->assertStatus(403)
            ->assertExactJson(['error' => __('messages.not_authorized')]);

        $this->actingAs($this->owner)
            ->postJson(route('role.preview_link', $this->sub()), ['url' => 'not a link'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('url');

        $this->actingAs($this->owner)
            ->postJson(route('role.preview_link', $this->sub()), ['url' => 'http://127.0.0.1/admin'])
            ->assertStatus(422)
            ->assertExactJson(['error' => __('messages.invalid_url')]);
    }

    public function test_the_video_search_and_save_belong_to_the_curators_people(): void
    {
        $curator = $this->createRole($this->owner, 'curator');
        $talent = $this->createRole($this->owner, 'talent', ['email_verified_at' => null, 'youtube_links' => json_encode([])]);
        $this->createEvent($curator)->roles()->attach($talent->id, ['is_accepted' => true]);

        // No YouTube key on this install: the search says it is not available, never "nothing
        // found", which the Videos tab would answer with a Skip.
        $this->actingAs($this->owner)
            ->getJson(route('role.search_youtube', $this->sub($curator) + ['q' => 'live set']))
            ->assertOk()
            ->assertExactJson(['success' => false, 'status' => 'unavailable', 'message' => __('messages.youtube_search_unavailable')]);

        $this->actingAs($this->owner)
            ->getJson(route('role.search_youtube', $this->sub($curator)))
            ->assertOk()
            ->assertExactJson(['success' => false, 'message' => __('messages.query_required')]);

        $this->actingAs($this->createOwner())
            ->getJson(route('role.search_youtube', $this->sub($curator) + ['q' => 'live set']))
            ->assertStatus(403);

        $this->actingAs($this->owner)
            ->postJson(route('role.save_videos', $this->sub($curator)), [
                'role_id' => $talent->id,
                'videos' => [['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'title' => 'Live Set']],
            ])
            ->assertOk()
            ->assertExactJson(['success' => true, 'message' => __('messages.videos_saved_successfully')]);

        $this->assertSame(
            [['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'title' => 'Live Set', 'type' => 'youtube']],
            json_decode($talent->fresh()->youtube_links, true)
        );

        // Only a curator saves videos for its acts, not a venue the act plays at.
        $venue = $this->createRole($this->owner, 'venue');
        $this->createEvent($venue)->roles()->attach($talent->id, ['is_accepted' => true]);

        $this->actingAs($this->owner)
            ->postJson(route('role.save_videos', $this->sub($venue)), ['role_id' => $talent->id, 'videos' => []])
            ->assertStatus(403)
            ->assertExactJson(['success' => false, 'message' => __('messages.not_authorized')]);
    }

    public function test_resending_an_ownership_offer_mails_it_again(): void
    {
        Mail::fake();

        $this->actingAs($this->owner)
            ->from('/somewhere')
            ->post(route('role.transfer.resend', $this->sub()))
            ->assertRedirect('/somewhere')
            ->assertSessionHas('error', __('messages.not_found'));

        $transfer = new RoleTransfer;
        $transfer->role_id = $this->role->id;
        $transfer->from_user_id = $this->owner->id;
        $transfer->to_email = 'newowner@gmail.com';
        $transfer->save();

        $this->actingAs($this->owner)
            ->from('/somewhere')
            ->post(route('role.transfer.resend', $this->sub()))
            ->assertRedirect('/somewhere')
            ->assertSessionHas('message', __('messages.invite_resent'));

        Mail::assertSent(ScheduleTransferInvite::class, fn ($mail) => $mail->hasTo('newowner@gmail.com'));
    }

    public function test_the_import_test_asks_for_something_to_read_and_refuses_an_unsafe_address(): void
    {
        $this->actingAs($this->createOwner())
            ->postJson(route('role.test_import', $this->sub()))
            ->assertStatus(403);

        $this->actingAs($this->owner)
            ->postJson(route('role.test_import', $this->sub()), ['urls' => ['  '], 'cities' => ['']])
            ->assertOk()
            ->assertExactJson(['success' => false, 'message' => __('messages.please_enter_urls_or_cities')]);

        $this->actingAs($this->owner)
            ->postJson(route('role.test_import', $this->sub()), ['urls' => ['http://127.0.0.1/feed']])
            ->assertOk()
            ->assertExactJson(['success' => false, 'message' => __('messages.invalid_url')]);
    }

    public function test_dismissing_the_timezone_notice_remembers_the_set_it_was_about(): void
    {
        $curator = $this->createCurator($this->owner, ['timezone' => 'Asia/Jerusalem']);
        $event = $this->createEvent($curator, [
            'timezone' => 'America/New_York',
            'starts_at' => now()->addDays(30)->setTime(20, 0)->format('Y-m-d H:i:s'),
            'is_private' => false,
        ]);

        $this->actingAs($this->owner)
            ->post(route('role.timezone_warning_dismiss', $this->sub($curator)))
            ->assertRedirect(route('role.view_admin', $this->sub($curator) + ['tab' => 'schedule']));

        $this->assertSame(
            DismissedTimezoneWarning::hashForEventIds([$event->id]),
            DB::table('dismissed_timezone_warnings')->where('user_id', $this->owner->id)->where('role_id', $curator->id)->value('events_hash')
        );

        // Not a curator: refused, nothing written.
        $this->actingAs($this->owner)
            ->post(route('role.timezone_warning_dismiss', $this->sub()))
            ->assertRedirect(route('role.view_admin', $this->sub() + ['tab' => 'schedule']))
            ->assertSessionHas('error', __('messages.not_authorized'));

        $this->assertSame(1, DB::table('dismissed_timezone_warnings')->count());
    }
}
