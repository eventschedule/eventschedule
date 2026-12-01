<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A flyer the import could not move into storage/app/temp is answered with the import's own error.
 *
 * EventParser::parseEvent() moves a real upload with move_uploaded_file(). When that fails (the disk
 * is full, storage/app/temp is not writable), the branch cleared the filename and went on to
 * getimagesize() and unlink() with it: getimagesize('') throws a ValueError, which is no
 * \Exception, so the controllers' own catch never saw it and the parse answered an unhandled 500
 * instead of its message. A test's upload is never an HTTP upload, so move_uploaded_file() refuses
 * it here exactly as it does on a full disk.
 */
class EventParseUnstoredUploadTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_the_import_answers_its_own_error_when_the_flyer_cannot_be_stored(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');

        $response = $this->actingAs($owner)->post(route('event.parse', ['subdomain' => $role->subdomain]), [
            'event_details' => 'Jazz night on Friday',
            'details_image' => UploadedFile::fake()->image('flyer.png', 40, 40),
        ], ['Accept' => 'application/json']);

        $response->assertStatus(500);
        $this->assertSame(['error' => __('messages.event_parsing_failed')], $response->json());
    }

    public function test_the_guest_form_answers_its_own_error_when_the_flyer_cannot_be_stored(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['accept_requests' => true]);

        $response = $this->post(route('event.guest_parse', ['subdomain' => $role->subdomain]), [
            'event_details' => 'Jazz night on Friday',
            'details_image' => UploadedFile::fake()->image('flyer.png', 40, 40),
        ], ['Accept' => 'application/json']);

        $response->assertStatus(500);
        $this->assertSame(['error' => __('messages.event_parsing_failed')], $response->json());
    }
}
