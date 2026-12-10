<?php

namespace Tests\Unit;

use App\Services\Schedules\SponsorUtils;
use PHPUnit\Framework\TestCase;

/**
 * Where an event's new sponsor logos go among the kept ones (SponsorUtils::placeUploads()): at the
 * place the page showed each, or last when none was sent. The browser half is
 * EventFormSectionsJourneyTest::test_new_and_relogoed_sponsors_are_stored_where_they_were_dropped().
 */
class SponsorPlacementTest extends TestCase
{
    private function names(array $sponsors): array
    {
        return array_column($sponsors, 'name');
    }

    private function upload(string $name, mixed $at): array
    {
        return ['at' => $at, 'sponsor' => ['name' => $name]];
    }

    public function test_each_upload_takes_the_place_it_was_shown_at(): void
    {
        $kept = [['name' => 'S0'], ['name' => 'S1']];

        $this->assertSame(['N0', 'S0', 'N1', 'S1'], $this->names(SponsorUtils::placeUploads($kept, [$this->upload('N0', '0'), $this->upload('N1', '2')])));
        // Sent in any order: the places are the list's.
        $this->assertSame(['N0', 'S0', 'N1', 'S1'], $this->names(SponsorUtils::placeUploads($kept, [$this->upload('N1', 2), $this->upload('N0', 0)])));
        $this->assertSame(['S0', 'S1', 'N0', 'N1'], $this->names(SponsorUtils::placeUploads($kept, [$this->upload('N0', 2), $this->upload('N1', 3)])));
        // A place past the end is the end.
        $this->assertSame(['S0', 'S1', 'N0'], $this->names(SponsorUtils::placeUploads($kept, [$this->upload('N0', 40)])));
    }

    public function test_an_upload_with_no_place_goes_last_as_it_always_did(): void
    {
        $kept = [['name' => 'S0'], ['name' => 'S1']];

        $this->assertSame(['S0', 'S1', 'N0', 'N1'], $this->names(SponsorUtils::placeUploads($kept, [$this->upload('N0', null), $this->upload('N1', null)])));
        $this->assertSame(['N1', 'S0', 'S1', 'N0'], $this->names(SponsorUtils::placeUploads($kept, [$this->upload('N0', 'x'), $this->upload('N1', 0)])));
        $this->assertSame(['S0', 'S1', 'N0'], $this->names(SponsorUtils::placeUploads($kept, [$this->upload('N0', -1)])));
        $this->assertSame([['name' => 'S0'], ['name' => 'S1']], SponsorUtils::placeUploads($kept, []));
    }
}
