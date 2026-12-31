<?php

namespace Tests\Feature\Characterization;

use App\Services\Marketing\DiscoveryWalls;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Which events stand on the homepage, on /browse and on /for-talent's rail, and in what order, for
 * calendars made up from a number: every kind of series and end, zones on both sides of the date
 * line, drafts, private, cancelled, hidden and unaccepted events, long runs, missing pictures. The
 * answers were written by the code of 2026-12-31, before these lists were made quicker; what may
 * stand there at all, one rule at a time, is DiscoveryCharacterizationTest's.
 */
class DiscoveryWallsCharacterizationTest extends TestCase
{
    use RefreshDatabase;

    /** Before midnight and after it for some of the zones, a clock change, and the end of February. */
    private const MOMENTS = ['2026-12-31 11:00:00', '2027-01-02 04:15:00', '2027-02-28 13:00:00', '2027-03-28 00:30:00'];

    private const ZONES = ['America/New_York', 'Europe/London', 'Asia/Jerusalem', 'Asia/Tokyo', 'America/Sao_Paulo', 'Asia/Kolkata'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    #[DataProvider('corpora')]
    public function test_the_walls_hold_the_same_events_in_the_same_order(int $seed, array $expected): void
    {
        $this->seedCorpus($seed);

        $this->assertSame($expected, $this->walls());
    }

    /** @return array<string, array<string, string>> */
    private function walls(): array
    {
        $names = fn (Collection $items) => $items->map(fn ($item) => substr($item->name, 6))->implode(' ');

        foreach (self::MOMENTS as $moment) {
            $this->travelTo(Carbon::parse($moment, 'UTC'));
            [$wall, $more, $listings, $teaser] = DiscoveryWalls::browse(Carbon::now('UTC'));

            $walls[$moment] = [
                'home' => $names(DiscoveryWalls::home()),
                'browse' => $names($wall),
                'more' => count($more).' schedules, '.$listings.' listings',
                'teaser' => $names($teaser),
                'talent' => $names(DiscoveryWalls::talent()),
            ];
        }

        return $walls;
    }

    /** 40 schedules, 300 events (a third of them series) and 30 listings from other sites. */
    private function seedCorpus(int $seed): void
    {
        mt_srand($seed);
        $now = Carbon::parse('2026-12-31', 'UTC');
        $pick = fn (array $from) => $from[mt_rand(0, count($from) - 1)];
        $chance = fn (int $percent) => mt_rand(1, 100) <= $percent;
        $day = fn (int $from, int $to) => $now->copy()->addDays(mt_rand($from, $to));

        for ($i = 1; $i <= 40; $i++) {
            $owner = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => "walls$seed.$i@gmail.com", 'created_at' => '2026-06-01 12:00:00']);
            $roles[] = [DB::table('roles')->insertGetId([
                'user_id' => $chance(90) ? $owner : null, 'subdomain' => "walls{$seed}s$i", 'type' => $pick(['venue', 'talent', 'talent', 'curator']),
                'name' => "House $i", 'email' => "walls$seed.$i@gmail.com", 'email_verified_at' => $chance(90) ? $now : null, 'timezone' => $pick(self::ZONES),
                'profile_image_url' => $chance(60) ? 'profile.png' : null, 'is_unlisted' => $chance(5), 'is_deleted' => $chance(5), 'plan_type' => 'free',
            ]), $owner];
        }

        DB::table('discovery_hidden_schedules')->insert(['role_id' => $pick($roles)[0]]);

