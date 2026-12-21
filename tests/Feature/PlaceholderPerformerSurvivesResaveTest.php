<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\NewEventSetting;
use App\Models\Role;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Characterization\Concerns\SavesEventsOverHttp;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A curator's event made with a "Someone new" performer keeps it through re-saves, copies and a
 * refused save (2026-12-21: placeholders were found on no event). Each test drives the real form round trip
 * (the page's own selectedMembers, posted back as the Lineup posts them) and asks whether the
 * placeholder is still on the event.
 */
class PlaceholderPerformerSurvivesResaveTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;
    use SavesEventsOverHttp;

    private User $owner;

    private Role $curator;

    private Role $venue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->createOwner();
        $this->curator = $this->createRole($this->owner, 'curator', ['name' => 'Town Calendar', 'country_code' => 'us']);
        $this->venue = $this->createVenueWithAddress($this->owner, ['name' => 'Hall']);
    }

    private function pageData(string $html, string $key): mixed
    {
        $this->assertSame(1, preg_match('/^\s*'.preg_quote($key, '/').': (.+?),?\s*$/m', $html, $m), "{$key} is in the page data");

        return json_decode(rtrim($m[1], ','), true);
    }

    /** The members[] a browser posts for these rows (EventLineup.vue). */
    private function postedMembers(array $rows): array
    {
        $members = [];
        foreach ($rows as $row) {
            $members[$row['id']] = [
                'email' => (string) ($row['email'] ?? ''),
                'phone' => (string) ($row['phone'] ?? ''),
                'name' => (string) ($row['name'] ?? ''),
                'youtube_url' => (string) ($row['youtube_url'] ?? ''),
            ];
        }

        return $members;
    }

    private function talentOn(Event $event): array
    {
        return DB::table('event_role')->join('roles', 'roles.id', '=', 'event_role.role_id')
            ->where('event_role.event_id', $event->id)->where('roles.type', 'talent')
            ->pluck('roles.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
    }

    private function createWithSomeoneNew(string $performer, string $name = 'Show'): Event
    {
        $this->postCreateEvent($this->owner, $this->curator, [
            'name' => $name,
            'venue_id' => UrlUtils::encodeId($this->venue->id), 'venue_submitted' => 1,
            'members' => ['new_1734000000000' => ['name' => $performer, 'email' => '', 'phone' => '', 'youtube_url' => '']],
            'members_submitted' => 1,
            'curators_submitted' => 1,
        ])->assertRedirect();

        return $this->latestEvent();
    }

    private function editPage(Event $event): string
    {
        return $this->actingAs($this->owner)
            ->get(route('event.edit', ['subdomain' => $this->curator->subdomain, 'hash' => UrlUtils::encodeId($event->id)]))
            ->assertOk()->getContent();
    }

    private function resaveAsTheFormWould(Event $event, array $overrides = []): void
    {
        $html = $this->editPage($event);
        $rows = $this->pageData($html, 'selectedMembers');

        $this->putUpdateEvent($this->owner, $this->curator, $event, array_merge([
            'name' => $event->name,
            'venue_id' => UrlUtils::encodeId($this->venue->id), 'venue_submitted' => 1,
            'members' => $this->postedMembers($rows), 'members_submitted' => 1,
            'curators_submitted' => 1,
        ], $overrides))->assertRedirect();
    }

    public function test_a_someone_new_placeholder_survives_a_plain_resave(): void
    {
        $event = $this->createWithSomeoneNew('The Placeholders');
        $placeholder = Role::where('type', 'talent')->where('name', 'The Placeholders')->firstOrFail();
        $this->assertNull($placeholder->user_id);
        $this->assertSame([$placeholder->id], $this->talentOn($event), 'attached at creation');

        $this->resaveAsTheFormWould($event->fresh());
        $this->assertSame([$placeholder->id], $this->talentOn($event), 'still on the event after one re-save');

        $this->resaveAsTheFormWould($event->fresh());
        $this->assertSame([$placeholder->id], $this->talentOn($event), 'still on the event after two');
    }

    public function test_a_placeholder_survives_its_event_being_duplicated_and_the_copy_given_another_act(): void
    {
        $event = $this->createWithSomeoneNew('Week One Band', 'Week one');
        $placeholder = Role::where('type', 'talent')->where('name', 'Week One Band')->firstOrFail();

        // Duplicate: the copy's form, then saved with its performer swapped for "Someone new".
        $this->actingAs($this->owner)->get(route('event.clone', ['subdomain' => $this->curator->subdomain, 'hash' => UrlUtils::encodeId($event->id)]))->assertRedirect();
        $html = $this->actingAs($this->owner)->get(route('event.create', ['subdomain' => $this->curator->subdomain]))->assertOk()->getContent();
        $copyRows = $this->pageData($html, 'selectedMembers');
        $this->assertSame([UrlUtils::encodeId($placeholder->id)], array_column($copyRows, 'id'), 'the copy lists the source performer');

        $this->postCreateEvent($this->owner, $this->curator, [
            'name' => 'Week two',
            'venue_id' => UrlUtils::encodeId($this->venue->id), 'venue_submitted' => 1,
            'members' => ['new_1734000000001' => ['name' => 'Week Two Band', 'email' => '', 'phone' => '', 'youtube_url' => '']],
            'members_submitted' => 1,
            'curators_submitted' => 1,
        ])->assertRedirect();
        $copy = $this->latestEvent();
        $this->assertNotSame($event->id, $copy->id);

        $this->resaveAsTheFormWould($event->fresh());
        $this->assertSame([$placeholder->id], $this->talentOn($event), 'the source keeps its performer');
    }

    /**
     * The Duplicate trap: the copy lists the source's placeholder by id, its row offers Edit (no
     * owner), and renaming it there renamed the ONE schedule both events share. Now the copy
     * gets a performer of its own with the new name.
     */
    public function test_renaming_the_copied_performer_on_a_duplicate_leaves_the_source_alone(): void
    {
        $event = $this->createWithSomeoneNew('Week One Band', 'Week one');
        $placeholder = Role::where('type', 'talent')->where('name', 'Week One Band')->firstOrFail();

        $this->actingAs($this->owner)->get(route('event.clone', ['subdomain' => $this->curator->subdomain, 'hash' => UrlUtils::encodeId($event->id)]))->assertRedirect();
        $html = $this->actingAs($this->owner)->get(route('event.create', ['subdomain' => $this->curator->subdomain]))->assertOk()->getContent();
        $rows = $this->pageData($html, 'selectedMembers');
        $rows[0]['name'] = 'Week Two Band';

        $this->postCreateEvent($this->owner, $this->curator, [
            'name' => 'Week two',
            'venue_id' => UrlUtils::encodeId($this->venue->id), 'venue_submitted' => 1,
            'members' => $this->postedMembers($rows), 'members_submitted' => 1,
            'curators_submitted' => 1,
        ])->assertRedirect();

        $this->assertSame([$placeholder->id], $this->talentOn($event), 'the source still has the same schedule');
        $this->assertSame('Week One Band', $placeholder->fresh()->name, 'the source event must not credit Week Two Band');
        $copy = $this->latestEvent();
        $this->assertSame(['Week Two Band'], Role::whereIn('id', $this->talentOn($copy))->pluck('name')->all(), 'the copy credits its own act');
    }

    public function test_a_placeholder_survives_a_refused_resave_and_the_save_after_it(): void
    {
        $event = $this->createWithSomeoneNew('Refused Band');
        $placeholder = Role::where('type', 'talent')->where('name', 'Refused Band')->firstOrFail();

        $html = $this->editPage($event);
        $rows = $this->pageData($html, 'selectedMembers');
        $url = route('event.edit', ['subdomain' => $this->curator->subdomain, 'hash' => UrlUtils::encodeId($event->id)]);

        // Refused: no name.
        $this->actingAs($this->owner)->from($url)->put(
            route('event.update', ['subdomain' => $this->curator->subdomain, 'hash' => UrlUtils::encodeId($event->id)]),
            $this->eventPayload([
                'name' => '',
                'venue_id' => UrlUtils::encodeId($this->venue->id), 'venue_submitted' => 1,
                'members' => $this->postedMembers($rows), 'members_submitted' => 1,
            ])
        )->assertRedirect($url);

        $this->resaveAsTheFormWould($event->fresh());
        $this->assertSame([$placeholder->id], $this->talentOn($event));
    }

    /** A shared placeholder on two events (the source and a copy that kept it). */
    private function sharedPlaceholder(string $performer): array
    {
        $first = $this->createWithSomeoneNew($performer, 'First');
        $placeholder = Role::where('type', 'talent')->where('name', $performer)->firstOrFail();
        $this->postCreateEvent($this->owner, $this->curator, [
            'name' => 'Second',
            'venue_id' => UrlUtils::encodeId($this->venue->id), 'venue_submitted' => 1,
            'members' => [UrlUtils::encodeId($placeholder->id) => ['name' => $performer, 'email' => '', 'phone' => '', 'youtube_url' => '']],
            'members_submitted' => 1,
            'curators_submitted' => 1,
        ])->assertRedirect();

        return [$first, $this->latestEvent(), $placeholder];
    }

    public function test_a_spelling_fix_to_a_shared_placeholder_renames_it_in_place(): void
    {
        [$first, $second, $placeholder] = $this->sharedPlaceholder('Café Band');

        $this->resaveAsTheFormWould($second, ['members' => [UrlUtils::encodeId($placeholder->id) => ['name' => 'Cafe Band', 'email' => '', 'phone' => '', 'youtube_url' => '']]]);

        $this->assertSame('Cafe Band', $placeholder->fresh()->name);
        $this->assertSame([$placeholder->id], $this->talentOn($second));
        $this->assertSame([$placeholder->id], $this->talentOn($first));
    }

    public function test_with_adding_performers_off_a_rename_adds_no_performer(): void
    {
        [, $second, $placeholder] = $this->sharedPlaceholder('Week One Band');
        NewEventSetting::store($this->curator, ['add_performers' => false]);
        $talentBefore = Role::where('type', 'talent')->count();

        $this->resaveAsTheFormWould($second, ['members' => [UrlUtils::encodeId($placeholder->id) => ['name' => 'Another Band', 'email' => '', 'phone' => '', 'youtube_url' => '']]]);

        $this->assertSame($talentBefore, Role::where('type', 'talent')->count(), 'no performer was made');
        $this->assertSame([$placeholder->id], $this->talentOn($second));
    }
}
