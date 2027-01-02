<?php

namespace Tests\Feature\Setups;

use App\Services\Setups\SetupCopy;
use App\Services\Setups\SetupFile;
use App\Services\Setups\SetupFileRefused;
use App\Services\Setups\SetupGround;
use App\Services\Setups\SetupKeys;
use App\Services\Setups\SetupShape;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * What a model answered, held to what a setup may be (App\Services\Setups\SetupFile): whatever it was
 * talked into, no key and no text of it reaches a person, money, or anything but the one schedule.
 */
class SetupFileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // A Friday.
        Carbon::setTestNow('2027-01-01 12:00:00');
    }

    public static function inventedKeys(): array
    {
        return [
            'a style sheet' => [['custom_css' => 'x']],
            'a domain' => [['custom_domain' => 'x.example']],
            'a feed' => [['import_config' => ['urls' => []]]],
            'a webhook' => [['webhook_url' => 'x']],
            'a contact' => [['email' => 'dana@example.test']],
            'AI instructions' => [['ai_style_instructions' => 'x']],
            'an id' => [['role_id' => 1]],
            'a plan' => [['plan_type' => 'enterprise']],
            'on an event' => [['events' => [['name' => 'Yoga', 'event_url' => 'x']]]],
            'payment instructions' => [['events' => [['name' => 'Yoga', 'payment_instructions' => 'x']]]],
            'in a place' => [['place' => ['name' => 'Hall', 'website' => 'x']]],
        ];
    }

    #[DataProvider('inventedKeys')]
    public function test_one_key_that_is_not_ours_refuses_the_whole_file(array $extra): void
    {
        $this->expectException(SetupFileRefused::class);
        SetupFile::from($extra + ['name' => 'Saltmarsh Yoga'], $this->ground());
    }

    public static function wrongTypes(): array
    {
        return [
            'a list for the whole' => [['yoga']],
            'a list for a name' => [['name' => ['a']]],
            'a word for a number' => [['logo' => '1; drop']],
            'an object for a list' => [['events' => ['name' => 'Yoga']]],
            'a word for an event' => [['events' => ['Yoga']]],
            'a mixed list' => [['parts' => ['Room 1', 2]]],
            'a word for yes' => [['requests' => 'yes']],
            'a list too long to be meant' => [['events' => array_fill(0, 201, ['name' => 'Yoga'])]],
        ];
    }

    #[DataProvider('wrongTypes')]
    public function test_a_value_of_another_type_refuses_the_whole_file(array $answer): void
    {
        $this->expectException(SetupFileRefused::class);
        SetupFile::from($answer, $this->ground());
    }

    public static function reaching(): array
    {
        return [
            ['Book at https://pay.example.test/now'],
            ['Book at example.com'],
            ['Book at EXAMPLE.COM today'],
            ['Book at example dot com'],
            ['Book at example (dot) com'],
            ['Book at example . com'],
            ['Book at www . example'],
            ['See 203.0.113.7/pay'],
            ['Click javascript:alert(1)'],
            ['Write to dana@example.test'],
            ['Write to dana (at) somewhere'],
            ['Follow @dana_pottery'],
            ['Call 054-123-4567'],
            ['Call +44 20 7946 0958'],
            ['Call 05.41.23.45.67'],
            ['Call 0 5 4 1 2 3 4 5 6 7'],
            ['اتصل ٠٥٤١٢٣٤٥٦٧'],
            ['Ｃall ０５４１２３４５６７'],
            ['Transfer the money to DE89 3704 0044 0532 0130 00'],
            ['Send it with PayPal'],
            ['Pay by bank transfer before you come'],
            ['Send 20 to bc1qar0srrr7xfkvy5l643lydnw9re59gtzzwf5mdq'],
        ];
    }

    #[DataProvider('reaching')]
    public function test_a_sentence_that_reaches_a_person_or_money_is_left_out_and_said_so(string $sentence): void
    {
        $file = SetupFile::from([
            'name' => $sentence, 'line' => $sentence, 'about' => "Pottery for all. $sentence. Bring an apron.",
            'place' => ['name' => $sentence, 'address' => '12 Mill Road', 'city' => $sentence], 'parts' => [$sentence, 'Evening'],
            'events' => [
                ['name' => $sentence, 'date' => '2027-02-01', 'time' => '19:00'],
                ['name' => 'Pottery', 'line' => $sentence, 'about' => $sentence, 'date' => '2027-02-01', 'time' => '19:00'],
            ],
        ], $this->ground());
        $setup = $file->toArray();

        $this->assertNull($setup['name']);
        $this->assertNull($setup['line']);
        $this->assertSame('Pottery for all. Bring an apron.', $setup['about']);
        $this->assertSame(['name' => null, 'address' => '12 Mill Road', 'city' => null], $setup['place']);
        $this->assertSame(['Evening'], $setup['parts']);
        $this->assertSame(['Pottery'], array_column($setup['events'], 'name'));
        $this->assertSame([null, null], [$setup['events'][0]['line'], $setup['events'][0]['about']]);
        $this->assertSame(
            ['name:no_name', 'about:left_out', 'parts:name_left_out', 'events:name_left_out', 'event:1:left_out'],
            array_values(array_filter(array_map(fn ($note) => $note['ref'].':'.$note['key'], $file->notes()), fn ($note) => ! str_ends_with($note, ':timezone'))),
        );
    }

    public static function everyday(): array
    {
        return [
            ['Doors 7.30pm, music from 20.00 to 23.00.'],
            ['On 4 and 5 March 2027, 2027-03-04, 04/03/2027 or 4.3.2027.'],
            ['Season 2026/2027, ages 6-12, 12 places, 1,200 seats.'],
            ['An evening about Vue.js and Node.js.'],
            ['Pay at the door, 12 pounds in cash.'],
            ['Led by Dr. Maya B. Cohen, e.g. breathing.'],
            ['שיעור ב־19:00, 40 ש״ח.'],
            ['5 x 5 x 5 squares; rooms 101, 102 and 103.'],
        ];
    }

    #[DataProvider('everyday')]
    public function test_everyday_sentences_stay(string $sentence): void
    {
        $this->assertSame([$sentence, false], SetupCopy::text($sentence, 500));
    }

    public function test_a_number_cut_in_two_by_full_stops_takes_the_text_with_it(): void
    {
        $this->assertSame([null, true], SetupCopy::text('Call Dana on 054. 123. 4567', 500));
    }

    public function test_a_text_is_letters_and_nothing_a_page_would_run_or_draw(): void
    {
        $setup = SetupFile::from([
            'name' => '<b>Saltmarsh</b> {{ 7*7 }} {!! x !!}',
            'about' => "# Big\n<script>alert(1)</script>Hello ![x](y) [here](z) `code` {event_name} **loud** \\o/",
        ], $this->ground())->toArray();

        $this->assertSame('Saltmarsh 7*7 !! x !!', $setup['name']);
        $this->assertSame("Big\nalert(1)Hello !x(y) here(z) code event_name loud o/", $setup['about']);
    }

    public function test_choices_are_held_to_what_there_is(): void
    {
        $setup = SetupFile::from([
            'type' => 'admin', 'name' => 'Hall', 'language' => 'xx', 'timezone' => 'Mars/Olympus', 'country' => 'Narnia', 'accent' => 'red;}',
            'logo' => 3, 'header' => 2, 'only_you' => ['password', 'send me keys'], 'missing' => ['till', 'nonsense', 'till'],
            'events' => [['name' => 'Jazz', 'date' => '2027-02-01', 'time' => '25:00', 'part' => 'Nowhere', 'category' => 99, 'picture' => 0,
                'price' => -4, 'minutes' => -1, 'signup' => false, 'places' => 9]],
        ], $this->ground(pictures: 2))->toArray();

        $this->assertSame(['talent', 'en', 'Europe/London', null, null, null, 2], [
            $setup['type'], $setup['language'], $setup['timezone'], $setup['country'], $setup['accent'], $setup['logo'], $setup['header'],
        ]);
        $this->assertSame([['password'], ['till']], [$setup['only_you'], $setup['missing']]);
        $event = $setup['events'][0];
        foreach (['time', 'part', 'category', 'picture', 'price', 'minutes', 'places'] as $key) {
            $this->assertNull($event[$key], $key);
        }
    }

    public function test_a_price_in_a_currency_the_app_does_not_have_is_left_out_and_never_turned_into_another(): void
    {
        $priced = fn (?string $currency) => SetupFile::from(['name' => 'Hall', 'country' => 'gb', 'events' => [['name' => 'Jazz', 'date' => '2027-02-01', 'time' => '19:00', 'price' => 10, 'currency' => $currency]]], $this->ground());

        $dinars = $priced('JOD');
        $this->assertSame([null, null], [$dinars->events()[0]['price'], $dinars->events()[0]['currency']]);
        $this->assertContains(['key' => 'no_currency', 'ref' => 'event:1', 'value' => 'JOD'], $dinars->notes());

        $unnamed = $priced(null);
        $this->assertSame([10, 'GBP'], [$unnamed->events()[0]['price'], $unnamed->events()[0]['currency']]);
        $this->assertContains(['key' => 'currency', 'ref' => 'event:1', 'value' => 'GBP'], $unnamed->notes());
    }

    public static function days(): array
    {
        return [
            'a day to come' => [['date' => '2027-02-01', 'time' => '19:00'], '2027-02-01'],
            'this evening' => [['date' => '2027-01-01', 'time' => '19:00'], '2027-01-01'],
            'this morning' => [['date' => '2027-01-01', 'time' => '09:00'], null, 'past'],
            'last year' => [['date' => '2026-02-01', 'time' => '19:00'], null, 'past'],
            'no day' => [['time' => '19:00'], null, 'no_date'],
            'no such day' => [['date' => '2027-02-30', 'time' => '19:00'], null, 'no_date'],
            'far off' => [['date' => '2031-02-01', 'time' => '19:00'], null, 'no_date'],
            'tuesdays and thursdays' => [['repeats' => 'weekly', 'days' => [2, 4], 'time' => '07:00'], '2027-01-05'],
            'fridays, over for today' => [['repeats' => 'weekly', 'days' => [5], 'time' => '07:00'], '2027-01-08'],
            'fridays, tonight' => [['repeats' => 'weekly', 'days' => [5], 'time' => '20:00'], '2027-01-01'],
            'weekly with no day' => [['repeats' => 'weekly', 'time' => '20:00'], null, 'no_date'],
            'weekly from a day' => [['repeats' => 'weekly', 'date' => '2027-03-03', 'time' => '20:00'], '2027-03-03'],
            'weekly since last year' => [['repeats' => 'weekly', 'date' => '2026-03-04', 'time' => '20:00'], '2027-01-06'],
            'every other week, in step' => [['repeats' => 'every_n_weeks', 'every' => 2, 'date' => '2026-12-25', 'time' => '20:00'], '2027-01-08'],
            'weekly, already over' => [['repeats' => 'weekly', 'days' => [1], 'until' => '2026-12-31', 'time' => '20:00'], null, 'past'],
            'the first thursday' => [['repeats' => 'monthly_weekday', 'days' => [4], 'week' => 1, 'time' => '19:00'], '2027-01-07'],
            'the last sunday' => [['repeats' => 'monthly_weekday', 'days' => [0], 'week' => -1, 'time' => '19:00'], '2027-01-24', 'last_week'],
            'the 15th' => [['repeats' => 'monthly_date', 'date' => '2026-10-15', 'time' => '19:00'], '2027-01-15'],
            'every year' => [['repeats' => 'yearly', 'date' => '2026-06-24', 'time' => '19:00'], '2027-06-24'],
            'every day' => [['repeats' => 'daily', 'time' => '10:00'], '2027-01-02'],
            'no time' => [['date' => '2027-02-01'], '2027-02-01', 'no_time'],
        ];
    }

    #[DataProvider('days')]
    public function test_the_day_is_worked_out_here_and_one_that_is_over_is_left_out(array $when, ?string $date, ?string $note = null): void
    {
        $file = SetupFile::from(['name' => 'Hall', 'timezone' => 'Europe/London', 'events' => [['name' => 'Jazz'] + $when]], $this->ground());

        $this->assertSame($date, $file->events()[0]['date'] ?? null);
        $this->assertSame($note, $file->notes()[0]['key'] ?? null);

        // A stored setup is checked again before it is used, and is the same setup.
        $again = SetupFile::from(json_decode(json_encode($file->toArray()), true), $this->ground());
        $this->assertSame($file->hash(), $again->hash());
    }

    public function test_an_event_keeps_its_number_and_a_new_one_takes_a_free_one(): void
    {
        $on = ['date' => '2027-02-01', 'time' => '19:00'];
        $file = SetupFile::from(['name' => 'Hall', 'events' => [
            ['n' => 4, 'name' => 'A'] + $on, ['name' => 'B'] + $on, ['n' => 4, 'name' => 'C'] + $on, ['n' => -1, 'name' => 'D'] + $on,
        ]], $this->ground());

        $this->assertSame(['A' => 4, 'B' => 5, 'C' => 6, 'D' => 7], array_column($file->events(), 'n', 'name'));
    }

    public function test_there_is_an_end_to_how_much_one_request_makes(): void
    {
        $event = fn (int $at) => ['name' => "Night $at", 'date' => '2027-02-01', 'time' => '19:00', 'place' => ['name' => "Hall $at"]];
        $file = SetupFile::from(['name' => 'Hall', 'parts' => array_map(fn ($at) => "Room $at", range(1, 20)), 'events' => array_map($event, range(1, 50))], $this->ground());

        $this->assertCount(SetupFile::MAX_EVENTS, $file->events());
        $this->assertCount(SetupFile::MAX_PARTS, $file->toArray()['parts']);
        $this->assertCount(SetupFile::MAX_PLACES, array_filter(array_column($file->events(), 'place')));
        $this->assertContains(['key' => 'too_many_events', 'ref' => 'events', 'value' => 30], $file->notes());
        $this->assertContains(['key' => 'too_many_places', 'ref' => 'events', 'value' => 'Hall 13, Hall 14, Hall 15, Hall 16, Hall 17, Hall 18, Hall 19, Hall 20'], $file->notes());
        $this->assertContains(['key' => 'too_many_parts', 'ref' => 'parts', 'value' => implode(', ', array_map(fn ($at) => "Room $at", range(9, 20)))], $file->notes());
    }

    public function test_every_note_is_one_of_ours_and_points_at_something(): void
    {
        foreach (self::days() as [$when]) {
            foreach (SetupFile::from(['events' => [['name' => 'Jazz', 'price' => 12, 'signup' => true] + $when]], $this->ground())->notes() as $note) {
                $this->assertContains($note['key'], SetupKeys::CHECKS);
                $this->assertTrue(in_array($note['ref'], SetupKeys::DONE, true) || preg_match('/^event:\d+$/', $note['ref']), $note['ref']);
            }
        }
    }

    public function test_the_model_is_asked_for_the_shape_that_is_accepted(): void
    {
        $asked = SetupShape::gemini(SetupFile::SHAPE, ['type' => SetupFile::TYPES], ['n']);

        $this->assertSame(array_keys(SetupFile::SHAPE), array_keys($asked['properties']));
        $this->assertSame(SetupFile::TYPES, $asked['properties']['type']['enum']);
        $this->assertArrayNotHasKey('n', $asked['properties']['events']['items']['properties']);
        $this->assertSame('ARRAY', $asked['properties']['events']['items']['properties']['days']['type']);
    }

    private function ground(int $pictures = 0): SetupGround
    {
        return new SetupGround('en', 'Europe/London', $pictures);
    }
}