        for ($i = 1; $i <= 300; $i++) {
            // A few schedules publish most of it.
            [$role, $owner] = $chance(30) ? $roles[mt_rand(0, 2)] : $pick($roles);
            $series = $chance(33);
            $start = $day($series ? -400 : -20, 100)->addMinutes(15 * mt_rand(0, 95));
            $rhythm = $series ? $pick(['weekly', 'weekly', 'weekly', 'daily', 'monthly_date', 'monthly_weekday', 'every_n_weeks', 'yearly']) : null;
            $end = $series ? $pick(['never', 'on_date', 'after_events']) : 'never';
            $event = DB::table('events')->insertGetId([
                'user_id' => $owner, 'creator_role_id' => $chance(97) ? $role : null, 'name' => 'Night '.$i.($chance(3) ? ' closed' : ''), 'slug' => "n$i",
                'starts_at' => $start->format('Y-m-d H:i:s'), 'duration' => $pick([null, 1, 1.5, 2, 3, 6, 30, 72, 400]),
                'days_of_week' => ! $series ? null : (in_array($rhythm, ['weekly', 'every_n_weeks']) ? $pick(['0111110', '1000001', '0001000', '0000010', '0000000']) : '1111111'),
                'recurring_frequency' => $rhythm, 'recurring_interval' => $rhythm === 'every_n_weeks' ? mt_rand(2, 6) : null, 'recurring_end_type' => $end,
                'recurring_end_value' => ['never' => null, 'on_date' => $day(-30, 200)->format('Y-m-d'), 'after_events' => (string) mt_rand(3, 90)][$end],
                'recurring_exclude_dates' => $series && $chance(20) ? json_encode([$day(0, 8)->format('Y-m-d'), $day(0, 60)->format('Y-m-d')]) : null,
                'recurring_include_dates' => $series && $chance(15) ? json_encode([$day(-20, 60)->format('Y-m-d')]) : null,
                'flyer_image_url' => $chance(75) ? 'flyer.png' : null,
                'image_variants' => $chance(90) ? json_encode(['src' => ['w' => $pick([1080, 800, 400]), 'h' => $pick([1350, 1080, 600])]]) : null,
                'is_private' => $chance(6), 'is_draft' => $chance(6), 'is_cancelled' => $chance(5), 'is_hidden_from_discovery' => $chance(4), 'event_password' => $chance(4) ? 'pw' : null,
            ]);

            $on = [$role => $chance(95)] + ($chance(35) ? [$pick($roles)[0] => $pick([1, 1, null, 0])] : []);
            DB::table('event_role')->insert(array_map(fn ($id, $accepted) => ['event_id' => $event, 'role_id' => $id, 'is_accepted' => $accepted], array_keys($on), $on));
        }

        $site = DB::table('federated_instances')->insertGetId(['instance_id' => str_pad((string) $seed, 36, '0'), 'site_url' => "https://walls$seed.test", 'secret' => 'x', 'status' => 'approved']);

