<?php

namespace Tests\Feature\RouteAccess;

use App\Models\CarpoolOffer;
use App\Models\CarpoolReport;
use App\Models\EventComment;
use App\Models\EventFaq;
use App\Models\EventPhoto;
use App\Models\EventVideo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\RouteAccess\World;

/** Who may write an event, put pictures on it, let through what fans sent, import, and ask the AI about it. */
class EventContentRoutesTest extends RouteAccessTestCase
{
    protected function furnish(World $world): void
    {
        $fan = ['event_id' => $world->event->id, 'user_id' => $world->follower->id, 'is_approved' => false];
        $world->video = EventVideo::create($fan + ['youtube_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ']);
        $world->comment = EventComment::create($fan + ['comment' => 'Lovely']);
        $world->photo = EventPhoto::create($fan + ['photo_url' => "waiting-{$world->name}.png"]);
        $world->shown = EventPhoto::create(['is_approved' => true, 'photo_url' => "shown-{$world->name}.png"] + $fan);
        $world->offer = CarpoolOffer::create(['event_id' => $world->event->id, 'user_id' => $world->follower->id, 'role_id' => $world->role->id, 'direction' => 'to_event', 'city' => 'Haifa', 'total_spots' => 3, 'status' => 'active']);
        $world->report = CarpoolReport::create(['reporter_user_id' => $world->viewer->id, 'reported_user_id' => $world->follower->id, 'carpool_offer_id' => $world->offer->id, 'reason' => 'Rude']);
        EventFaq::forceCreate(['event_id' => $world->event->id, 'question' => 'Parking?', 'anchor' => 'parking', 'answer' => $world->secret('answer'), 'sort_order' => 0]);
        DB::table('events')->where('id', $world->event->id)->update(['flyer_image_url' => "flyer-{$world->name}.png"]);
        // An act whose page nobody runs yet, with a video somebody added for it.
        $world->act = $this->createRole($world->owner, 'talent', ['subdomain' => "act{$world->name}", 'name' => 'Act', 'email' => null, 'youtube_links' => '[{"url":"https://www.youtube.com/watch?v=dQw4w9WgXcQ"}]']);
        DB::table('role_user')->where('role_id', $world->act->id)->delete();
        DB::table('roles')->where('id', $world->act->id)->update(['user_id' => null, 'email' => null, 'email_verified_at' => null]);
        $world->event->roles()->attach($world->act->id, ['is_accepted' => true]);
    }

