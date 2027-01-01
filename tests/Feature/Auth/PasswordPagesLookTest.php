<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The pages that ask for a password or a code are drawn as the sign-in page is, not on its old card. */
class PasswordPagesLookTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_page_is_drawn_as_the_sign_in_page_is(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->create(['is_admin' => true]);

        $pages = [
            'reset password' => $this->get('/update-password/a-token?email=somebody@example.test'),
            'two-factor' => $this->withSession(['login.id' => $user->id, 'login.expires' => now()->addMinutes(5)->timestamp])->get(route('two-factor.challenge')),
            'confirm password' => $this->actingAs($user)->get(route('password.confirm')),
            'confirm password for Admin' => $this->actingAs($admin)->get(route('admin.password.confirm.show')),
        ];

        foreach ($pages as $name => $page) {
            $html = $page->assertOk()->getContent();
            $this->assertStringContainsString('class="auth-split-bar"', $html, $name);
            $this->assertStringContainsString('<h1 class="auth-split-title', $html, $name);
            $this->assertStringContainsString('<button type="submit" class="auth-split-go', $html, $name);
            $this->assertStringNotContainsString('auth-card', $html, $name);
        }
    }
}
