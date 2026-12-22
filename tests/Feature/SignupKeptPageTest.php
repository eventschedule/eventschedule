<?php

namespace Tests\Feature;

use App\Services\Events\ToolHandoff;
use App\Services\GuestPages\LightsDesign;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/** The page somebody made on the homepage is shown back to them where they are asked for an account. */
class SignupKeptPageTest extends TestCase
{
    use CreatesScheduleData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.hosted' => true]);
    }

    public function test_a_page_made_on_the_homepage_is_shown_above_the_form(): void
    {
        $html = $this->get(route('sign_up', ['schedule' => 'blue-room', 'look' => 'ember', 'design' => 'lights']))->assertOk()
            ->assertSee(__('messages.signup_page_heading'))
            ->assertSee(__('messages.signup_page_subheading'))
            ->getContent();

        $this->assertMatchesRegularExpression('/data-kept-page><bdi[^>]*>blue-room</', $html);
        $this->assertStringContainsString(LightsDesign::palette('ember')[0], $html);
        // Going back from the code step puts this heading back, not the ordinary one.
        $this->assertStringContainsString('data-first="'.e(__('messages.signup_page_heading')).'"', $html);
    }

    /** No name, or a name from anywhere but the homepage: the page as it always was. */
    public function test_anybody_else_sees_the_ordinary_page(): void
    {
        foreach ([[], ['design' => 'lights'], ['schedule' => 'blue-room'], ['schedule' => '<b>x</b>', 'design' => 'lights']] as $query) {
            $this->flushSession();
            $this->get(route('sign_up', $query))->assertOk()
                ->assertDontSee('data-kept-page', false)
                ->assertSee(__('messages.signup_heading'))
                ->assertDontSee(__('messages.signup_page_heading'));
        }
    }

    public function test_a_flyers_page_is_shown_in_the_flyers_own_colours(): void
    {
        $page = ['name' => 'Harbor "Soul" Nights', 'about' => '', 'design' => 'lights', 'style' => null, 'colors' => ['#e5572e', '#f6ca37', '#24f0ed']];
        $token = ToolHandoff::put('flyer', ['title' => 'Harbor Soul Night', 'page' => $page]);

        $this->get(route('sign_up', ['flyer' => $token, 'design' => 'lights']))->assertOk()
            ->assertSee('harbor-soul-nights')
            ->assertSee('#e5572e', false)
            ->assertSee(__('messages.signup_page_flyer_note'))
            ->assertDontSee(__('messages.flyer_signup_note'));

        // Letters that make no address: the name itself.
        $token = ToolHandoff::put('flyer', ['title' => 'ערב', 'page' => ['name' => '★ <★>'] + $page]);
        $this->flushSession();
        $this->get(route('sign_up', ['flyer' => $token, 'design' => 'lights']))->assertOk()
            ->assertSee('★ &lt;★&gt;', false)
            ->assertDontSee('★ <★>', false);
    }

    /** An address somebody has, or that no schedule is given, is not promised: their name stands there alone. */
    public function test_an_address_they_cannot_have_is_not_shown(): void
    {
        $this->createRole($this->createOwner(), 'venue', ['subdomain' => 'blue-room']);

        foreach (['blue-room' => 'Blue Room', 'login' => 'Login'] as $slug => $name) {
            $this->flushSession();
            $html = $this->get(route('sign_up', ['schedule' => $slug, 'design' => 'lights']))->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/data-kept-page><bdi[^>]*>'.$name.'<\/bdi><\/p>/', $html);
        }
    }
}
