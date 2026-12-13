<?php

namespace Tests\Unit;

use App\Services\Venues\StreetLine;
use Tests\TestCase;

/**
 * The street field of an import keeps the street, and only loses what has a field of its own.
 *
 * The model was asked for "just the street address" and gave "12 High Street, Manchester M1 1AA,
 * United Kingdom"; ticket sites put the same in streetAddress. That became the venue's address1.
 * Half of these are the clean-up working, the other half it keeping its hands off a street.
 */
class StreetLineTest extends TestCase
{
    public function test_a_uk_address_keeps_its_unit_and_street(): void
    {
        $this->assertSame('Unit 4, 12 High Street',
            StreetLine::strip('Unit 4, 12 High Street, Manchester, M1 1AA', 'Manchester', '', 'M1 1AA', 'gb'));
        $this->assertSame('12 High Street',
            StreetLine::strip('12 High Street, Manchester M1 1AA, United Kingdom', 'Manchester', '', 'M1 1AA', 'gb'));
        $this->assertSame('12 High Street',
            StreetLine::strip('12 High Street, Manchester, M1 1AA, UK', 'Manchester', null, 'M1 1AA', 'GB'));
    }

    public function test_a_us_address_keeps_the_street(): void
    {
        $this->assertSame('500 Main St',
            StreetLine::strip('500 Main St, Springfield, IL 62701, USA', 'Springfield', 'IL', '62701', 'us'));
        $this->assertSame('500 Main St',
            StreetLine::strip('500 Main St, Springfield, IL 62701, U.S.', 'Springfield', 'IL', '62701', 'us'));
        $this->assertSame('500 Main St, Suite 2',
            StreetLine::strip('500 Main St, Suite 2, Springfield IL 62701', 'Springfield', 'IL', '62701', 'us'));
    }

    public function test_a_street_named_after_a_city_stays(): void
    {
        $this->assertSame('Manchester Road', StreetLine::strip('Manchester Road, Bolton', 'Bolton', '', '', 'gb'));
        $this->assertSame('Manchester Road', StreetLine::strip('Manchester Road', 'Manchester', '', '', 'gb'));
    }

    public function test_only_what_a_filled_field_holds_is_removed(): void
    {
        // No city field: the city in the line is not guessed at.
        $this->assertSame('12 High Street, Manchester', StreetLine::strip('12 High Street, Manchester', '', '', '', ''));
        $this->assertSame('12 High Street, Manchester', StreetLine::strip('12 High Street, Manchester', null, null, null, null));
        // Only from the end: a part in the middle that is not the city keeps what follows it.
        $this->assertSame('12 High Street, Ancoats, Manchester',
            StreetLine::strip('12 High Street, Ancoats, Manchester', 'Salford', '', '', ''));
    }

    public function test_case_and_accents_do_not_matter(): void
    {
        $this->assertSame('Bahnhofstrasse 1', StreetLine::strip('Bahnhofstrasse 1, ZURICH, 8001, Schweiz', 'Zürich', '', '8001', 'ch'));
        $this->assertSame('Rua Augusta 10', StreetLine::strip('Rua Augusta 10, lisboa, Portugal', 'Lisboa', '', '', 'pt'));
    }

    public function test_the_country_by_name_in_a_supported_language_or_by_code(): void
    {
        $this->assertSame('Calle Mayor 5', StreetLine::strip('Calle Mayor 5, Madrid, España', 'Madrid', '', '', 'es'));
        $this->assertSame('Calle Mayor 5', StreetLine::strip('Calle Mayor 5, Madrid, ESP', 'Madrid', '', '', 'es'));
        $this->assertSame('Calle Mayor 5', StreetLine::strip('Calle Mayor 5, Madrid, ES', 'Madrid', '', '', 'ESP'));
        // A country the row does not name stays, and so does everything before it.
        $this->assertSame('Calle Mayor 5, Madrid, France', StreetLine::strip('Calle Mayor 5, Madrid, France', 'Madrid', '', '', 'es'));
    }

    public function test_non_latin_addresses_and_their_commas(): void
    {
        $this->assertSame('רחוב הרצל 10', StreetLine::strip('רחוב הרצל 10, תל אביב, ישראל', 'תל אביב', '', '', 'il'));
        $this->assertSame('شارع الملك فهد 12', StreetLine::strip('شارع الملك فهد 12، الرياض', 'الرياض', '', '', 'sa'));
    }

    public function test_a_house_number_is_not_taken_for_a_postal_code(): void
    {
        // A short postal code may be a house number as well: it is only dropped as a whole part.
        $this->assertSame('Main Street 12', StreetLine::strip('Main Street 12', 'Springfield', '', '12', ''));
        $this->assertSame('62701 Main Street', StreetLine::strip('62701 Main Street', 'Springfield', 'IL', '62701', 'us'));
        $this->assertSame('12 High Street', StreetLine::strip('12 High Street M1 1AA', 'Manchester', '', 'M1 1AA', 'gb'));
    }

    public function test_the_first_part_stays_and_the_line_is_never_emptied(): void
    {
        $this->assertSame('Manchester', StreetLine::strip('Manchester', 'Manchester', '', '', 'gb'));
        $this->assertSame('Manchester', StreetLine::strip('Manchester, M1 1AA', '', '', 'M1 1AA', 'gb'));
        $this->assertSame('M1 1AA', StreetLine::strip('M1 1AA', 'Manchester', '', 'M1 1AA', 'gb'));
        $this->assertSame('', StreetLine::strip('', 'Manchester', '', '', 'gb'));
        // A trailing comma goes with the parts it followed.
        $this->assertSame('12 High Street', StreetLine::strip('12 High Street, Manchester,', 'Manchester', '', '', 'gb'));
    }
}
