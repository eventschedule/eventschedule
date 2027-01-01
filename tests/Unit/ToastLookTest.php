<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * The toast after a save: white words on #4BB543 were 2.63:1, in corners and colours written by
 * hand at every call. The layout names three colours now and every call names one of them.
 */
class ToastLookTest extends TestCase
{
    public function test_every_toast_takes_its_colour_from_the_layout(): void
    {
        $calls = 0;
        $strays = [];
        $files = (new Finder)->files()->in([dirname(__DIR__, 2).'/resources/js', dirname(__DIR__, 2).'/resources/views'])->name(['*.js', '*.vue', '*.php']);

        foreach ($files as $file) {
            foreach (array_slice(explode('Toastify({', $file->getContents()), 1) as $call) {
                $calls++;
                $call = strstr($call, '.showToast()', true) ?: $call;
                if (! str_contains($call, 'var(--toast-') || preg_match('/background:[^}]*#[0-9a-f]{3,8}/i', $call)) {
                    $strays[] = $file->getRelativePathname();
                }
            }
        }

        $this->assertGreaterThan(10, $calls, 'sanity check: the calls were found');
        $this->assertSame([], $strays, 'name a colour of layouts/app: --toast-done, --toast-error or --toast-warning');
    }

    public function test_white_words_can_be_read_on_all_three(): void
    {
        $layout = file_get_contents(dirname(__DIR__, 2).'/resources/views/layouts/app.blade.php');

        foreach (['done', 'error', 'warning'] as $state) {
            $this->assertSame(1, preg_match('/--toast-'.$state.': #([0-9a-f]{6});/', $layout, $hex));
            $light = array_sum(array_map(function (string $channel, float $weight) {
                $value = hexdec($channel) / 255;

                return $weight * ($value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4);
            }, str_split($hex[1], 2), [0.2126, 0.7152, 0.0722]));

            $this->assertGreaterThanOrEqual(4.5, 1.05 / ($light + 0.05), $state);
        }
    }
}
