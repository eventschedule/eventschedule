<?php

namespace Tests\Feature\Setups;

use App\Jobs\BuildSetup;
use App\Models\SetupRequest;
use App\Services\Setups\SetupChange;
use App\Services\Setups\SetupFile;
use App\Services\Setups\SetupGround;
use App\Services\Setups\SetupModel;
use App\Services\Setups\SetupPictures;
use App\Services\Setups\SetupWhen;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * How the model is asked to read a request and a change of one, and what code makes of an answer that
 * left something out. What it really answers is app:try-setup's to show.
 */
class ReadSetupTest extends SetupTestCase
{
    public function test_every_field_has_to_be_answered_the_words_taken_apart_first(): void
    {
        $this->build($this->request());
        $schema = $this->askedFor('setup.read')[0]['options']['generation_config']['response_schema'];

        $this->assertSame(array_keys($schema['properties']), $schema['required']);
        $this->assertSame($schema['required'], $schema['propertyOrdering']);
        $this->assertSame(['language', 'phrases'], array_slice($schema['required'], 0, 2));
        $event = $schema['properties']['events']['items'];
        $this->assertSame(array_values(array_diff(array_keys(SetupFile::SHAPE['events'][0]), ['n'])), $event['required']);
        $this->assertTrue($event['properties']['time']['nullable']);
    }

    public function test_what_we_took_from_the_browser_is_not_told_as_if_they_had_said_it(): void
    {
        $this->says['setup.read'] = $this->yoga(['language' => null, 'timezone' => null]);
        $request = $this->build($this->request(with: ['timezone' => 'Europe/Tallinn', 'language_code' => 'et']));

        $this->assertStringNotContainsString('Tallinn', $this->askedFor('setup.read')[0]['prompt']);
        $this->assertSame(['et', 'Europe/Tallinn'], [$request->setup['language'], $request->setup['timezone']]);
        $this->assertContains(['key' => 'timezone', 'ref' => 'times', 'value' => 'Europe/Tallinn'], $request->result['check']);
    }

    public function test_it_asks_once_more_when_no_event_was_read_and_the_words_say_when(): void
    {
        $answers = [$this->yoga(['events' => []]), $this->yoga()];
        $this->says['setup.read'] = function () use (&$answers) {
            return array_shift($answers);
        };
        $request = $this->build($this->request());

        $this->assertSame([SetupRequest::READY, 1, 4], [$request->status, count($request->setup['events']), $request->model_use['calls']]);
        [$first, $second] = $this->askedFor('setup.read');
        $this->assertStringContainsString('no event was found', $second['prompt']);
        $this->assertStringNotContainsString('no event was found', $first['prompt']);
    }

    public function test_it_asks_twice_and_no_more_and_keeps_what_it_has(): void
    {
        $first = true;
        $this->says['setup.read'] = function () use (&$first) {
            [$is, $first] = [$first, false];

            return $is ? $this->yoga(['events' => []]) : null;
        };
        $request = $this->build($this->request());
        $this->assertSame([SetupRequest::READY, [], 2], [$request->status, $request->setup['events'], count($this->askedFor('setup.read'))]);

        // No answer at all is asked for once more too.
        $this->asked = [];
        $this->says['setup.read'] = null;
        $request = $this->build($this->request($this->person(['email' => 'second@example.com'])));
        $this->assertSame([SetupRequest::FAILED, 'no_answer', 2], [$request->status, $request->result['why'], count($this->askedFor('setup.read'))]);
    }

    public function test_it_does_not_ask_again_where_nothing_happens(): void
    {
        $this->says['setup.read'] = $this->yoga(['events' => [], 'logo' => 1, 'header' => 2]);
        $pictures = [$this->picture('a.png'), $this->picture('b.png')];
        $this->build($this->request(with: ['words' => 'A page for our choir. Dates to come.', 'pictures' => $pictures]));
        $this->assertCount(1, $this->askedFor('setup.read'));

        // A picture nobody made anything of may be the timetable.
        $this->says['setup.read'] = $this->yoga(['events' => [], 'logo' => 1]);
        $this->build($this->request($this->person(['email' => 'second@example.com']), ['words' => 'A page for our choir. Dates to come.', 'pictures' => $pictures]));
        $this->assertCount(3, $this->askedFor('setup.read'));
    }

