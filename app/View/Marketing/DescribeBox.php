<?php

namespace App\View\Marketing;

use App\Services\Marketing\HeroExperiment;
use App\Services\Setups\DescribeIt;
use App\Utils\TurnstileUtils;

/**
 * The box at the top of the homepage where a visitor says what their schedule should do
 * (marketing/daylight/describe, resources/js/pages/daylight/describe.js), while DescribeIt is on.
 * The page is one anonymous copy at the edge (docs/CACHING.md): nothing here may depend on who asks.
 *
 * The examples only fill the box. They are ours and invented, and must stay things the Free plan does.
 */
final class DescribeBox
{
    private const EXAMPLES = [
        'yoga' => [
            'label' => 'Yoga studio',
            'words' => 'A small yoga studio in Porthaven. Our weekly classes are on the timetable, 12 places each, and people pay $12 at the door.',
            'pictures' => ['marketing/describe/logo.png', 'marketing/describe/timetable.jpg', 'headers/Yoga_and_Wellness.webp'],
        ],
        'jazz' => [
            'label' => 'Jazz club',
            'words' => 'A jazz club called Lowlight, on Mercer Street in Aldbury. Live music Thursday to Saturday at 8 pm, tickets $25. The room can also be hired for private parties.',
            'pictures' => [],
        ],
        'market' => [
            'label' => 'Market',
            'words' => 'The Fennel Street farmers market, every Sunday from 9 to 2, May to October. Free to visit. Stallholders should be able to ask for a place.',
            'pictures' => [],
        ],
    ];

    /** @return array<string, mixed>|null null while the switch is off, and the page is as it was */
    public static function forPage(): ?array
    {
        return DescribeIt::on() ? self::data() : null;
    }

    /** @return array<string, mixed> */
    public static function data(): array
    {
        $examples = array_map(fn (array $example) => [
            'pictures' => array_map(fn (string $path) => asset('images/'.$path), $example['pictures']),
        ] + $example, self::EXAMPLES);

        return [
            'copy' => HeroExperiment::DESCRIBE[HeroExperiment::DESCRIBE_KEY],
            'examples' => $examples,
            'island' => [
                'send' => route_path('setup.send'),
                'captcha' => TurnstileUtils::getSiteKey(),
                'examples' => $examples,
                'most' => DescribeIt::MAX_PICTURES,
                'kb' => DescribeIt::MAX_PICTURE_KB,
                'languages' => array_keys(config('app.supported_languages')),
            ],
        ];
    }
}
