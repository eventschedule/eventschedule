<?php

namespace App\View\Schedules;

use App\Models\AuroraSetting;
use App\Models\GuestPageSetting;
use App\Models\Role;
use App\Models\User;
use App\Services\Events\FlyerPage;
use App\Services\GuestPages\Aurora;
use App\Utils\ColorUtils;
use Illuminate\Support\Str;

/**
 * The new-schedule page (role/create): the schedule the form starts from, and what the page draws
 * it with. A page view-model of RoleController::create(), which records the funnel stamps and
 * drops a claimed name that no longer applies before it asks for this.
 */
final class NewSchedulePage
{
    /**
     * @param  mixed  $type  the address's schedule type (talent, venue or curator)
     * @param  bool  $firstSchedule  the person owns no schedule yet
     * @param  mixed  $signupScheduleName  the name typed into the homepage's box, carried through
     *                                     sign-up (session signup_schedule_name); null when there is none
     * @param  mixed  $signupLook  the Aurora palette picked beside that box (session signup_schedule_look)
     * @param  mixed  $signupDesign  the design that page was drawn in (session signup_schedule_design)
     * @param  mixed  $signupStyle  its page style, when the homepage was light (session signup_schedule_style)
     * @param  array|null  $flyerPage  the page made from a flyer dropped there (FlyerPage::find()): its
     *                                 name and the flyer's colours, which win over the two above
     */
    public function load(User $user, $type, bool $firstSchedule, $signupScheduleName, mixed $signupLook = null, mixed $signupDesign = null, mixed $signupStyle = null, ?array $flyerPage = null): array
    {
        $role = new Role;
        $role->type = $type;
        $role->require_account = $type === 'curator';
        // Match the roles.event_layout column default. Without this the form's radio falls back to
        // eventLayout()'s null default of 'calendar' and store()'s fill() persists that, so no
        // schedule created through the UI ever got the list layout the column default asks for.
        // Set here rather than in eventLayout(), whose fallback also serves existing rows.
        $role->event_layout = 'list';
        // Match the roles.announce_new_events column default, for exactly the reason above.
        // The Notifications tab is not gated on $role->exists, so its <x-toggle> renders on this
        // page too - and a toggle reading a null attribute paints OFF while still submitting its
        // companion hidden input at 0. store()'s fill() then persists that over the column's
        // default(true), so no schedule created through the UI would ever announce a new event,
        // silently breaking the promise the subscribe panel makes to every guest who signs up.
        $role->announce_new_events = true;
        // Same again for roles.show_subscribe_panel (Engagement > Mailing list, also rendered here), or
        // every schedule made through the UI would start with its sign-up panel hidden. Its
        // sibling show_event_interest defaults to false, which is what a missing attribute paints.
        $role->show_subscribe_panel = true;
        // And for roles.show_sponsors: its switch is drawn only once a sponsor exists, but a model
        // that reads as off would hide the first sponsor a new schedule adds.
        $role->show_sponsors = true;
        $role->font_family = 'Roboto';
        $role->font_color = '#ffffff';
        // A new schedule's page is an Aurora, on the palette picked on the homepage or a random
        // one, whose accent the buttons take, so the two match (Aurora::randomStart()). The
        // gradient and the built-in picture are still chosen, so switching the type later lands on
        // something. role/partials/create-form carries all of these, the accent included, as
        // hidden fields.
        $auroraStart = Aurora::randomStart($signupLook);
        $role->accent_color = $auroraStart['accent'];
        $role->background = 'aurora';
        $role->setRelation('auroraSetting', new AuroraSetting(['palette' => $auroraStart['palette'], 'colors' => null, 'seed' => $auroraStart['seed'], 'motion' => true]));
        if ($flyerPage && $flyerPage['colors']) {
            $role->accent_color = $flyerPage['colors'][0];
            $role->auroraSetting->forceFill(['palette' => 'custom', 'colors' => implode(', ', $flyerPage['colors'])]);
        }
        $role->background_color = '#888888';
        $role->background_colors = ColorUtils::randomGradient();
        $role->background_image = ColorUtils::randomBackgroundImage();
        $role->background_rotation = rand(0, 359);
        $role->timezone = $user->timezone;
        $role->language_code = $user->language_code;
        $role->use_24_hour_time = $user->use_24_hour_time;

        if (config('app.is_testing')) {
            $role->plan_type = 'enterprise';
            $role->plan_expires = '2099-01-01';
        }

        if ($user->phone && $user->hasVerifiedPhone()) {
            $role->phone = $user->phone;
        }

        if ($role->type == 'talent') {
            $role->name = $user->name;
        }

        // The name typed into the homepage's "your-name.eventschedule.com" box, carried through
        // sign-up by RegisteredUserController::create(): "blue-room" is shown as "Blue Room", and
        // store() turns it back into the blue-room subdomain while the name is left as is. Read,
        // not pulled, so going back to the type chooser keeps it; only a FIRST schedule gets it,
        // and the first visit here after one exists discards it.
        //
        // When the session copy is gone (they logged in again, or came back from an onboarding
        // email in another browser), the one kept on the account stands in for it. The door
        // (RoleController::create()) discards the session copy for a person who owns a schedule.
        if ($signupScheduleName !== null) {
            $role->name = Str::headline($signupScheduleName);
        } elseif ($firstSchedule && $user->pending_schedule_name) {
            $role->name = Str::headline($user->pending_schedule_name);
        }
        if ($flyerPage) {
            $role->name = $flyerPage['name'];
            $role->short_description = $flyerPage['about'];
            $role->address1 = $flyerPage['flyer']['address'] ?? '';
        }

        return [
            'role' => $role,
            'user' => $user,
            'title' => __('messages.new_schedule'),
            'pageDesign' => $flyerPage['design'] ?? $signupDesign ?? GuestPageSetting::DEFAULTS['page_design'],
            'pageStyle' => ($flyerPage ? $flyerPage['style'] ?? null : $signupStyle) ?? GuestPageSetting::DEFAULTS['page_mode'],
            'flyerPage' => $flyerPage,
            'flyerIsReady' => $flyerPage && FlyerPage::isReady($flyerPage),
            ...StyleChoices::all(),
            // The links section is gated on $role->exists so this is never read here, but the
            // view must not depend on that gate staying put.
            'socialClickTotals' => [],
        ];
    }
}