    public function test_an_event_with_no_place_of_its_own_is_at_the_schedules(): void
    {
        $hall = ['name' => 'Mill Hall', 'address' => '12 Mill Road', 'city' => 'Saltmarsh'];
        $events = [
            ['name' => 'Flow', 'repeats' => 'weekly', 'days' => [2], 'time' => '07:00', 'place' => ['name' => null, 'address' => null, 'city' => null]],
            ['name' => 'Rest', 'repeats' => 'weekly', 'days' => [3], 'time' => '07:00', 'place' => ['name' => 'Mill Hall']],
            ['name' => 'Away', 'repeats' => 'weekly', 'days' => [4], 'time' => '07:00', 'place' => ['name' => 'The Pier', 'city' => 'Saltmarsh']],
        ];
        $this->says['setup.read'] = $this->yoga(['place' => $hall, 'events' => $events]);
        $request = $this->build($this->request());

        $pier = ['name' => 'The Pier', 'address' => null, 'city' => 'Saltmarsh'];
        $this->assertEquals([$hall, $hall, $pier], array_column($request->setup['events'], 'place'));
        $this->assertEqualsCanonicalizing(['Mill Hall', 'Mill Hall', 'The Pier'], $this->eventsOf($request->role)->map(fn ($event) => $event->venue->name)->all());
        $again = SetupFile::from($request->setup, SetupGround::of($request, SetupPictures::fromBytes([])));
        $this->assertSame($request->setup_hash, $again->hash(), 'the stored setup is itself when it is read again');

        // Whoever lists other people's events has not said where those are.
        $this->says['setup.read'] = $this->yoga(['type' => 'curator', 'place' => $hall, 'events' => $events]);
        $request = $this->build($this->request($this->person(['email' => 'second@example.com'])));
        $this->assertNull($request->setup['events'][0]['place']);
    }

    public function test_a_change_answered_in_every_field_empties_nothing_it_does_not_speak_of(): void
    {
        $nothing = ['name' => null, 'address' => null, 'city' => null];
        $setup = ['type' => 'talent', 'name' => 'A', 'requests' => true, 'place' => ['name' => 'Hall'], 'parts' => ['X'], 'events' => [['n' => 1, 'name' => 'One', 'days' => [0], 'signup' => true, 'place' => ['name' => 'Pier'], 'price' => 5]]];
        $answer = ['name' => null, 'requests' => false, 'place' => $nothing, 'parts' => [], 'remove' => [], 'clear' => [], 'events' => [['n' => 1, 'name' => null, 'days' => [], 'signup' => false, 'place' => $nothing, 'price' => 6]]];

        $laid = SetupChange::laidOver($setup, $answer + ['phrases' => [['quote' => '6 pounds', 'ref' => 'price', 'does' => 'changes']]]);
        $this->assertEquals([['price' => 6] + $setup['events'][0], true, 'Hall'], [$laid['events'][0], $laid['requests'], $laid['place']['name']]);

        $laid = SetupChange::laidOver($setup, $answer + ['phrases' => [['quote' => 'nobody needs to sign up', 'ref' => 'signup', 'does' => 'changes']]]);
        $this->assertSame([false, true], [$laid['events'][0]['signup'], $laid['requests']]);
    }

