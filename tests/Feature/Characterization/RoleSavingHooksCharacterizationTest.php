<?php

namespace Tests\Feature\Characterization;

use App\Models\Role;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Role registers three `saving` hooks: the normalising and geocode one, the federation check and
 * the image-variant reset. The last one returns early for a schedule being created. These tests
 * pin that all three run, together, on a create and on an update, ahead of P16 (REFACTOR_PLAN.md
 * rule 5(f)), which moves them into RoleObserver::saving(). Put the three bodies in one method with
 * the image step first and a new schedule skips the other two; drop or fold one and its assertions
 * fail.
 */
class RoleSavingHooksCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_a_new_schedule_runs_all_three_saving_steps(): void
    {
        // The image job the created and updated hooks queue would rewrite the variants column.
        Queue::fake();
        Setting::set('federation_enabled', '1');
        $owner = $this->createOwner();

        $role = $this->createRole($owner, 'venue', [
            'name' => '',
            'address1' => '12 Market Street',
            'city' => 'Springfield',
            'email' => 'Front.Desk@GMAIL.com',
            'description' => 'Doors at **eight**',
            // On the nexus no schedule may join a network: the federation step reverts it.
            'federation_enabled' => true,
            // A new schedule keeps what it was created with: the image step returns early.
            'header_image_url' => 'header_new.png',
            'header_image_variants' => ['w960' => 'header_new_w960.webp'],
        ]);

        $this->assertSame('front.desk@gmail.com', $role->email);
        $this->assertSame('12 Market Street', $role->name);
        $this->assertNotNull($role->name_normalized);
        $this->assertNotNull($role->city_normalized);
        $this->assertStringContainsString('<strong>eight</strong>', $role->description_html);
        $this->assertFalse((bool) $role->federation_enabled);
        $this->assertSame(['w960' => 'header_new_w960.webp'], $role->header_image_variants);
    }

    public function test_an_existing_schedule_runs_all_three_saving_steps(): void
    {
        // The image job the created and updated hooks queue would rewrite the variants column.
        Queue::fake();
        Setting::set('federation_enabled', '1');
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue', [
            'name' => 'Blue Room',
            'header_image_url' => 'header_old.png',
        ]);
        $role->forceFill(['header_image_variants' => ['w960' => 'header_old_w960.webp']])->saveQuietly();

        $role = Role::find($role->id);
        $role->email = 'Bookings@GMAIL.com';
        $role->city = 'Shelbyville';
        $role->federation_enabled = true;
        $role->header_image_url = 'header_new.png';
        $role->save();

        $fresh = $role->fresh();
        $this->assertSame('bookings@gmail.com', $fresh->email);
        $this->assertNotNull($fresh->city_normalized);
        $this->assertFalse((bool) $fresh->federation_enabled);
        $this->assertNull($fresh->header_image_variants);
        $this->assertSame('header_new.png', $fresh->getRawOriginal('header_image_url'));
    }
}
