<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * An empty preview is src="", which asks for nothing. src="#" is the address of the page: the browser
 * asks for the whole form again as a picture, on the person's session, and while that is under way a
 * page the form is sent back to waits for it and is then asked for twice, the second time without its
 * message or what was typed.
 */
class PictureOfThePageItselfTest extends TestCase
{
    public function test_no_picture_or_frame_points_at_the_page_it_is_on(): void
    {
        $found = [];
        $root = dirname(__DIR__, 2);

        foreach (Finder::create()->files()->in([$root.'/resources/views', $root.'/resources/js'])->name(['*.php', '*.js', '*.vue']) as $file) {
            foreach (explode("\n", $file->getContents()) as $i => $line) {
                if (preg_match('/\bsrc\s*=\s*(["\'])#\1|setAttribute\(\s*(["\'])src\2\s*,\s*(["\'])#\3/', $line)) {
                    $found[] = $file->getRelativePathname().':'.($i + 1);
                }
            }
        }

        $this->assertSame([], $found, 'Use src="" for a picture there is none of yet.');
    }
}
