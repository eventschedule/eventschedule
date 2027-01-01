<?php

namespace Tests\Feature\RouteAccess;

use App\Models\CalendarImportHold;
use App\Models\Event;
use App\Models\EventFeed;
use App\Models\EventFeedItem;
use App\Models\PromoterLink;
use App\Models\RoleSubscriber;
use App\Services\Calendars\CalendarArrival;
use App\Services\Feeds\FeedImporter;
use App\Services\Schedules\ActVideos;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Support\RouteAccess\World;

/** Who may use a schedule's own pages: its settings, its tabs, and the lists it keeps. */
class ScheduleRoutesTest extends RouteAccessTestCase
{
    protected function settings(): void
    {
        config([
            'services.map.geocoder_url' => 'https://geocoder.example.org/search', 'mail.default' => 'smtp', 'mail.from.address' => 'install@people.dev',
            'services.twilio.sid' => 'AC1', 'services.twilio.token' => 'token', 'services.twilio.from' => '+12125550199',
        ]);
    }

    protected function furnish(World $world): void
    {
        DB::table('roles')->where('id', $world->role->id)->update(['profile_image_url' => "profile-{$world->name}.png", 'phone' => '+972500000000', 'phone_verified_at' => null, 'feedback_enabled' => true, 'notification_email' => $world->secret('box').'@people.dev', 'notification_email_verified_at' => null]);
        $world->role->fresh()->forceFill(['email_settings' => ['host' => 'smtp.test', 'username' => 'u', 'password' => 'p', 'port' => 587, 'from_address' => $world->secret('from').'@people.dev', 'from_name' => 'Hall']])->save();
        foreach ([$world->role, $world->curator, $world->talent] as $role) {
            RoleSubscriber::create(['role_id' => $role->id, 'email' => $world->secret('subscriber')."-{$role->type}@people.dev", 'token' => "t-{$role->subdomain}", 'confirmed_at' => now()]);
        }
        $world->subscriber = RoleSubscriber::where('role_id', $world->role->id)->first();
        $world->held = RoleSubscriber::create(['role_id' => $world->role->id, 'email' => $world->secret('held').'@people.dev', 'token' => 'h-'.$world->name, 'held_at' => now()]);
        RoleSubscriber::create(['role_id' => $world->role->id, 'email' => $world->secret('waiting').'@people.dev', 'token' => 'w-'.$world->name]);
        $world->promoter = PromoterLink::create(['role_id' => $world->role->id, 'name' => $world->secret('promoter'), 'code' => 'DANA', 'commission_percent' => 5]);
        $world->act = $this->createRole($world->owner, 'talent', ['subdomain' => "act{$world->name}", 'name' => 'Act', 'youtube_links' => '[{"url":"https://www.youtube.com/watch?v=dQw4w9WgXcQ"}]']);
        DB::table('role_user')->where('role_id', $world->act->id)->delete();
        DB::table('roles')->where('id', $world->act->id)->update(['user_id' => null, 'email' => null, 'email_verified_at' => null]);
        $listed = $this->createEvent($world->curator, ['name' => 'Listed', 'creator_role_id' => $world->curator->id, 'timezone' => 'Asia/Tokyo']);
        $listed->roles()->attach([$world->act->id => ['is_accepted' => true], $world->role->id => ['is_accepted' => true]]);

        $world->arrival = $this->createEvent($world->role, ['name' => $world->secret('dentist'), 'is_draft' => true, 'import_source' => Event::IMPORT_GOOGLE, 'creator_role_id' => $world->role->id]);
        CalendarImportHold::create(['event_id' => $world->arrival->id, 'role_id' => $world->role->id, 'reason' => CalendarArrival::HOLD_REVIEW, 'was_public' => false]);

        $world->feed = $this->feed($world);
    }