    public function test_a_schedule_that_moves_takes_the_events_that_were_at_its_place_along(): void
    {
        [$hall, $pier, $barn] = [['name' => 'Hall'], ['name' => 'Pier'], ['name' => 'Barn']];
        $setup = ['type' => 'talent', 'place' => $hall, 'parts' => [], 'events' => [['n' => 1, 'place' => $hall], ['n' => 2, 'place' => $pier], ['n' => 3, 'place' => $hall]]];
        $answer = ['place' => $barn, 'events' => [['n' => 3, 'place' => $pier], ['n' => null, 'name' => 'New']]];

        $this->assertSame([$barn, $pier, $pier, $barn], array_column(SetupChange::laidOver($setup, $answer)['events'], 'place'));
        $this->assertSame([$hall, $pier, $hall, $hall], array_column(SetupChange::laidOver($setup, ['events' => [['name' => 'New']]])['events'], 'place'));
        $listed = SetupChange::laidOver(['type' => 'curator'] + $setup, $answer)['events'];
        $this->assertSame([$hall, null], [$listed[0]['place'], $listed[3]['place'] ?? null]);
    }

    public static function leftOut(): array
    {
        $piece = fn (string $does, string $ref = 'events') => ['phrases' => [['quote' => 'x', 'ref' => $ref, 'does' => $does]]];

        return [
            'a new event without a row' => [$piece('adds') + ['events' => [['n' => 1, 'price' => 14]]], true],
            'a new event' => [$piece('adds') + ['events' => [['n' => null, 'name' => 'Saturday', 'repeats' => 'weekly', 'days' => [6], 'time' => '09:00']]], false],
            'an event to go that stayed' => [$piece('takes_away'), true],
            'an event to go' => [$piece('takes_away') + ['remove' => [1]], false],
            'a day taken off' => [$piece('takes_away', 'times') + ['events' => [['n' => 1, 'days' => [2]]]], false],
            'a picture added' => [$piece('adds', 'photo') + ['accent' => '#00aa00'], false],
        ];
    }

    #[DataProvider('leftOut')]
    public function test_a_change_that_names_what_it_did_not_do_is_asked_for_once_more(array $answer, bool $again): void
    {
        $request = $this->build($this->request());
        $this->says['setup.change'] = $answer;
        $request->forceFill(['words' => self::WORDS."\n\nChange it.", 'status' => SetupRequest::CONFIRMED, 'result' => ['changed' => null, 'change_from' => mb_strlen(self::WORDS)] + $request->result])->save();
        $this->build($request);

        $this->assertCount($again ? 2 : 1, $this->askedFor('setup.change'));
    }

    public function test_one_run_asks_for_no_longer_than_its_job_may_take(): void
    {
        $job = new BuildSetup(1);
        $this->assertSame(120, $job->timeout);
        $this->assertLessThan(config('queue.connections.database.retry_after'), $job->timeout);

        $ask = fn (SetupModel $model) => $model->ask('setup.screen', 'x', 'x', [], timeout: 500);
        $ask(new SetupModel);
        $this->assertLessThanOrEqual(100, end($this->asked)['options']['timeout']);

        $this->asked = [];
        $late = new SetupModel(seconds: 4);
        $this->assertSame([null, [], 0], [$ask($late), $this->asked, $late->used()['calls']]);
    }

    public static function whens(): array
    {
        return [
            ['yoga at 7.30', true], ['from 7 pm', true], ['ab 20 Uhr', true], ['à 21h', true], ["seven o'clock, or 8 o'clock", true], ['am 3.5. im Garten', true], ['on 12 June', true], ['el 5 de mayo', true],
            ['every Wednesday', true], ['freitags', true], ['каждую среду', true], ['בימי רביעי', true], ['كل يوم سبت', true], ['Her salı akşam', true], ['teisipäeviti', true], ['às quartas', true], ['ogni giovedì', true], ['în fiecare joi', true],
            ['A page for our choir, 30 people, since 2019', false], ['I list events in our town: concerts, fairs, talks', false], ['Karaoke', false], ['The Saltmarsh Singers. Dates to come.', false],
        ];
    }

    #[DataProvider('whens')]
    public function test_words_that_say_when_something_is(string $words, bool $said): void
    {
        $this->assertSame($said, SetupWhen::isSaid($words));
    }

    /** @return list<array{stage: string, prompt: string, options: array<string, mixed>}> */
    private function askedFor(string $stage): array
    {
        return array_values(array_filter($this->asked, fn (array $asked) => $asked['stage'] === $stage));
    }
}
