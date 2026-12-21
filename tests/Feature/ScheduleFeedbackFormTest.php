<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The Feedback row of the schedule form (Engagement): what goes with the switch (the delay, Show publicly and
 * the test button) is drawn when the switch is drawn on, and only then, after a save the server refused too.
 */
class ScheduleFeedbackFormTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const WRAPPERS = ['feedback-delay-wrapper', 'feedback-public-wrapper', 'feedback-test-wrapper'];

    private function page(User $owner, Role $role, array $old = []): string
    {
        $request = $this->actingAs($owner);
        if ($old) {
            $request = $request->withSession(['_old_input' => $old, 'errors' => (new ViewErrorBag)->put('default', new MessageBag(['subdomain' => ['taken']]))]);
        }

        return $request->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
    }

    private function assertRow(string $html, bool $on): void
    {
        $this->assertSame(1, preg_match('/<input type="checkbox"[^>]*name="feedback_enabled"[^>]*>/', $html, $switch), 'the switch');
        $this->assertDoesNotMatchRegularExpression('/\sdisabled\b/', $switch[0], 'the switch can be used');
        $this->assertSame($on, (bool) preg_match('/\schecked\b/', $switch[0]), 'the switch');
        foreach (self::WRAPPERS as $id) {
            $this->assertSame(1, preg_match('/<div class="mb-6" id="'.$id.'" style="([^"]*)"/', $html, $style), $id);
            $this->assertSame($on, ! str_contains($style[1], 'display: none'), $id.' goes with the switch');
        }
    }

    public static function saves(): array
    {
        return [
            'off, opened' => [false, null],
            'on, opened' => [true, null],
            'turned on, refused' => [false, '1'],
            'turned off, refused' => [true, '0'],
        ];
    }

    #[DataProvider('saves')]
    public function test_what_goes_with_the_switch_is_drawn_as_the_switch_is(bool $stored, ?string $typed): void
    {
        $owner = $this->createOwner();
        // On hosted the row is locked until the schedule has email settings of its own.
        $role = $this->createRole($owner, 'venue', [
            'feedback_enabled' => $stored,
            'email_settings' => ['host' => 'smtp.test', 'username' => 'u', 'password' => 'p', 'port' => 587, 'from_address' => 'sched@example.com', 'from_name' => 'Sched'],
        ]);

        $html = $this->page($owner, $role, $typed === null ? [] : ['feedback_enabled' => $typed]);

        $this->assertRow($html, $typed === null ? $stored : $typed === '1');
    }
}
