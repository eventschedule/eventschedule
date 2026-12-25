<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\View\Schedules\TypedLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The lists of links the schedule form draws (Page content) are the links its hidden fields hold, because the next Save
 * sends those. After a refused save the fields held what was typed and the rows were still the stored links: a link
 * just added was not on the page and was saved all the same, and one just removed was back on it and gone after.
 */
class ScheduleLinksFormTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const STORED = 'https://www.instagram.com/stored';

    private User $owner;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'talent', [
            'social_links' => json_encode([['url' => self::STORED, 'slug' => 'insta']]),
            'youtube_links' => json_encode([['url' => 'https://vimeo.com/1', 'name' => 'Stored video']]),
        ]);
    }

    /** A save the server refuses (the name is missing), and the page it comes back to. */
    private function refused(array $social, array $videos): string
    {
        $edit = route('role.edit', ['subdomain' => $this->role->subdomain]);
        $refused = ['name' => '', 'social_links' => json_encode($social), 'youtube_links' => json_encode($videos)];
        $this->actingAs($this->owner)->from($edit)
            ->put(route('role.update', ['subdomain' => $this->role->subdomain]), $refused + ['email' => $this->role->email, 'timezone' => $this->role->timezone, 'new_subdomain' => $this->role->subdomain])
            ->assertRedirect($edit)->assertSessionHasErrors('name');

        return $this->get($edit)->assertOk()->getContent();
    }

    /** The rows of a list, what its field holds, and which of the two is drawn: the list, or its empty line. */
    private function drawn(string $html, string $tab, string $field): array
    {
        $part = substr($html, (int) strpos($html, '<div id="links-tab-'.$tab.'"'));
        $part = substr($part, 0, (int) strpos($part, 'btn-show-add-link'));
        preg_match_all('/<li [^>]*data-link-url="([^"]*)"/', $part, $rows);
        $this->assertSame(1, preg_match('/id="'.$field.'_data"\s+value="([^"]*)"/', $html, $held));
        $this->assertSame(array_column(json_decode(html_entity_decode($held[1]), true), 'url'), $rows[1], "the rows of {$tab} are what its field holds");
        $hidden = fn (string $class) => (bool) preg_match('/class="'.$class.'[^>]*style="display:none"/', $part);

        return [$rows[1], $hidden('link-list') ? 'empty line' : 'list', $hidden('link-empty-state') ? 'list' : 'empty line'];
    }

    public function test_an_ordinary_load_draws_the_stored_links(): void
    {
        $html = $this->actingAs($this->owner)->get(route('role.edit', ['subdomain' => $this->role->subdomain]))->assertOk()->getContent();

        $this->assertSame([[self::STORED], 'list', 'list'], $this->drawn($html, 'social_links', 'social_links'));
        $this->assertSame([['https://vimeo.com/1'], 'list', 'list'], $this->drawn($html, 'youtube_videos', 'youtube_links'));
        $this->assertStringContainsString('data-link-custom="insta"', $html);
    }

    public function test_after_a_refused_save_the_rows_are_what_the_next_save_sends(): void
    {
        $html = $this->refused(
            [['url' => 'https://x.com/typed', 'slug' => 'Follow Us', 'hidden' => true], ['url' => 'https://promee.example/typed']],
            [['url' => 'https://vimeo.com/2', 'name' => 'Typed video'], ['url' => 'https://vimeo.com/1', 'name' => 'Stored video']],
        );

        $this->assertSame([['https://x.com/typed', 'https://promee.example/typed'], 'list', 'list'], $this->drawn($html, 'social_links', 'social_links'));
        $this->assertSame([['https://vimeo.com/2', 'https://vimeo.com/1'], 'list', 'list'], $this->drawn($html, 'youtube_videos', 'youtube_links'));
        $this->assertStringContainsString('Typed video', $html);

        // The short link beside each, and whether it is kept off the page, are the typed ones too.
        $this->assertStringNotContainsString('data-link-custom="insta"', $html);
        $this->assertSame(1, preg_match('/data-link-url="https:\/\/x\.com\/typed"\s+data-link-custom="follow-us"\s+data-link-auto="twitter"[^>]*data-link-hidden="1"/', $html));
        $this->assertSame(1, preg_match('/data-link-url="https:\/\/promee\.example\/typed"\s+data-link-custom=""\s+data-link-auto="promee"[^>]*data-link-hidden=""/', $html));
        $this->assertStringContainsString('/follow-us</p>', $html);

        // Instagram is asked for again, and X is not.
        $offered = fn (string $platform) => ! preg_match('/data-platform="'.$platform.'"[^>]*\shidden>/', $html);
        $this->assertSame([true, false], [$offered('instagram'), $offered('twitter')]);

        $this->assertSame([self::STORED], array_column(json_decode($this->role->fresh()->social_links, true), 'url'), 'and nothing was saved');
    }

    public function test_links_all_removed_before_a_refused_save_stay_off_the_page(): void
    {
        $html = $this->refused([], []);

        $this->assertSame([[], 'empty line', 'empty line'], $this->drawn($html, 'social_links', 'social_links'));
        $this->assertSame([[], 'empty line', 'empty line'], $this->drawn($html, 'youtube_videos', 'youtube_links'));
        $this->assertSame(1, preg_match('/<p class="social-ask-why" >/', $html), 'and the line saying why the networks are asked for is back');
    }

    public function test_the_first_links_typed_are_drawn_after_a_refused_save(): void
    {
        $this->role->forceFill(['social_links' => null, 'youtube_links' => null])->save();
        $html = $this->refused([['url' => 'https://x.com/typed']], [['url' => 'https://vimeo.com/2', 'name' => 'Typed video']]);

        $this->assertSame([['https://x.com/typed'], 'list', 'list'], $this->drawn($html, 'social_links', 'social_links'));
        $this->assertSame([['https://vimeo.com/2'], 'list', 'list'], $this->drawn($html, 'youtube_videos', 'youtube_links'));
    }

    /** The rest of the page asks the schedule itself, which holds what is saved. */
    public function test_the_schedule_itself_is_left_as_it_was_saved(): void
    {
        request()->setLaravelSession($session = app('session.store'));
        $session->put('_old_input', ['social_links' => '[]']);

        $this->assertSame('[]', TypedLinks::on($this->role)->social_links);
        $this->assertSame([self::STORED], array_column(json_decode($this->role->social_links, true), 'url'));
        $this->assertFalse($this->role->isDirty());
    }
}
