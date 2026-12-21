<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the schedule form draws for gift cards (Tickets > Gift cards): the switch, the settings under it
 * (folded away while it is off), the amounts list with its + Add amount, and the purchase link with its
 * Copy (only where gift cards can be sold); each as stored, and as the page posted it after a save the
 * server refused for another field. The page's script is driven in a browser by
 * tests/Browser/ScheduleGiftCardsJourneyTest.
 */
class ScheduleGiftCardsFormTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private function venue(array $attrs = []): Role
    {
        $this->owner = $this->createOwner();

        return $this->createRole($this->owner, 'venue', array_merge([
            'gift_cards_enabled' => true, 'gift_card_amounts' => [25, 50], 'gift_card_payment_method' => 'cash',
            'email_settings' => ['host' => 'smtp.test', 'username' => 'u', 'password' => 'p', 'port' => 587, 'from_address' => 'sched@gmail.com', 'from_name' => 'Sched'],
        ], $attrs));
    }

    private function page(Role $role, array $old = []): string
    {
        return $this->actingAs($this->owner)->withSession($old ? ['_old_input' => $old] : [])
            ->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
    }

    /** The switch, the settings' fold, the amounts, the add button and the purchase link as drawn. */
    private function drawn(string $html): array
    {
        preg_match('/<input type="checkbox"[^>]*name="gift_cards_enabled"[^>]*>|<input type="checkbox"[^>]*id="gift_cards_enabled"[^>]*>/', $html, $switch);
        preg_match('/<div id="gift-card-details"(\s+hidden)?\s*>/', $html, $details);
        preg_match('/<div id="gift-card-amounts-items" class="space-y-2">(.*?)<\/div>\s*<button type="button" id="add-gift-card-amount"/s', $html, $list);
        preg_match_all('/<div class="flex items-center gap-2" data-gift-card-amount-row>\s*<input type="number" name="gift_card_amounts\[\]" value="([^"]*)" min="0.01" step="0.01"/', $list[1] ?? '', $amounts);
        preg_match('/<input type="text" readonly id="gift-card-purchase-url"\s+value="([^"]*)"/', $html, $url);

        return [
            'on' => isset($switch[0]) && str_contains($switch[0], ' checked'),
            'details' => isset($details[0]) ? (($details[1] ?? '') === '' ? 'shown' : 'hidden') : 'none',
            'amounts' => $amounts[1],
            'removes' => substr_count($list[1] ?? '', 'data-remove-gift-card-amount'),
            'add' => str_contains($html, 'id="add-gift-card-amount"'),
            'url' => $url[1] ?? null,
            'copy' => str_contains($html, 'id="copy-gift-card-url"'),
        ];
    }

    public function test_gift_cards_are_drawn_as_stored(): void
    {
        $role = $this->venue();
        $this->assertSame([
            'on' => true, 'details' => 'shown', 'amounts' => ['25', '50'], 'removes' => 2, 'add' => true,
            'url' => route('gift_card.purchase', ['subdomain' => $role->subdomain]), 'copy' => true,
        ], $this->drawn($this->page($role)));
    }

    public function test_off_or_with_nothing_to_sell_there_is_no_link_to_copy(): void
    {
        // Off: the settings folded away, still drawn; nothing to sell, so no link.
        $role = $this->venue(['gift_cards_enabled' => false]);
        $this->assertSame([
            'on' => false, 'details' => 'hidden', 'amounts' => ['25', '50'], 'removes' => 2, 'add' => true, 'url' => null, 'copy' => false,
        ], $this->drawn($this->page($role)));

        // On with no amounts: an empty list, still something to add to; nothing to sell.
        $role = $this->venue(['gift_card_amounts' => []]);
        $this->assertSame([
            'on' => true, 'details' => 'shown', 'amounts' => [], 'removes' => 0, 'add' => true, 'url' => null, 'copy' => false,
        ], $this->drawn($this->page($role)));

        // On hosted with no mail server of its own: nothing to sell either.
        $role = $this->venue(['email_settings' => null]);
        $drawn = $this->drawn($this->page($role));
        $this->assertSame(config('app.hosted') ? [null, false] : [route('gift_card.purchase', ['subdomain' => $role->subdomain]), true], [$drawn['url'], $drawn['copy']]);
    }

    public function test_a_refused_save_draws_them_as_posted(): void
    {
        $role = $this->venue();

        // Turned off, an amount taken off and one added: as posted.
        $this->assertSame([
            'on' => false, 'details' => 'hidden', 'amounts' => ['50', '75', ''], 'removes' => 3, 'add' => true,
            'url' => route('gift_card.purchase', ['subdomain' => $role->subdomain]), 'copy' => true,
        ], $this->drawn($this->page($role, ['gift_cards_enabled' => '0', 'gift_card_amounts_submitted' => '1', 'gift_card_amounts' => ['50', '75', '']])));

        // Turned on from off: the settings shown.
        $off = $this->venue(['gift_cards_enabled' => false]);
        $drawn = $this->drawn($this->page($off, ['gift_cards_enabled' => '1']));
        $this->assertSame([true, 'shown', ['25', '50']], [$drawn['on'], $drawn['details'], $drawn['amounts']]);
    }

    public function test_a_new_schedule_draws_no_gift_cards(): void
    {
        $this->owner = $this->createOwner();
        $html = $this->actingAs($this->owner)->get(route('new', ['type' => 'venue']))->assertOk()->getContent();
        $this->assertSame(['on' => false, 'details' => 'none', 'amounts' => [], 'removes' => 0, 'add' => false, 'url' => null, 'copy' => false], $this->drawn($html));
    }
}
