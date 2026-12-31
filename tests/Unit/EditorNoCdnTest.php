<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * No text editor of ours makes a visitor's browser fetch from a CDN.
 *
 * Left alone, EasyMDE adds Font Awesome's stylesheet from bootstrapcdn.com and reads a spelling
 * dictionary from jsdelivr.net, on every page with an editor. Nothing in our code names either
 * address, so only the two options that turn them off can be looked for.
 */
class EditorNoCdnTest extends TestCase
{
    public function test_every_editor_is_made_with_the_options_that_keep_it_on_this_server(): void
    {
        $scripts = dirname(__DIR__, 2).'/resources/js';
        $made = 0;

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($scripts, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $source = file_get_contents($file->getPathname());
            foreach (array_slice(explode('new EasyMDE({', $source), 1) as $options) {
                $made++;
                $options = substr($options, 0, strpos($options, '});'));
                $where = substr($file->getPathname(), strlen($scripts) + 1);
                $this->assertStringContainsString('...EDITOR_OFFLINE', $options, $where);
                $this->assertDoesNotMatchRegularExpression('/^\s*(spellChecker|autoDownloadFontAwesome):/m', $options, $where.' sets it again');
            }
            $this->assertSame(substr_count($source, 'new EasyMDE('), substr_count($source, 'new EasyMDE({'), $file->getFilename());
        }

        $this->assertGreaterThanOrEqual(3, $made);

        $helpers = file_get_contents($scripts.'/editor-helpers.js');
        $this->assertSame(1, preg_match('/export const EDITOR_OFFLINE = \{(.*?)\};/s', $helpers, $offline));
        $this->assertStringContainsString('autoDownloadFontAwesome: false', $offline[1]);
        $this->assertStringContainsString('spellChecker: false', $offline[1]);
    }

    /** The icon font is not missed: no button of the toolbar is an icon. */
    public function test_the_toolbar_is_drawn_in_words_and_letters(): void
    {
        $helpers = file_get_contents(dirname(__DIR__, 2).'/resources/js/editor-helpers.js');

        $this->assertDoesNotMatchRegularExpression("/[\s\"']fa fa-/", $helpers);
        $this->assertStringContainsString("className: ('editor-button-text es-tool '", $helpers);
    }
}
