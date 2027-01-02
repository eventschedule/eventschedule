<?php

namespace Tests\Unit\Setups;

use App\Services\Setups\SetupPhrases;
use PHPUnit\Framework\TestCase;

/** The lit sentence: exact pieces of their words, none sharing a letter, in the order of the text. */
class SetupPhrasesTest extends TestCase
{
    public function test_they_come_in_the_order_of_the_text_whatever_order_they_were_given_in(): void
    {
        $this->assertSame(['yoga in the park', 'Tuesdays', '12 pounds'], $this->quotes(
            'I teach yoga in the park, Tuesdays and Thursdays, 12 pounds', ['12 pounds', 'yoga in the park', 'Tuesdays'],
        ));
    }

    public function test_a_later_one_that_overlaps_is_dropped(): void
    {
        $words = 'I teach yoga in the park on Tuesdays';

        $this->assertSame(['yoga in the park'], $this->quotes($words, ['yoga in the park', 'the park on Tuesdays', 'park', 'I teach yoga']));
        $this->assertSame(['yoga', ' in'], $this->quotes($words, ['yoga', ' in']), 'side by side is no overlap');
    }

    public function test_the_same_words_twice_are_two_places_or_one(): void
    {
        $this->assertSame(['Monday', 'Monday'], $this->quotes('Monday yoga, Monday choir', ['Monday', 'Monday', 'Monday']));
    }

    public function test_only_what_stands_there_letter_for_letter(): void
    {
        $this->assertSame([], $this->quotes('Yoga in the park', ['yoga in the park', 'Yoga  in', 'tennis', '', ' ']));
        $this->assertSame(['בפארק', '19:00'], $this->quotes('יוגה בפארק בשעה 19:00', ['19:00', 'בפארק']));
    }

    /** @return list<string> */
    private function quotes(string $words, array $quotes): array
    {
        $pieces = array_map(fn (string $quote) => ['quote' => $quote, 'ref' => 'name'], $quotes);

        return array_column(SetupPhrases::inOrder($words, $pieces), 'quote');
    }
}
