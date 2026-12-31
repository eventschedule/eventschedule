<?php

namespace Tests\Unit;

use App\Services\Graphics\VisualText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** A line in the order GD draws it: from the left, a font to a piece. */
class VisualTextTest extends TestCase
{
    #[DataProvider('lines')]
    public function test_a_line_is_put_in_the_order_it_is_drawn(string $written, array $drawn): void
    {
        $this->assertSame($drawn, VisualText::pieces($written));
    }

    public static function lines(): array
    {
        return [
            'empty' => ['', []],
            'latin alone' => ['Tue, Dec 8', [['Tue, Dec 8', 'latin']]],
            'a hebrew day before its date' => ['ג׳ 08/12', [['08/12 ', 'latin'], ['׳ג', 'hebrew']]],
            'a hebrew month in the middle' => ['8 דצמ 2026', [['8 ', 'latin'], ['מצד', 'hebrew'], [' 2026', 'latin']]],
            'brackets turn around with what they hold' => ['אב (ג)', [['(', 'latin'], ['ג', 'hebrew'], [') ', 'latin'], ['בא', 'hebrew']]],
            'a vowel point stays on its letter' => ['שָׁב', [['בשָׁ', 'hebrew']]],
            'arabic with a number' => ['ديسمبر 8', [['8 ', 'latin'], ['ربمسيد', 'arabic']]],
        ];
    }
}
