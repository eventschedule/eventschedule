<?php

namespace Tests\Unit;

use App\Services\Messaging\PhoneReader;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A number is read with the country it was typed in, and kept as typed where that leaves any doubt
 * (App\Services\Messaging\PhoneReader). The numbers are the ones each country reserves for fiction
 * or the examples of libphonenumber's own metadata.
 */
class PhoneReaderTest extends TestCase
{
    /** @return array<string, array{?string, string, ?string}> */
    public static function numbers(): array
    {
        $rows = [
            'il' => [
                '054-123-4567' => '+972541234567',
                '03-123-4567' => '+97231234567',
                '972 54 123 4567' => '+972541234567',
                '00 972 54 123 4567' => '+972541234567',
                '+972 (0)54-123-4567' => '+972541234567',
                '٠٥٤١٢٣٤٥٦٧' => '+972541234567',
                "\u{202a}+972 54-123-4567\u{202c}" => '+972541234567',
                '<054-123-4567>' => '+972541234567',
                // Nobody in Israel leaves the 0 out, and a mobile in Poland looks just like this.
                '541 234 567' => '541 234 567',
                // A visitor's own number, which Israel has no way to dial.
                '07700 900123' => '07700 900123',
                '054-1234567 / 052-7654321' => '054-1234567 / 052-7654321',
                '054-1234567 ext 3' => '054-1234567 ext 3',
            ],
            'gb' => [
                '07700 900123' => '+447700900123',
                '020 7946 0958' => '+442079460958',
                '+44 (0)7700 900123' => '+447700900123',
                '0044 7700 900123' => '+447700900123',
                // An American's number has the shape of a London one without its 0.
                '207 555 0199' => '207 555 0199',
            ],
            'us' => [
                '207 555 0199' => '+12075550199',
                '(207) 555-0199' => '+12075550199',
                '1-207-555-0199' => '+12075550199',
                '+1 207 555 0199' => '+12075550199',
                '+44 7700 900123' => '+447700900123',
                '555 0199' => '555 0199',
                '054-123-4567' => '054-123-4567',
            ],
            'it' => [
                '06 1234 5678' => '+390612345678',
                '333 123 4567' => '+393331234567',
                '+39 06 1234 5678' => '+390612345678',
                '+39 (0)6 1234 5678' => '+390612345678',
            ],
            // No prefix at all, a prefix of another shape, and one people usually leave out.
            'es' => ['612 345 678' => '+34612345678'],
            'ci' => ['07 12 34 56 78' => '+2250712345678'],
            'hu' => ['06 20 123 4567' => '+36201234567'],
            'ru' => ['8 912 345-67-89' => '+79123456789', '912 345-67-89' => '+79123456789'],
            'in' => ['98765 43210' => '+919876543210', '098765 43210' => '+919876543210'],
            // Buenos Aires without its area code is not a number that can be dialled from elsewhere.
            'ar' => ['15 1234 5678' => '15 1234 5678'],
            // They share a dial code, so they dial each other the same way.
            'je' => ['020 7946 0958' => '+442079460958'],
            'ky' => ['207 555 0199' => '+12075550199'],
            '' => [
                '054-123-4567' => '054-123-4567',
                '207 555 0199' => '207 555 0199',
                '  207  555 0199 ' => '207 555 0199',
                '972541234567' => '972541234567',
                '00 972 54 123 4567' => '+972541234567',
                '+972 54 123 4567' => '+972541234567',
                '+1 555 0100' => '+1 555 0100',
                '+0712345678' => '+0712345678',
                'call my mother' => 'call my mother',
                '   ' => null,
            ],
            // What a schedule may hold in place of a country.
            'isr' => ['054-123-4567' => '054-123-4567'],
        ];

        $cases = [];
        foreach ($rows as $country => $numbers) {
            foreach ($numbers as $typed => $stored) {
                $cases[($country ?: 'no country').': '.$typed] = [$country ?: null, (string) $typed, $stored];
            }
        }

        return $cases;
    }

    #[DataProvider('numbers')]
    public function test_a_number_is_read_where_it_can_only_mean_one_thing(?string $country, string $typed, ?string $stored): void
    {
        $this->assertSame($stored, PhoneReader::read($typed, $country));
        // Reading what was stored changes nothing.
        $this->assertSame($stored, PhoneReader::read($stored, $country));
    }

    public function test_what_is_not_text_is_nothing_and_a_page_of_it_fits_the_column(): void
    {
        $this->assertNull(PhoneReader::read(['054-123-4567'], 'il'));
        $this->assertNull(PhoneReader::read(null, 'il'));
        $this->assertSame(255, mb_strlen(PhoneReader::read(str_repeat('שלום', 500), 'il')));
        $this->assertSame('054-123-4567 {{ x }}', PhoneReader::read("<b>054-123-4567</b>\n{{ x }}", 'il'));
    }

    public function test_a_link_dials_one_number_or_nothing(): void
    {
        $this->assertSame('+972541234567', PhoneReader::dialable('+972541234567'));
        $this->assertSame('0541234567', PhoneReader::dialable('054-123 4567'));
        $this->assertSame('5550199', PhoneReader::dialable('555 0199'));
        foreach (['054-1234567 / 052-7654321', '054-1234567 ext 3', 'n/a', '--', '', null] as $no) {
            $this->assertNull(PhoneReader::dialable($no));
        }
    }

    public function test_a_phone_needs_a_digit(): void
    {
        $this->assertTrue(PhoneReader::hasDigits('054'));
        $this->assertTrue(PhoneReader::hasDigits('٠٥٤'));
        foreach (['n/a', '-', ' ', null, ['054']] as $no) {
            $this->assertFalse(PhoneReader::hasDigits($no));
        }
    }

    /** The table was written from the vendor file we ship: a new one means running the tool again. */
    public function test_the_table_is_the_one_the_country_picker_ships(): void
    {
        $js = file_get_contents(public_path('vendor/intl-tel-input/js/intlTelInput.min.js'));
        preg_match_all('/\["([a-z]{2})","(\d+)"/', $js, $rows, PREG_SET_ORDER);

        $picker = [];
        foreach ($rows as [, $country, $dial]) {
            $picker[strtoupper($country)] = (int) $dial;
        }
        $table = array_map(fn (array $row) => $row[0], require resource_path('data/phone-countries.php'));

        $this->assertGreaterThan(200, count($picker));
        $this->assertSame([], array_diff_assoc($picker, $table), 'Run node tools/phone-countries.mjs.');
    }

    public function test_every_pattern_compiles(): void
    {
        foreach (require resource_path('data/phone-countries.php') as $country => [$dial, $prefix, $always, $lengths, $pattern]) {
            $this->assertNotFalse(@preg_match('/^(?:'.$pattern.')$/D', '1'), $country);
            $this->assertNotEmpty($lengths, $country);
            $this->assertSame($prefix === null ? false : $always, $always, $country);
        }
    }

    /** 390 begins an Italian mobile, and is also +39 and the 0 an Italian landline keeps. */
    public function test_a_number_with_two_readings_is_kept_as_typed(): void
    {
        $this->assertSame('390 783 2476', PhoneReader::read('390 783 2476', 'IT'));
        $this->assertSame('481 630 778', PhoneReader::read('481 630 778', 'PL'));
        $this->assertSame('+393907832476', PhoneReader::read('+39 390 783 2476', 'IT'));
    }
}
