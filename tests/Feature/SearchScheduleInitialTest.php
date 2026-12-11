<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A schedule with no picture is shown in /search by the first letter of its name. It was the first
 * BYTE, so a name in Hebrew (two bytes a letter) drew half a character, a replacement mark.
 */
class SearchScheduleInitialTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_a_schedule_without_a_picture_shows_the_first_letter_of_its_name(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['name' => 'אולם ספרינגפילד']);
        $this->createEvent($role, ['name' => 'ערב שירה']);

        $content = $this->get('/search?q='.urlencode('ספרינגפילד'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/class="es-look-avatar[^"]*"[^>]*>\s*א\s*<\/div>/u', $content);
        $this->assertTrue(mb_check_encoding($content, 'UTF-8'), 'the page is whole UTF-8');
    }
}
