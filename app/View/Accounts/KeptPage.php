<?php

namespace App\View\Accounts;

use App\Models\Role;
use App\Services\Events\FlyerPage;
use App\Services\GuestPages\Aurora;
use App\Services\GuestPages\LightsDesign;
use App\Services\Schedules\Subdomains;
use App\View\Marketing\HomePage;
use Illuminate\Support\Str;

/**
 * The page somebody made on the homepage, as the sign-up page shows it back to them above the form
 * (auth/register): its address, in the light they left it in. Without it the page they had just
 * made was nowhere to be seen at the moment they were asked for an account.
 */
final class KeptPage
{
    /**
     * @param  mixed  $slug  the address their name made (session signup_schedule_name)
     * @param  mixed  $look  the palette beside it (session signup_schedule_look)
     * @param  array|null  $page  the page of a flyer dropped there (FlyerPage::find())
     * @return array{title: string, domain: string, lights: list<string>, flyer: bool}|null null for whoever made none
     */
    public static function of(mixed $slug, mixed $look, ?array $page): ?array
    {
        $slug = $page ? FlyerPage::slug($page) : $slug;

        if (! $page && (! is_string($slug) || $slug === '')) {
            return null;
        }

        // Only an address they can have is shown: not one no schedule is given, nor one that is taken.
        $free = $slug && Subdomains::isCleanSubdomain($slug) && ! Role::where('subdomain', $slug)->exists();

        return [
            'title' => $free ? $slug : ($page['name'] ?? Str::headline($slug)),
            'domain' => $free ? HomePage::suffix() : '',
            'lights' => ($page['colors'] ?? []) ?: LightsDesign::palette(Aurora::isLook($look) ? $look : 'glacier'),
            'flyer' => $page !== null,
        ];
    }
}
