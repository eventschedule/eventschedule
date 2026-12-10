<?php

namespace Tests\Feature;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * The event agenda maker's logic modules, run in Node from the files the browser loads:
 * paste to import (parse.js), share links (share.js), starter templates (templates.js), QR codes
 * (qr.js), "in your time" (timezone.js), "now and next" (nownext.js), typed times and lengths
 * (entry.js), recent agendas (recent.js) and the copy for a website (embed.js), all under
 * resources/js/agenda-maker/.
 *
 * Each module has a driver under tests/fixtures/agenda-maker/ that asserts with node:assert and
 * prints "ok". Not skipped when node is missing, for the reason EventAgendaMakerPageTest gives.
 */
class EventAgendaMakerModulesTest extends TestCase
{
    private function node(string $driver, string $input = '', array $env = []): void
    {
        $process = new Process(
            ['node', base_path("tests/fixtures/agenda-maker/{$driver}.mjs"), resource_path('js/agenda-maker')],
            null,
            $env,
            $input,
            60
        );
        $process->run();

        $this->assertTrue(
            $process->isSuccessful(),
            "The {$driver} module failed in Node. If node is missing, install it.\n".$process->getErrorOutput().$process->getOutput()
        );
        $this->assertSame('ok', trim($process->getOutput()));
    }

    public function test_pasted_text_becomes_agenda_items(): void
    {
        $this->node('parse');
    }

    public function test_times_and_lengths_are_read_the_way_people_type_them(): void
    {
        $this->node('entry');
    }

    public function test_recent_agendas_are_kept_checked_and_capped(): void
    {
        $this->node('recent');
    }

    public function test_the_website_copy_escapes_what_was_typed_and_an_online_event_carries_its_zone(): void
    {
        $this->node('embed');
    }

    public function test_a_share_link_round_trips_and_refuses_a_crafted_one(): void
    {
        $this->node('share');
    }

    public function test_every_starter_template_is_a_working_agenda(): void
    {
        $this->node('templates');
    }

    public function test_in_your_time_handles_midnight_and_daylight_saving(): void
    {
        $this->node('timezone');
    }

    public function test_now_and_next_reads_the_agenda_at_a_moment(): void
    {
        $this->node('nownext', '', ['TZ' => 'America/New_York']);
    }

    /**
     * Every code is compared module for module with BaconQrCode's (a ZXing port the app already
     * uses for tickets), from version 1 to 40, then read back from the SVG by an independent
     * reader in the driver.
     */
    public function test_qr_codes_match_a_reference_encoder_and_read_back(): void
    {
        $texts = [
            'a',
            'https://eventschedule.com',
            'https://eventschedule.com/event-agenda-maker',
            'שלום עולם 09:00',
            'Journée émoji 🎉',
        ];
        $pattern = 'abcdefghijklmnopqrstuvwxyz0123456789-_';
        foreach ([20, 40, 60, 80, 100, 120, 140, 160, 175, 200, 213, 300, 500, 700, 1000, 1500, 2000, 2331] as $length) {
            $text = 'https://eventschedule.com/event-agenda-maker#a=';
            for ($i = 0; strlen($text) < $length; $i++) {
                $text .= $pattern[($i * 7 + $length) % strlen($pattern)];
            }
            $texts[] = substr($text, 0, $length);
        }

        $references = array_map(function (string $text) {
            $code = Encoder::encode($text, ErrorCorrectionLevel::M(), 'UTF-8', null, false);
            $matrix = $code->getMatrix();
            $rows = [];
            for ($y = 0; $y < $matrix->getHeight(); $y++) {
                $row = '';
                for ($x = 0; $x < $matrix->getWidth(); $x++) {
                    $row .= $matrix->get($x, $y);
                }
                $rows[] = $row;
            }
            $version = $code->getVersion();
            $blocks = $version->getEcBlocksForLevel(ErrorCorrectionLevel::M());

            return [
                'text' => $text,
                'version' => $version->getVersionNumber(),
                'mask' => $code->getMaskPattern(),
                'rows' => $rows,
                'ecPerBlock' => $blocks->getEcCodewordsPerBlock(),
                'blocks' => array_map(fn ($b) => [$b->getCount(), $b->getDataCodewords()], $blocks->getEcBlocks()),
                'align' => $version->getAlignmentPatternCenters(),
            ];
        }, $texts);

        $this->assertSame(range(1, 10), array_values(array_intersect(range(1, 10), array_column($references, 'version'))));
        $this->assertContains(40, array_column($references, 'version'));

        $this->node('qr', json_encode($references));
    }
}