        for ($i = 1; $i <= 30; $i++) {
            $start = $day(-2, 90)->addMinutes(30 * mt_rand(0, 47));
            DB::table('federated_events')->insert([
                'federated_instance_id' => $site, 'external_id' => "x$i", 'url' => "https://walls$seed.test/$i", 'name' => "Night x$i", 'starts_at' => $start, 'next_occurrence_at' => $start,
                'ends_at' => $chance(60) ? $start->copy()->addHours(mt_rand(1, 200)) : null, 'timezone' => $pick(self::ZONES), 'schedule_name' => 'Far '.mt_rand(1, 12),
                'occurrences' => json_encode([$start->toIso8601String(), $start->copy()->addWeeks(9)->toIso8601String()]), 'image_path' => 'far.jpg', 'blocked_at' => $chance(5) ? $now : null,
            ]);
        }
    }

    public static function corpora(): array
    {
        return self::GOLDEN;
    }

    private const GOLDEN = [
        'calendar 1' => [1, [
            '2026-12-31 11:00:00' => [
                'home' => '60 215 259 142 132 288 90 212 42 282 298 203 194 296',
                'browse' => '60 234 215 89 259 94 142 288 153 x10 x8 202 212 42 30 282 x14 29 22 44 148 298 136 closed 88',
                'more' => '24 schedules, 26 listings',
                'teaser' => 'x21 x27 x12 x17 x19 x25',
                'talent' => '132 253 202 293 42 282 148 298',
            ],
            '2027-01-02 04:15:00' => [
                'home' => '299 60 288 259 90 212 42 282 298 203 194 296 142 131',
                'browse' => '299 60 89 288 259 94 234 153 x10 x8 202 212 42 30 282 x14 29 22 44 148 298 136 closed 88 175',
                'more' => '24 schedules, 26 listings',
                'teaser' => 'x21 x27 x12 x17 x19 x25',
                'talent' => '253 202 293 42 282 148 298 182',
            ],
            '2027-02-28 13:00:00' => [
                'home' => '259 299 142 203 248 161 98 35 258 65 107 77 18 296',
                'browse' => '89 259 73 39 142 12 231 153 x7 238 203 46 x5 161 x15 98 35 169 65 116 8 x3 256',
                'more' => '16 schedules, 12 listings',
                'teaser' => 'x9 x11 x16 x20 x2 x26',
                'talent' => '4 238 161 46 172 98 35 169',
            ],
            '2027-03-28 00:30:00' => [
                'home' => '259 78 299 161 258 203 296 77',
                'browse' => '259 143 78 299 161 54 258 256 153 29 203 197 187 x29',
                'more' => '10 schedules, 1 listings',
                'teaser' => '',
                'talent' => '78 256 97 229 12 112 212 171',
            ],
        ]],
        'calendar 2' => [2, [
            '2026-12-31 11:00:00' => [
                'home' => '83 52 273 3 8 29 237 57 62 125 19 168 24 239',
                'browse' => 'x21 25 83 300 78 273 89 3 52 x5 8 29 209 204 x17 215 x25 15 125 174 72 124 210 24',
                'more' => '23 schedules, 27 listings',
                'teaser' => 'x3 x18 x6 x22 x27 x11',
                'talent' => '167 29 237 260 59 215 62 252',
            ],
            '2027-01-02 04:15:00' => [
                'home' => '3 29 237 8 83 57 273 184 62 125 19 168 24 239',
                'browse' => '3 50 52 x5 8 25 29 209 204 x17 183 300 284 closed 89 215 x25 15 125 174 72 x3 124 210 24',
                'more' => '22 schedules, 25 listings',
                'teaser' => 'x18 x6 x22 x27 x11 x13',
                'talent' => '29 237 260 59 215 62 252 150',
            ],
            '2027-02-28 13:00:00' => [
                'home' => '8 3 168 83 209 125 295 273 28 240 85 19 149 32',
                'browse' => '8 3 168 x23 83 145 52 209 175 125 273 89 x30 28 x14 210 x29 240 85 66 149 32 225',
                'more' => '13 schedules, 9 listings',
                'teaser' => 'x10 x15 x4 x24 x28',
                'talent' => '145 131 91 82 196 240 235 115 closed',
            ],
            '2027-03-28 00:30:00' => [
                'home' => '3 52 8 19 168 83 149 125 273 209 32 28 30 126',
                'browse' => '3 50 52 8 19 168 149 x28 125 273 89 141 209 11 32 28 30 66',
                'more' => '12 schedules, 1 listings',
                'teaser' => '',
                'talent' => '23 149 227 11 32 30 123 209',
            ],
        ]],
        'calendar 3' => [3, [
            '2026-12-31 11:00:00' => [
                'home' => '103 9 256 123 106 81 172 89 78 259 130 298 57 151',
                'browse' => '29 186 224 103 295 9 x27 256 129 106 235 5 x10 89 241 x3 x18 262 closed 7 259 156 57 178 248',
                'more' => '23 schedules, 27 listings',
                'teaser' => 'x19 x11 x8 x7 x28 x16',
                'talent' => '186 13 244 172 225 156 298 245',
            ],
            '2027-01-02 04:15:00' => [
                'home' => '123 103 9 256 106 81 172 89 78 259 130 298 57 151',
                'browse' => '123 103 54 9 129 256 106 128 235 5 172 x10 89 x3 x18 262 closed 7 259 130 156 x8 57 178 137',
                'more' => '23 schedules, 26 listings',
                'teaser' => 'x19 x11 x7 x28 x16 x23',
                'talent' => '13 244 172 225 156 298 245 249',
            ],
            '2027-02-28 13:00:00' => [
                'home' => '103 9 202 27 256 275 190 123 173 130 91 84 272 268',
                'browse' => '266 x1 103 54 277 9 202 256 128 x17 249 11 75 275 129 123 173 x4 x12 91 84 272 268 18',
                'more' => '13 schedules, 9 listings',
                'teaser' => 'x26 x13 x24 x29 x25',
                'talent' => '11 173 38 160 270 268 175 51',
            ],
            '2027-03-28 00:30:00' => [
                'home' => '103 202 9 256 81 268 49 123 175 18 130 219 294',
                'browse' => '103 202 54 277 9 256 x29 x25 128 249 49 268 142 195 129 18',
                'more' => '8 schedules, 2 listings',
                'teaser' => '',
                'talent' => '268 14 195 175 51 114 178 295',
            ],
        ]],
    ];
}