    public static function asks(): array
    {
        $picture = fn (): UploadedFile => UploadedFile::fake()->image('night.png', 40, 40);
        $at = fn (array $more = []) => fn (World $at) => ['to' => ['subdomain' => $at->sub()]] + $more;
        $row = fn (string $key, array $more = []) => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'hash' => $its->hash($key)]] + $more;
        $form = ['name' => 'Spring night', 'starts_at' => now()->addDays(9)->format('Y-m-d 20:00:00'), 'duration' => 2, 'schedule_type' => 'single'];

        return [
            'GET /{subdomain}/add-event' => $at(),
            'POST /{subdomain}/store-event' => $at(['with' => $form]),
            'GET /{subdomain}/edit-event/{hash}' => $row('event', ['gives' => 'edit-form', 'leads' => true]),
            'PUT /{subdomain}/update-event/{hash}' => $row('event', ['with' => $form]),
            'GET /admin-edit-event/{hash}' => fn (World $at, World $its) => ['to' => ['hash' => $its->hash('event')], 'gives' => 'edit-event', 'leads' => true],
            'GET /{subdomain}/clone-event/{hash}' => $row('event', ['gives' => 'add-event']),
            'POST /{subdomain}/first-event-tried' => fn (World $at) => [
                'to' => ['subdomain' => $at->sub()],
                'on' => 'hosted',
                'first' => fn () => DB::table('events')->whereIn('user_id', [$at->owner->id, $at->admin->id])->update(['user_id' => $at->follower->id]),
            ],
            'POST /{subdomain}/notify-preview/{hash}' => $row('event', ['with' => ['notify_message' => 'Later'], 'gives' => 'Later']),
            'DELETE /{subdomain}/delete-event-image' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub()], 'with' => ['hash' => $its->hash('event'), 'image_type' => 'flyer']],
            'POST /{subdomain}/upload-image' => $at(['files' => ['image' => $picture()], 'gives' => 'filename']),

            'GET /{subdomain}/add-event/faq-sources' => $at(['gives' => 'night']),
            'GET /{subdomain}/edit-event/{hash}/faqs' => $row('event', ['gives' => 'answer-of-']),
            'POST /{subdomain}/edit-event/faq-suggestions' => $at(['with' => ['name' => 'Night'], 'ai' => [['question' => 'When?', 'answer' => 'Late']], 'gives' => 'Late']),

            'POST /{subdomain}/gallery/upload' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub()], 'with' => ['draft_token' => str_repeat('a', 32), 'target' => 'event', 'event' => $its->hash('event')], 'files' => ['photo' => $picture()]],
            'POST /{subdomain}/gallery/from-fan-photos' => fn (World $at, World $its) => [
                'to' => ['subdomain' => $at->sub()],
                'with' => ['draft_token' => str_repeat('a', 32), 'target' => 'event', 'event' => $its->hash('event'), 'photo_ids' => [$its->hash('shown')]],
                'first' => fn () => Storage::put('public/shown-'.$its->name.'.png', $picture()->getContent()),
            ],
            'POST /{subdomain}/clear-videos/{event_hash}/{role_hash}' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'event_hash' => $its->hash('event'), 'role_hash' => $its->hash('act')]],
            'POST /{subdomain}/approve-video/{hash}' => $row('video'),
            'DELETE /{subdomain}/reject-video/{hash}' => $row('video'),
            'POST /{subdomain}/approve-comment/{hash}' => $row('comment'),
            'DELETE /{subdomain}/reject-comment/{hash}' => $row('comment'),
            'POST /{subdomain}/approve-photo/{hash}' => $row('photo'),
            'DELETE /{subdomain}/reject-photo/{hash}' => $row('photo'),
            'GET /{subdomain}/download-photos/{event_hash}' => fn (World $at, World $its) => [
                'to' => ['subdomain' => $at->sub(), 'event_hash' => $its->hash('event')],
                'first' => fn () => Storage::put('public/shown-'.$its->name.'.png', $picture()->getContent()),
                'gives' => 'PK',
            ],
            'DELETE /{subdomain}/carpool/remove-offer/{offer_hash}' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'offer_hash' => $its->hash('offer')]],
            'DELETE /{subdomain}/carpool/dismiss-report/{report_hash}' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'report_hash' => $its->hash('report')]],

            'GET /{subdomain}/import' => $at(['gives' => 'import/ai']),
            'GET /{subdomain}/import/ai' => $at(['gives' => 'import']),
            'GET /{subdomain}/import/done' => $at(['gives' => '/schedule']),
            'POST /{subdomain}/import/ai' => $at(['with' => $form]),
            'GET /{subdomain}/import/eventbrite' => $at(['gives' => 'ventbrite']),
            'POST /{subdomain}/import/eventbrite/connect' => $at(['with' => ['token' => 'secret'], 'http' => ['www.eventbriteapi.com/*' => Http::response(['name' => 'Dana', 'organization_id' => '7', 'events' => [['id' => '9', 'name' => ['text' => 'Fair'], 'start' => ['local' => '2027-01-02T20:00:00', 'utc' => '2027-01-02T20:00:00Z', 'timezone' => 'UTC'], 'end' => ['local' => '2027-01-02T22:00:00', 'utc' => '2027-01-02T22:00:00Z', 'timezone' => 'UTC']]], 'pagination' => ['has_more_items' => false]])]]),
            'POST /{subdomain}/import/eventbrite/import' => $at(['with' => ['token' => 'secret', 'eventbrite_id' => '9', 'name' => 'Fair', 'start_local' => now()->addDays(9)->format('Y-m-d 20:00:00'), 'duration' => 2]]),
            'POST /{subdomain}/parse' => $at(['with' => ['event_details' => 'Jazz tomorrow at 8'], 'ai' => [['event_name' => 'Jazz']], 'gives' => 'Jazz']),
            'POST /{subdomain}/parse-event-parts' => fn (World $at, World $its) => [
                'to' => ['subdomain' => $at->sub()],
                'with' => ['parts_text' => '8pm opening', 'ai_prompt' => 'Short', 'event_id' => $its->hash('event')],
                'ai' => [['name' => 'Opening', 'start_time' => '20:00']],
            ],
            'GET /{subdomain}/scan-agenda' => $at(['gives' => 'night']),
            'POST /{subdomain}/save-event-parts' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub()], 'with' => ['event_id' => $its->hash('event'), 'parts' => [['name' => 'Opening']]]],

            'POST /{subdomain}/generate-flyer' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub()], 'with' => ['event_id' => $its->hash('event')], 'gives' => 'request_id'],
            'GET /{subdomain}/generate-flyer/{requestId}' => fn (World $at) => ['to' => ['subdomain' => $at->sub(), 'requestId' => 'one'], 'first' => fn () => Cache::put('ai_flyer_one', ['status' => 'processing']), 'gives' => 'processing'],
            'POST /{subdomain}/generate-event-details' => $at(['with' => ['elements' => ['short_description'], 'name' => 'Night'], 'ai' => ['short_description' => 'Loud'], 'gives' => 'Loud']),
            'POST /{subdomain}/get-event-details-prompt' => $at(['with' => ['elements' => ['short_description'], 'name' => 'Night'], 'gives' => 'prompt']),
        ];
    }
}