    private function feed(World $world): EventFeed
    {
        $url = 'https://93.184.216.34/'.$world->name.'.ics';
        $feed = EventFeed::create([
            'role_id' => $world->role->id, 'added_by' => $world->owner->id, 'name' => $world->secret('feed'), 'url' => $url, 'url_hash' => EventFeed::hashOf($url),
            'host' => '93.184.216.34', 'kind' => EventFeed::KIND_CALENDAR, 'source_timezone' => 'UTC', 'can_see_leaving' => true,
            'publish_mode' => EventFeed::DRAFT, 'left_action' => EventFeed::LEFT_CANCEL, 'baseline_batch' => 'abcdef012345',
        ]);
        Http::swap(new HttpFactory);
        Http::fake(['93.184.216.34/*' => self::calendar()]);
        app(FeedImporter::class)->read($feed, microtime(true) + 30);
        $world->item = $feed->items()->firstOrFail();
        DB::table('event_feed_items')->where('id', $world->item->id)->update(['state' => EventFeedItem::STATE_IMPORTED]);
        DB::table('event_feeds')->where('id', $feed->id)->update(['last_checked_at' => now()->subDay()]);

        return $feed->fresh();
    }

    private static function calendar(): PromiseInterface
    {
        $day = now()->addDays(10)->format('Ymd');

        return Http::response("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Test//EN\r\nBEGIN:VEVENT\r\nUID:one\r\nSUMMARY:From the feed\r\nDTSTART:{$day}T190000Z\r\nDTEND:{$day}T210000Z\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n", 200, ['Content-Type' => 'text/calendar']);
    }

