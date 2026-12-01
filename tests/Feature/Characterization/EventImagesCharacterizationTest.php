<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\GalleryImage;
use App\Models\Role;
use App\View\Events\EventImages;
use Tests\TestCase;

/**
 * The pictures that stand for an event, called directly, where the planted breaks of the nets
 * for moving them out of the model found nothing holding them (REFACTOR_PLAN.md P-B). The social
 * image, gallery and image variant tests hold the rest. Built in memory.
 */
class EventImagesCharacterizationTest extends TestCase
{
    private function flyer(bool $animated): Event
    {
        $event = new Event;
        $event->forceFill([
            'flyer_image_url' => 'flyer.gif',
            'image_variants' => ['w480' => 'flyer-480.webp', 'animated' => $animated, 'src' => ['w' => 1000, 'h' => 500]],
        ]);
        $event->setRelation('roles', collect());

        return $event;
    }

    public function test_the_page_shows_an_animated_flyer_as_it_is(): void
    {
        $still = $this->flyer(false);
        $moving = $this->flyer(true);

        $this->assertStringEndsWith('flyer-480.webp', $still->getImageUrl(480));
        $this->assertStringEndsWith('flyer-480.webp', $still->getImageUrl(480, true));
        $this->assertStringEndsWith('flyer-480.webp', $moving->getImageUrl(480), 'a card keeps the still');
        $this->assertSame($moving->flyer_image_url, $moving->getImageUrl(480, true), 'the page shows it moving');
        $this->assertSame($moving->flyer_image_url, $moving->getImageUrl());
    }

    public function test_with_no_flyer_a_schedules_photo_stands_in_at_the_same_width(): void
    {
        $venue = new Role(['type' => 'venue']);
        $venue->forceFill(['type' => 'venue', 'profile_image_url' => 'venue.jpg', 'image_variants' => ['w480' => 'venue-480.webp']]);
        $event = new Event;
        $event->setRelation('roles', collect([$venue]));

        $this->assertStringEndsWith('venue-480.webp', $event->getImageUrl(480));
        $this->assertSame($venue->getProfileImageUrl(null), $event->getImageUrl());
    }

    public function test_a_card_with_no_picture_carries_nulls(): void
    {
        $event = new Event;
        $event->setRelation('roles', collect());

        $this->assertSame([
            'image_url' => null, 'image_thumb_url' => null, 'image_srcset' => null, 'flyer_url' => null,
            'flyer_thumb_url' => null, 'flyer_srcset' => null, 'flyer_width' => null, 'flyer_height' => null,
            'venue_profile_image' => null, 'venue_header_image' => null,
        ], (new EventImages($event))->cardImageFields());
    }

    private function schedule(string $type, ?string $photo, array $attributes = []): Role
    {
        $role = new Role;
        $role->forceFill($attributes + ['type' => $type, 'profile_image_url' => $photo]);
        $role->exists = true;

        return $role;
    }

    public function test_a_performer_without_a_photo_does_not_stand_in_for_the_flyer(): void
    {
        $event = new Event;
        $event->setRelation('roles', collect([$this->schedule('talent', null), $this->schedule('venue', 'venue.jpg')]));

        $this->assertSame($this->schedule('venue', 'venue.jpg')->getProfileImageUrl(null), $event->getImageUrl());
    }

    public function test_the_preview_is_the_gallerys_first_photo_only_where_the_page_leads_with_it(): void
    {
        config(['app.hosted' => false]);
        $photo = new GalleryImage;
        $photo->forceFill(['filename' => 'gallery-1.jpg', 'width' => 800, 'height' => 600]);
        $event = new Event;
        $event->exists = true;
        $event->forceFill(['creator_role_id' => 1]);
        $event->setRelation('creatorRole', $this->schedule('venue', null));
        $event->setRelation('roles', collect([$this->schedule('venue', 'venue.jpg', ['image_variants' => ['src' => ['w' => 300, 'h' => 200]]])]));
        $event->setRelation('galleryImages', collect([$photo]));

        $this->assertSame(['url' => $photo->url(), 'width' => 800, 'height' => 600], (new EventImages($event))->shareImage());
        $venue = ['url' => $event->roles->first()->profile_image_url, 'width' => 300, 'height' => 200];
        $this->assertSame($venue, (new EventImages($event))->shareImage(null, false), 'a compact node: no gallery');

        $event->exists = false;
        $this->assertSame($venue, (new EventImages($event))->shareImage(), 'a gallery the page does not show');

        $event->exists = true;
        $event->setRelation('galleryImages', collect());
        $this->assertSame($venue, (new EventImages($event))->shareImage(), 'no photos: the venue\'s, with its recorded size');
    }

    public function test_the_page_falls_back_to_its_own_schedule_only_with_no_other_photo(): void
    {
        $act = $this->schedule('talent', 'act.jpg');
        $venue = $this->schedule('venue', null);
        $viewer = $this->schedule('curator', 'curator.jpg');
        $event = new Event;

        $event->setRelation('roles', collect([$act, $venue]));
        $this->assertSame([$act], (new EventImages($event))->pagePhotoRoles($viewer)->all());

        $event->setRelation('roles', collect([$venue]));
        $this->assertSame([$viewer], (new EventImages($event))->pagePhotoRoles($viewer)->all());
        $this->assertSame([], (new EventImages($event))->pagePhotoRoles((new Role)->forceFill(['profile_image_url' => 'unsaved.jpg']))->all(), 'an empty model is no schedule');
    }
}
