<?php

namespace Tests\Feature\Characterization;

use App\Models\GalleryImage;
use App\Models\Role;
use App\View\Schedules\ScheduleImages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins the pictures a schedule's pages show, ahead of the move of Role's image group
 * (REFACTOR_PLAN.md P-B group I): the profile photo at a width (a derivative only when one is asked
 * for and recorded for the photo it has now), the header and the background (no picture when nothing
 * was uploaded, never an empty address), the header's size, and the picture a link preview shows
 * (the 200px floor, which sizes it carries, the gallery's order and plan gate, and what is left when
 * every picture is too small). The existing image tests hold the rest.
 */
class ScheduleImagesCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function schedule(array $attrs = []): Role
    {
        return $this->createRole($this->createOwner(), 'venue', $attrs);
    }

    private function photo(Role $role, string $filename, ?int $width, ?int $height, int $sortOrder = 0): GalleryImage
    {
        return GalleryImage::create([
            'role_id' => $role->id,
            'user_id' => $role->user_id,
            'filename' => $filename,
            'width' => $width,
            'height' => $height,
            'sort_order' => $sortOrder,
        ]);
    }

    public function test_the_profile_photo_is_a_derivative_only_when_a_width_is_asked_and_recorded(): void
    {
        $role = $this->schedule([
            'profile_image_url' => 'profile_abc.png',
            'image_variants' => ['w480' => 'profile_abc_w480.webp', 'w960' => 'profile_abc_w960.webp'],
        ]);

        $this->assertSame(url('/storage/profile_abc_w960.webp'), $role->getProfileImageUrl(960));
        $this->assertSame(url('/storage/profile_abc_w480.webp'), $role->getProfileImageUrl(480));
        $this->assertSame(url('/storage/profile_abc.png'), $role->getProfileImageUrl(), 'No width is the original');
        $this->assertSame(url('/storage/profile_abc.png'), $role->getProfileImageUrl(160), 'A width with no derivative is the original');

        // Derivatives recorded for a photo that is gone are not offered.
        $gone = $this->schedule(['profile_image_url' => null, 'image_variants' => ['w480' => 'profile_old_w480.webp']]);
        $this->assertSame('', $gone->getProfileImageUrl(480));
        $this->assertSame('', $gone->getProfileImageUrl());
    }

    public function test_a_header_or_background_with_nothing_uploaded_is_no_picture(): void
    {
        $header = $this->schedule(['header_image' => '', 'header_image_url' => null]);
        $this->assertNull($header->headerImageUrl());
        $this->assertNull($header->headerImageUrl(960));
        $this->assertNull((new ScheduleImages($header))->headerImageDimensions());

        $gradient = $this->schedule(['header_image' => 'gradient', 'header_image_url' => 'header_abc.png']);
        $this->assertNull($gradient->headerImageUrl(960));
        $this->assertNull((new ScheduleImages($gradient))->headerImageDimensions(), 'A keyword names no picture, so no size');

        $background = $this->schedule(['background' => 'image', 'background_image' => '', 'background_image_url' => null]);
        $this->assertNull((new ScheduleImages($background))->backgroundImageUrl());
        $this->assertNull((new ScheduleImages($background))->backgroundImageUrl(960));
    }

    public function test_an_uploaded_background_is_its_derivative_at_a_width_else_the_original(): void
    {
        $role = $this->schedule([
            'background' => 'image',
            'background_image' => '',
            'background_image_url' => 'background_abc.png',
            'background_image_variants' => ['w960' => 'background_abc_w960.webp', 'src' => ['w' => 3000, 'h' => 2000]],
        ]);

        $this->assertSame(url('/storage/background_abc_w960.webp'), (new ScheduleImages($role))->backgroundImageUrl(960, pageWidth: true));
        $this->assertSame(url('/storage/background_abc.png'), (new ScheduleImages($role))->backgroundImageUrl(1920), 'A width with no derivative is the original');
        $this->assertSame(url('/storage/background_abc.png'), (new ScheduleImages($role))->backgroundImageUrl());
    }

    public function test_the_header_size_is_fixed_for_a_built_in_one_and_recorded_for_an_upload(): void
    {
        $builtIn = $this->schedule([
            'header_image' => 'Arena',
            'header_image_url' => 'header_old.png',
            'header_image_variants' => ['src' => ['w' => 975, 'h' => 180]],
        ]);
        $this->assertSame([1536, 768], (new ScheduleImages($builtIn))->headerImageDimensions());

        $upload = $this->schedule([
            'header_image' => '',
            'header_image_url' => 'header_abc.png',
            'header_image_variants' => ['src' => ['w' => 2400, 'h' => 1200]],
        ]);
        $this->assertSame([2400, 1200], (new ScheduleImages($upload))->headerImageDimensions());

        $unknown = $this->schedule(['header_image' => '', 'header_image_url' => 'header_abc.png']);
        $this->assertNull((new ScheduleImages($unknown))->headerImageDimensions(), 'An upload whose size nobody recorded');
    }

    public function test_the_preview_floor_is_200_pixels_on_the_shorter_side(): void
    {
        $atFloor = $this->schedule([
            'profile_image_url' => 'profile_abc.png',
            'header_image' => '',
            'header_image_url' => 'header_abc.png',
            'header_image_variants' => ['src' => ['w' => 1200, 'h' => 200]],
        ]);
        $this->assertSame(['url' => url('/storage/header_abc.png'), 'width' => 1200, 'height' => 200], (new ScheduleImages($atFloor))->shareImage());

        $under = $this->schedule([
            'profile_image_url' => 'profile_abc.png',
            'image_variants' => ['src' => ['w' => 600, 'h' => 600]],
            'header_image' => '',
            'header_image_url' => 'header_abc.png',
            'header_image_variants' => ['src' => ['w' => 1200, 'h' => 150]],
        ]);
        $this->assertSame(['url' => url('/storage/profile_abc.png'), 'width' => 600, 'height' => 600], (new ScheduleImages($under))->shareImage());
    }

    public function test_the_preview_carries_the_size_recorded_for_the_picture_it_chose(): void
    {
        $background = $this->schedule([
            'background' => 'image',
            'background_image' => '',
            'background_image_url' => 'background_abc.png',
            'background_image_variants' => ['src' => ['w' => 1600, 'h' => 900]],
        ]);
        $this->assertSame(['url' => url('/storage/background_abc.png'), 'width' => 1600, 'height' => 900], (new ScheduleImages($background))->shareImage());

        $gallery = $this->schedule([
            'header_image' => '',
            'header_image_url' => 'header_abc.png',
            'header_image_variants' => ['src' => ['w' => 975, 'h' => 180]],
        ]);
        $photo = $this->photo($gallery, 'gallery_stage.jpg', 1200, 800);
        $this->assertSame(['url' => $photo->url(), 'width' => 1200, 'height' => 800], (new ScheduleImages($gallery))->shareImage());

        // A gallery photo with only one side recorded carries no size, as one never measured.
        $half = $this->schedule([
            'header_image' => '',
            'header_image_url' => 'header_abc.png',
            'header_image_variants' => ['src' => ['w' => 975, 'h' => 180]],
        ]);
        $halfPhoto = $this->photo($half, 'gallery_half.jpg', 1200, null);
        $this->assertSame(['url' => $halfPhoto->url()], (new ScheduleImages($half))->shareImage());
    }

    public function test_the_gallery_offers_its_first_photo_and_only_where_the_page_shows_it(): void
    {
        $role = $this->schedule([
            'profile_image_url' => 'profile_abc.png',
            'header_image' => '',
            'header_image_url' => 'header_abc.png',
            'header_image_variants' => ['src' => ['w' => 975, 'h' => 180]],
        ]);
        $first = $this->photo($role, 'gallery_first.jpg', 1200, 800, 0);
        $this->photo($role, 'gallery_second.jpg', 1200, 800, 1);
        $this->assertSame($first->url(), (new ScheduleImages($role->fresh()))->shareImage()['url']);

        $free = $this->createFreeRole(null, 'venue', [
            'profile_image_url' => 'profile_free.png',
            'header_image' => '',
            'header_image_url' => 'header_free.png',
            'header_image_variants' => ['src' => ['w' => 975, 'h' => 180]],
        ]);
        $this->photo($free, 'gallery_free.jpg', 1200, 800);
        $this->assertSame(url('/storage/profile_free.png'), (new ScheduleImages($free->fresh()))->shareImage()['url'], 'No gallery on a plan without one');
    }

    public function test_the_gallery_is_not_asked_for_when_the_header_will_do(): void
    {
        $role = $this->schedule([
            'header_image' => '',
            'header_image_url' => 'header_abc.png',
            'header_image_variants' => ['src' => ['w' => 2400, 'h' => 1200]],
        ]);
        $this->photo($role, 'gallery_stage.jpg', 1200, 800);
        $role = $role->fresh();

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });

        $this->assertSame(url('/storage/header_abc.png'), (new ScheduleImages($role))->shareImage()['url']);
        $this->assertSame([], array_values(array_filter($queries, fn ($sql) => str_contains($sql, 'gallery_images'))));
    }

    public function test_a_background_upload_the_page_no_longer_shows_is_never_the_preview(): void
    {
        // Uploaded while the background was an image, then the owner switched to a solid colour.
        $role = $this->schedule([
            'background' => 'solid',
            'background_image' => '',
            'background_image_url' => 'background_old.png',
            'background_image_variants' => ['src' => ['w' => 1600, 'h' => 900]],
        ]);

        $this->assertNull((new ScheduleImages($role))->shareImage());
    }

    public function test_when_every_picture_is_too_small_the_first_is_kept(): void
    {
        $role = $this->schedule([
            'profile_image_url' => 'profile_abc.png',
            'image_variants' => ['src' => ['w' => 120, 'h' => 120]],
            'header_image' => '',
            'header_image_url' => 'header_abc.png',
            'header_image_variants' => ['src' => ['w' => 975, 'h' => 180]],
        ]);

        $this->assertSame(['url' => url('/storage/header_abc.png'), 'width' => 975, 'height' => 180], (new ScheduleImages($role))->shareImage());
    }
}