    public static function asks(): array
    {
        $at = fn (array $more = []) => fn (World $at) => ['to' => ['subdomain' => $at->sub()]] + $more;
        $curator = fn (array $more = []) => fn (World $at) => ['to' => ['subdomain' => $at->curator->subdomain]] + $more;
        $row = fn (string $key, array $more = []) => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'hash' => $its->hash($key)]] + $more;
        $feed = fn (array $more = []) => $row('feed', $more);
        $settings = fn (World $at) => ['name' => 'New name', 'email' => $at->role->email, 'timezone' => 'UTC', 'new_subdomain' => $at->sub()];
        $video = ['url' => 'https://www.youtube.com/watch?v=oHg5SJYRHA0', 'title' => 'Live'];
        $say = ['elements' => ['short_description'], 'name' => 'Hall', 'type' => 'venue'];
        $look = ['elements' => ['accent_color'], 'name' => 'Hall', 'type' => 'venue'];

        // Each tab of its page. A viewer opens three.
        $tabs = [];
        foreach (['schedule', 'availability', 'participants', 'templates', 'videos', 'appointments', 'seating', 'vendor-map', 'requests', 'feeds', 'followers', 'team', 'promoters', 'plan'] as $n => $tab) {
            $tabs["GET /{subdomain}/{tab} #{$tab}"] = fn (World $at) => ['to' => ['subdomain' => $tab === 'videos' ? $at->curator->subdomain : $at->sub(), 'tab' => $tab], 'gives' => 'ap-tabs', 'as' => $n < 3 ? 'member' : 'editor']
                + match ($tab) {
                    'plan' => ['on' => 'hosted'],
                    'requests' => ['first' => fn () => DB::table('event_role')->where('role_id', $at->role->id)->update(['is_accepted' => null])], // there is one while somebody waits
                    default => [],
                };
        }

        return $tabs + [
            // The page and its settings.
            'GET /{subdomain}/edit' => $at(['gives' => 'box-of-']),
            'PUT /{subdomain}/update' => fn (World $at) => ['to' => ['subdomain' => $at->sub()], 'with' => $settings($at)],
            'DELETE /{subdomain}/delete' => $at(),
            'DELETE /{subdomain}/delete-image' => $at(['with' => ['image_type' => 'profile']]),
            'POST /{subdomain}/change-plan/{plan_type}' => fn (World $at) => ['to' => ['subdomain' => $at->sub(), 'plan_type' => 'free']],
            'POST /{subdomain}/availability' => $at(['with' => ['available_days' => '[]', 'unavailable_days' => '["2027-02-03"]', 'month' => 2, 'year' => 2027]]),
            'GET /{subdomain}/audit-log' => fn (World $at) => ['to' => ['subdomain' => $at->sub()], 'gives' => 'change-of-', 'first' => fn () => DB::table('audit_logs')->insert(['action' => 'schedule.update', 'model_type' => 'Role', 'model_id' => $at->role->id, 'metadata' => $at->secret('change'), 'ip_address' => '', 'created_at' => now()])],
            'GET /{subdomain}/api/admin-calendar-events' => $at(['with' => ['month' => now()->addDays(7)->month, 'year' => now()->addDays(7)->year], 'gives' => 'night']),
            'POST /{subdomain}/preview-link' => $at(['with' => ['url' => 'https://93.184.216.34/page'], 'gives' => 'clean_url']),
            'POST /{subdomain}/timezone-warning/dismiss' => $curator(),
            'POST /{subdomain}/timezone-warning/fix-events' => $curator(['with' => ['timezone' => 'America/New_York']]),
            'POST /{subdomain}/update-all-slugs' => $at(['with' => ['slug_pattern' => '{event_name}']]),
            'POST /{subdomain}/update-all-categories' => $at(['with' => ['category_id' => 1]]),
            'POST /{subdomain}/test-import' => $at(['with' => ['urls' => ['https://93.184.216.34/events']], 'gives' => 'success']),

            // Its addresses, proved and tried.
            'POST /{subdomain}/phone/send-code' => $at(['with' => []]),
            'POST /{subdomain}/phone/verify-code' => fn (World $at) => ['to' => ['subdomain' => $at->sub()], 'with' => ['code' => '123456'], 'first' => fn () => Cache::put('role_phone_verify_code_'.$at->role->id, '123456', 600)],
            'POST /{subdomain}/notification-email/resend' => $at(),
            'GET /{subdomain}/resend' => fn (World $at) => ['to' => ['subdomain' => $at->sub()], 'first' => fn () => DB::table('roles')->where('id', $at->role->id)->update(['email_verified_at' => null])],
            'GET /{subdomain}/verify/{hash}' => function (World $at) {
                $link = parse_url(URL::temporarySignedRoute('role.verification.verify', now()->addHour(), ['subdomain' => $at->sub(), 'hash' => sha1($at->role->email)], false));
                parse_str($link['query'], $signed);

                return [
                    'to' => ['subdomain' => $at->sub(), 'hash' => sha1($at->role->email)], 'with' => $signed, 'may' => ['stranger'], 'not' => ['guest'],
                    'first' => fn () => DB::table('roles')->where('id', $at->role->id)->update(['email_verified_at' => null]),
                    'wrong' => ['not signed' => ['with' => ['signature' => 'no'], 'who' => 'stranger'], "not signed, the owner's own" => ['with' => ['signature' => 'no'], 'who' => 'owner']],
                ];
            },
            'POST /{subdomain}/test-email' => $at(['with' => ['email' => 'me@people.dev'], 'gives' => 'success']),
            'POST /{subdomain}/test-feedback-email' => $at(),
            'GET /{subdomain}/ticket-reminder-preview' => $at(['gives' => 'night']),

            // The map, the videos.
            'GET /{subdomain}/venue-map/status' => $curator(['gives' => 'venues']),
            'PUT /{subdomain}/venue-map/marks/{venue}' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->curator->subdomain, 'venue' => $its->hash('role')], 'with' => ['hidden' => 1], 'ignores' => true],
            'DELETE /{subdomain}/venue-map/marks/{venue}' => fn (World $at, World $its) => [
                'to' => ['subdomain' => $at->curator->subdomain, 'venue' => $its->hash('role')],
                'ignores' => true, // a mark on one's own map
                'first' => fn () => DB::table('venue_map_marks')->insert(['role_id' => $its->curator->id, 'venue_id' => $its->role->id, 'lat' => 1, 'lon' => 1]),
            ],
            'GET /{subdomain}/match-videos' => $curator(['gives' => 'acts']),
            'GET /{subdomain}/search-youtube' => $at(['with' => ['q' => 'jazz'], 'gives' => '"success"']),
            'POST /{subdomain}/save-video' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->curator->subdomain], 'with' => ['role_id' => $its->act->id, 'video_url' => $video['url'], 'video_title' => 'Live']],
            'POST /{subdomain}/save-videos' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->curator->subdomain], 'with' => ['role_id' => $its->act->id, 'videos' => [$video]]],
            'POST /{subdomain}/restore-video-act' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->curator->subdomain], 'with' => ['role_id' => $its->act->id], 'first' => fn () => DB::table('roles')->where('id', $its->act->id)->update(['youtube_links' => ActVideos::SKIPPED])],
            'POST /{subdomain}/remove-video' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->curator->subdomain], 'with' => ['role_hash' => $its->hash('act'), 'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ']],

            // The people who asked to hear from it, and the ones who sell for it.
            'DELETE /{subdomain}/subscribers/{hash}' => $row('subscriber', ['ignores' => true]),
            'POST /{subdomain}/subscribers/{hash}/approve' => $row('held', ['ignores' => true]),
            'DELETE /{subdomain}/subscribers-held' => $at(),
            'DELETE /{subdomain}/subscribers-unconfirmed' => $at(),
            'POST /{subdomain}/subscribers-review' => $at(['with' => ['review_signups' => 1]]),
            'POST /{subdomain}/promoters' => $at(['with' => ['name' => 'Avi']]),
            'PUT /{subdomain}/promoters/{hash}' => $row('promoter', ['with' => ['name' => 'Avi']]),
            'POST /{subdomain}/promoters/{hash}/archive' => $row('promoter'),
            'POST /{subdomain}/promoters/{hash}/restore' => fn (World $at, World $its) => $row('promoter', ['first' => fn () => PromoterLink::whereKey($its->promoter->id)->update(['archived_at' => now()])])($at, $its),

            // What reads events in from elsewhere.
            'GET /{subdomain}/feeds/add' => $at(['gives' => 'address']),
            'POST /{subdomain}/feeds/check' => $at(['with' => ['address' => 'https://93.184.216.34/new.ics'], 'http' => ['93.184.216.34/*' => self::calendar()], 'gives' => 'From the feed']),
            'POST /{subdomain}/feeds' => fn (World $at, World $its) => [
                'to' => ['subdomain' => $at->sub()],
                'with' => ['publish_mode' => 'draft', 'feed_token' => encrypt(['r' => $its->role->id, 'b' => $its->owner->id, 't' => now()->getTimestamp(), 'k' => EventFeed::KIND_CALENDAR, 'u' => 'https://93.184.216.34/new.ics', 'n' => 'New'])],
                // The token is the person's own: the admin has their own from their own check.
                'may' => ['owner'], 'not' => ['guest', 'stranger', 'follower', 'viewer', 'removed', 'rival', 'admin'],
            ],
            'GET /{subdomain}/feeds/{hash}' => $feed(['gives' => 'feed-of-']),
            'GET /{subdomain}/feeds/{hash}/edit' => $feed(['gives' => 'feed-of-']),
            'PUT /{subdomain}/feeds/{hash}' => $feed(['with' => ['name' => 'Town', 'publish_mode' => 'publish', 'source_timezone' => 'UTC']]),
            'DELETE /{subdomain}/feeds/{hash}' => $feed(['with' => ['its_events' => 'delete']]),
            'POST /{subdomain}/feeds/{hash}/read' => $feed(),
            'POST /{subdomain}/feeds/{hash}/pause' => $feed(),
            'POST /{subdomain}/feeds/{hash}/resume' => fn (World $at, World $its) => $feed(['first' => fn () => DB::table('event_feeds')->where('id', $its->feed->id)->update(['paused_at' => now(), 'pause_reason' => EventFeed::PAUSED_BY_OWNER])])($at, $its),
            'POST /{subdomain}/feeds/{hash}/review' => fn (World $at, World $its) => $row('feed', ['with' => ['publish_one' => $its->hash('item')]])($at, $its),
            'POST /{subdomain}/feeds/{hash}/publish-all' => $feed(),
            'POST /{subdomain}/feeds/{hash}/decide/{item}' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'hash' => $its->hash('feed'), 'item' => $its->hash('item')], 'with' => ['answer' => 'apply'], 'first' => fn () => DB::table('event_feed_items')->where('id', $its->item->id)->update(['state' => EventFeedItem::STATE_DECIDE, 'pending' => json_encode(['decide' => ['kind' => 'gone']])])],
            'POST /{subdomain}/feeds/{hash}/undo' => $feed(),
            'GET /{subdomain}/calendar-review' => $at(['gives' => 'dentist-of-']),
            'POST /{subdomain}/calendar-review' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub()], 'with' => ['publish_one' => $its->hash('arrival')], 'ignores' => true],
            'POST /{subdomain}/calendar-review/publish-all' => $at(),
            'POST /{subdomain}/calendar-review/keep-publishing/{provider}' => fn (World $at) => ['to' => ['subdomain' => $at->sub(), 'provider' => 'google'], 'first' => fn () => DB::table('roles')->where('id', $at->role->id)->update(['sync_direction' => 'from', 'google_calendar_id' => 'primary'])],

            // The picture of what is on, and what the AI writes for it.
            'GET /{subdomain}/events-graphic' => $at(['gives' => 'graphic']),
            'GET /{subdomain}/events-graphic/data' => $at(['with' => ['type' => 'text', 'text_show_all' => 1], 'gives' => 'download_url']),
            'POST /{subdomain}/events-graphic/data' => $at(['with' => ['type' => 'text', 'text_show_all' => 1], 'gives' => 'download_url']),
            'POST /{subdomain}/events-graphic/header/draw' => $at(['with' => ['header_design' => ['color' => '#112233', 'items' => [['kind' => 'text', 'text' => 'Tonight']]]], 'gives' => 'boxes']),
            'GET /{subdomain}/events-graphic/header/logos' => $at(['gives' => '"logos"']),
            'POST /{subdomain}/events-graphic/header/pictures' => $at(['files' => ['picture' => UploadedFile::fake()->image('logo.png', 40, 40)], 'gives' => 'graphic_header_']),
            'GET /{subdomain}/events-graphic/events' => $at(['gives' => '"events"']),
            'GET /{subdomain}/events-graphic/list-preview' => $at(['with' => ['mode' => 'caption'], 'gives' => 'cards']),
            'GET /{subdomain}/events-graphic/download' => fn (World $at) => ['to' => ['subdomain' => $at->sub()], 'gives' => 'PNG', 'first' => fn () => self::flyer($at)],
            'GET /{subdomain}/events-graphic/settings' => $at(['gives' => 'is_enterprise']),
            'POST /{subdomain}/events-graphic/settings' => $at(['with' => ['layout' => 'list']]),
            'POST /{subdomain}/events-graphic/ai-text' => $at(['with' => ['text' => 'Tonight', 'ai_prompt' => 'Short'], 'ai' => ['Tonight!'], 'gives' => 'request_id']),
            'GET /{subdomain}/events-graphic/ai-text/{requestId}' => fn (World $at) => ['to' => ['subdomain' => $at->sub(), 'requestId' => 'one'], 'first' => fn () => Cache::put('ai_text_one', ['status' => 'processing']), 'gives' => 'processing'],
            'POST /{subdomain}/events-graphic/test-email' => fn (World $at) => ['to' => ['subdomain' => $at->sub()], 'first' => function () use ($at): void {
                self::flyer($at);
                DB::table('roles')->where('id', $at->role->id)->update(['graphic_settings' => json_encode(['recipient_emails' => 'me@people.dev'])]);
            }],
            'POST /{subdomain}/events-graphic/header-image' => $at(['files' => ['header_image' => UploadedFile::fake()->image('top.png', 40, 40)]]),
            'DELETE /{subdomain}/events-graphic/header-image' => fn (World $at) => ['to' => ['subdomain' => $at->sub()], 'first' => fn () => DB::table('roles')->where('id', $at->role->id)->update(['graphic_settings' => json_encode(['header_image_url' => 'top.png'])])],
            'POST /{subdomain}/generate-style' => $at(['with' => $look, 'ai' => ['accent_color' => '#112233'], 'gives' => '#112233']),
            'POST /{subdomain}/get-style-prompt' => $at(['with' => $look, 'gives' => 'prompt']),
            'POST /{subdomain}/generate-style-image' => $at(['with' => ['image_type' => 'profile_image', 'accent_color' => '#112233'], 'gives' => 'request_id']),
            'GET /{subdomain}/generate-style-image/{requestId}' => fn (World $at) => ['to' => ['subdomain' => $at->sub(), 'requestId' => 'one'], 'first' => fn () => Cache::put('ai_style_image_one', ['status' => 'processing']), 'gives' => 'processing'],
            'POST /{subdomain}/generate-schedule-details' => $at(['with' => $say, 'ai' => ['short_description' => 'Loud'], 'gives' => 'Loud']),
            'POST /{subdomain}/get-schedule-details-prompt' => $at(['with' => $say, 'gives' => 'prompt']),
        ];
    }

    private static function flyer(World $at): void
    {
        Storage::put("public/flyer-{$at->name}.png", UploadedFile::fake()->image('f.png', 60, 80)->getContent());
        DB::table('events')->where('id', $at->event->id)->update(['flyer_image_url' => "flyer-{$at->name}.png"]);
    }
}
