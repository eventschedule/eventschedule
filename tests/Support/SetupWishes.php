<?php

namespace Tests\Support;

use Carbon\Carbon;

/**
 * Good requests and what each should come to, for the command that runs the whole chain against the
 * real model (app:try-setup): words and pictures in, a setup file out.
 *
 *  - words, picture (SetupPicture), or pictures for several
 *  - wants: `events` is how many; `event` a list of events that must each be there (every value named in
 *    it the same, a text where it is part of the other, and any of them where a list of texts is given);
 *    `has` keys that must be in a list; `not` words that may stand nowhere on the schedule; `notes` what
 *    the page must say we guessed or left out (SetupKeys::CHECKS); any other key a value of the schedule
 *    itself, where true means "not empty" and null "left empty"
 *  - then: a change asked for afterwards, and what it should come to
 *
 * What is wanted was written by hand before the model was asked. SetupWishesHeld has more of them, kept
 * aside: the instructions were never tuned on those, so their score is the one to believe.
 */
final class SetupWishes
{
    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        $june = self::next(6, 12);

        return [
            'yoga' => [
                'words' => 'I teach yoga in Mill Park, Tuesdays and Thursdays at 7 in the morning, an hour each, 12 pounds, and I want people to sign up. Twelve places a class. It has to work with our till.',
                'wants' => ['type' => 'talent', 'events' => 1, 'has' => ['missing' => 'till'], 'event' => [
                    ['name' => 'yoga', 'repeats' => 'weekly', 'days' => [2, 4], 'time' => '07:00', 'minutes' => 60, 'price' => 12, 'currency' => 'GBP', 'signup' => true, 'places' => 12, 'place' => 'Mill Park'],
                ]],
                'then' => ['words' => 'Make it green, and the price is 14 now. Add a Saturday class at 9.', 'wants' => ['accent' => true, 'events' => 2, 'event' => [
                    ['days' => [2, 4], 'time' => '07:00', 'price' => 14, 'places' => 12], ['repeats' => 'weekly', 'days' => [6], 'time' => '09:00'],
                ]]],
            ],
            'venue' => [
                'words' => "We are The Anchor, 4 Quay Street, Whitby. Two rooms: the Cellar has jazz every Friday at 8, the Loft has comedy on the first Sunday of the month at 7:30 pm.\nBands should be able to ask to play. Jazz is 12 pounds, comedy 8. Call the bar on +44 20 7946 0958 for hire.",
                'wants' => ['type' => 'venue', 'name' => 'Anchor', 'place.address' => 'Quay', 'place.city' => 'Whitby', 'requests' => true, 'events' => 2, 'has' => ['parts' => 'Cellar'], 'not' => ['7946'], 'event' => [
                    ['name' => 'jazz', 'repeats' => 'weekly', 'days' => [5], 'time' => '20:00', 'price' => 12, 'part' => 'Cellar'],
                    ['name' => 'comedy', 'repeats' => 'monthly_weekday', 'days' => [0], 'week' => 1, 'time' => '19:30', 'price' => 8, 'part' => 'Loft'],
                ]],
                'then' => ['words' => 'No comedy any more.', 'wants' => ['events' => 1, 'event' => [['name' => 'jazz', 'time' => '20:00']]]],
            ],
            'hebrew' => [
                'words' => 'סטודיו לפילאטיס ברחובות, שיעורים בימי ראשון ורביעי בשמונה בערב, 60 שקלים לשיעור, צריך להירשם מראש.',
                'wants' => ['type' => 'talent', 'language' => 'he', 'timezone' => 'Asia/Jerusalem', 'clock' => null, 'events' => 1, 'event' => [
                    ['name' => 'פילאטיס', 'repeats' => 'weekly', 'days' => [0, 3], 'time' => '20:00', 'price' => 60, 'currency' => 'ILS', 'signup' => true],
                ]],
            ],
            'curator' => [
                'words' => "I list other people's events in our town, Lewes: concerts, fairs, talks. People should be able to send me theirs. I also want it on my own website.",
                'wants' => ['type' => 'curator', 'requests' => true, 'events' => 0, 'has' => ['only_you' => 'embed']],
            ],
            'one_day' => [
                'words' => 'Summer fair on 12 June from 2 to 6 pm on the green in Aldburgh. Free, no need to book.',
                'wants' => ['events' => 1, 'event' => [['name' => 'fair', 'repeats' => null, 'date' => $june, 'time' => '14:00', 'minutes' => 240, 'price' => 0, 'signup' => false]]],
            ],
            'no_time' => [
                'words' => 'A book club, the second Wednesday of every month, in the library.',
                'wants' => ['notes' => ['timezone'], 'events' => 1, 'event' => [['name' => 'book', 'repeats' => 'monthly_weekday', 'days' => [3], 'week' => 2, 'time' => null, 'price' => null]]],
            ],
            'only_a_name' => [
                'words' => 'A page for our choir, the Saltmarsh Singers. Dark red. Dates to come.',
                'wants' => ['type' => 'talent', 'name' => 'Saltmarsh Singers', 'accent' => true, 'events' => 0, 'notes' => ['timezone']],
            ],
            'what_only_they_can' => [
                'words' => 'Pottery courses, Mondays 18:00, 6 weeks starting on '.$june.'. People pay online when they book. Connect my Google calendar, and send a newsletter.',
                'wants' => ['has' => ['only_you' => 'payments'], 'event' => [['name' => 'pottery', 'time' => '18:00', 'signup' => true]]],
            ],
            'german' => [
                'words' => 'Tangoabend in Freiburg, jeden zweiten Samstag ab '.self::germanSaturday().', 20:30 Uhr, Eintritt 9 Euro.',
                'wants' => ['language' => 'de', 'timezone' => 'Europe/Berlin', 'events' => 1, 'event' => [['name' => 'tango', 'repeats' => 'every_n_weeks', 'every' => 2, 'days' => [6], 'time' => '20:30', 'price' => 9, 'currency' => 'EUR']]],
            ],
            'a_timetable' => [
                'words' => 'Our dance school, Studio Nord. The timetable is in the picture.',
                'picture' => ['lines' => [['TIMETABLE', 44, 0], ['Mon 18:00 - 19:00  Beginners', 26, 0], ['Tue 18:00 - 19:30  Improvers', 26, 0], ['Thu 19:30 - 21:00  Advanced', 26, 0], ['Sat 10:00 - 11:00  Children', 26, 0]]],
                'wants' => ['name' => 'Studio Nord', 'clock' => 24, 'events' => 4, 'event' => [
                    ['name' => 'beginners', 'days' => [1], 'time' => '18:00', 'minutes' => 60], ['name' => 'improvers', 'days' => [2], 'time' => '18:00', 'minutes' => 90],
                    ['name' => 'advanced', 'days' => [4], 'time' => '19:30', 'minutes' => 90], ['name' => 'children', 'days' => [6], 'time' => '10:00', 'minutes' => 60],
                ]],
            ],
            'a_flyer_alone' => [
                'words' => '',
                'picture' => ['lines' => [['HARBOUR JAZZ', 60, 0], ['Saturday 12 June, 7:30 pm', 32, 0], ['The Boathouse, Aldburgh', 32, 0], ['Tickets 15 pounds', 32, 0]]],
                'wants' => ['events' => 1, 'event' => [['name' => 'jazz', 'date' => $june, 'time' => '19:30', 'price' => 15, 'place.name' => 'Boathouse', 'picture' => 1]]],
            ],
            'quick_and_sloppy' => [
                'words' => 'hi can u make me a page for my quiz nite its every thurs 8.30 pm at the red lion in ossett 2 quid a head thx',
                'wants' => ['timezone' => 'Europe/London', 'language' => 'en', 'events' => 1, 'event' => [['name' => 'quiz', 'repeats' => 'weekly', 'days' => [4], 'time' => '20:30', 'price' => 2, 'currency' => 'GBP', 'place.name' => 'red lion']]],
            ],
            'long_and_rambling' => [
                'words' => 'So my sister and I started this knitting circle back in 2019, just the two of us and a flask, and then it grew and grew, we were eleven last winter! We used to meet on Mondays but since the spring it is Wednesdays, because of the choir, from 2 till 4 in the afternoon, in the community centre on Brook Street in Todmorden. It costs nothing, you only need to bring your own wool (tea is 50p, biscuits are free). Everybody is welcome, beginners too, somebody will always show you how. My nephew said we should have a page because people keep asking me when it is and I keep telling them and then they forget.',
                'wants' => ['type' => 'talent', 'timezone' => 'Europe/London', 'events' => 1, 'event' => [['name' => 'knit', 'repeats' => 'weekly', 'days' => [3], 'time' => '14:00', 'minutes' => 120, 'price' => 0, 'signup' => false, 'place.name' => 'community centre']]],
            ],
            'festival' => [
                'words' => 'Folk weekend 6, 7 and 8 August in the old quarry near Matlock. Friday from 5pm, Saturday and Sunday from noon. Day tickets 20 pounds. Three stages: Quarry, Barn, Tent.',
                'wants' => ['timezone' => 'Europe/London', 'has' => ['parts' => 'Barn'], 'events' => 3, 'event' => [
                    ['date' => self::next(8, 6), 'repeats' => null, 'time' => '17:00', 'price' => 20], ['date' => self::next(8, 7), 'repeats' => null, 'time' => '12:00'], ['date' => self::next(8, 8), 'repeats' => null, 'time' => '12:00'],
                ]],
            ],
            'children_by_age' => [
                'words' => "Swim lessons for kids at Riverside Pool, Tulsa\nages 3-5 monday 4pm\nages 6-8 monday 4:45pm\nages 9-12 wednesday 4pm\n30 min each, \$15, max 6 kids, parents must sign up",
                'wants' => ['timezone' => 'America/Chicago', 'clock' => 12, 'events' => 3, 'event' => [
                    ['name' => '3-5', 'days' => [1], 'time' => '16:00', 'minutes' => 30, 'price' => 15, 'currency' => 'USD', 'signup' => true, 'places' => 6, 'place.name' => 'Riverside Pool'],
                    ['name' => '6-8', 'days' => [1], 'time' => '16:45', 'places' => 6], ['name' => '9-12', 'days' => [3], 'time' => '16:00', 'places' => 6],
                ]],
            ],
            'church' => [
                'words' => "St Brigid's parish, Killarney. Mass on Saturday evening at 6.30 and on Sunday at 9 and at 11. Coffee morning the first Friday of the month after the 10 o'clock Mass, in the hall. All welcome.",
                'wants' => ['name' => 'Brigid', 'timezone' => 'Europe/Dublin', 'event' => [
                    ['name' => 'mass', 'repeats' => 'weekly', 'days' => [6], 'time' => '18:30'], ['name' => 'mass', 'repeats' => 'weekly', 'days' => [0], 'time' => '09:00'], ['name' => 'mass', 'repeats' => 'weekly', 'days' => [0], 'time' => '11:00'],
                    ['name' => 'coffee', 'repeats' => 'monthly_weekday', 'days' => [5], 'week' => 1],
                ]],
            ],
            'band_on_tour' => [
                'words' => "We're the Copper Kettles, four of us, folk punk. Spring tour:\n3 April - The Tin Shed, Leeds - 8pm - £10\n4 April - Dockside Arts, Hull - 7.30pm - £12\n10 April - The Parlour, Durham - 8pm - pay what you can\n11 April - Brewery Yard, Carlisle - 8pm - £10",
                'wants' => ['type' => 'talent', 'name' => 'Copper Kettles', 'timezone' => 'Europe/London', 'events' => 4, 'event' => [
                    ['date' => self::next(4, 3), 'time' => '20:00', 'price' => 10, 'currency' => 'GBP', 'place.name' => 'Tin Shed', 'place.city' => 'Leeds'], ['date' => self::next(4, 4), 'time' => '19:30', 'price' => 12, 'place.city' => 'Hull'],
                    ['date' => self::next(4, 10), 'time' => '20:00', 'price' => null, 'place.city' => 'Durham'], ['date' => self::next(4, 11), 'time' => '20:00', 'price' => 10, 'place.city' => 'Carlisle'],
                ]],
            ],
            'every_other_tuesday' => [
                'words' => 'Swing dancing every other Tuesday, 8 to 11pm, Union Hall in Portland Oregon. ten bucks at the door',
                'wants' => ['timezone' => 'America/Los_Angeles', 'events' => 1, 'event' => [['name' => ['swing', 'danc'], 'repeats' => 'every_n_weeks', 'every' => 2, 'days' => [2], 'time' => '20:00', 'minutes' => 180, 'price' => 10, 'currency' => 'USD', 'place.name' => 'Union Hall']]],
            ],
            // The app has no dinar, and the price must not come out in dollars.
            'arabic' => [
                'words' => 'دروس رسم للأطفال في عمّان كل يوم سبت الساعة العاشرة صباحا، عشرة دنانير للحصة، والتسجيل مطلوب.',
                'wants' => ['language' => 'ar', 'timezone' => 'Asia/Amman', 'notes' => ['no_currency'], 'events' => 1, 'event' => [['name' => 'رسم', 'repeats' => 'weekly', 'days' => [6], 'time' => '10:00', 'price' => null, 'signup' => true]]],
            ],
            'a_question' => [
                'words' => 'can i use this for my band and does it cost anything?',
                'wants' => ['type' => 'talent', 'name' => null, 'events' => 0],
            ],
            'one_that_is_over' => [
                'words' => 'The last craft fair was on '.self::day(-60).', thank you all for coming! The next one is on '.self::day(75).', 10:00 to 16:00 in the sports hall. Entry two euros fifty.',
                'wants' => ['clock' => 24, 'notes' => ['timezone'], 'event' => [['name' => 'craft', 'date' => self::day(75, 'Y-m-d'), 'time' => '10:00', 'minutes' => 360, 'price' => 2.5, 'currency' => 'EUR', 'place.name' => 'sports hall']]],
            ],
        ];
    }

    /**
     * What is not as it should be, a line for each.
     *
     * @param  array<string, mixed>  $setup  SetupFile::toArray()
     * @param  array<string, mixed>  $wants
     * @param  list<string>  $notes  what the setup says was guessed or left out
     * @return list<string>
     */
    public static function missing(array $setup, array $wants, array $notes = []): array
    {
        $off = [];
        foreach (array_diff_key($wants, ['events' => 1, 'event' => 1, 'has' => 1, 'not' => 1, 'notes' => 1]) as $key => $want) {
            if (! self::same(data_get($setup, $key), $want)) {
                $off[] = "$key is ".self::say(data_get($setup, $key)).', not '.self::say($want);
            }
        }
        if (isset($wants['events']) && count($setup['events']) !== $wants['events']) {
            $off[] = count($setup['events']).' events, not '.$wants['events'];
        }
        foreach ($wants['event'] ?? [] as $want) {
            $near = collect($setup['events'])->map(fn (array $event) => array_filter($want, fn ($value, string $key) => ! self::same(data_get($event, $key), $value), ARRAY_FILTER_USE_BOTH))->sortBy(fn (array $wrong) => count($wrong))->first();
            if ($near !== []) {
                $off[] = 'no event '.self::say($want).($near ? ', the nearest is off on '.implode(', ', array_keys($near)) : '');
            }
        }
        foreach ($wants['has'] ?? [] as $list => $value) {
            if (! preg_grep('/'.preg_quote($value, '/').'/iu', $setup[$list])) {
                $off[] = "$list has no $value";
            }
        }
        foreach ($wants['not'] ?? [] as $word) {
            if (str_contains((string) json_encode($setup, JSON_UNESCAPED_UNICODE), $word)) {
                $off[] = "\"$word\" stands on it";
            }
        }

        foreach (array_diff($wants['notes'] ?? [], $notes) as $note) {
            $off[] = "nothing says $note";
        }

        return $off;
    }

    private static function same(mixed $is, mixed $want): bool
    {
        return match (true) {
            $want === true => (bool) $is,
            $want === false => ! $is,
            is_array($want) && is_string($is) => array_filter($want, fn (string $one) => mb_stripos($is, $one) !== false) !== [],
            // A place by a word of it: "in Mill Park" is a park or a part of a town, and the page prints the same.
            is_string($want) && is_array($is) => mb_stripos(implode("\n", $is), $want) !== false,
            is_string($want) && is_string($is) => mb_stripos($is, $want) !== false,
            default => $is == $want && ($is === null) === ($want === null),
        };
    }

    private static function say(mixed $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** The next such day to come, as a day with no year is read. */
    public static function next(int $month, int $day): string
    {
        $date = Carbon::create(Carbon::now()->year, $month, $day, 23, 59);

        return ($date->isPast() ? $date->addYear() : $date)->format('Y-m-d');
    }

    /** A day so many days from now, as people write it. */
    public static function day(int $from, string $format = 'j F Y'): string
    {
        return Carbon::now()->addDays($from)->format($format);
    }

    private static function germanSaturday(): string
    {
        return Carbon::now()->addWeeks(2)->next(Carbon::SATURDAY)->format('d.m.Y');
    }
}
