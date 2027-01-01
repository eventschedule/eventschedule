<?php

namespace App\Http\Controllers;

use App\Actions\Audience\RemoveSubscriber;
use App\Models\AudienceSetting;
use App\Models\Role;
use App\Models\RoleSubscriber;
use App\Services\Audience\SubscriberConfirmation;
use App\Services\Mail\InstallMail;
use App\Utils\UrlUtils;
use Illuminate\Http\Request;

/**
 * The owner's side of a schedule's sign-ups, on its Followers tab: taking one off the list, and
 * reviewing them (issue #144): the switch that holds new sign-ups (AudienceSetting), approving one
 * (which sends its confirmation email, the double opt-in is unchanged), and clearing the queue in
 * one go when it is a flood of fakes.
 */
class RoleSubscriberReviewController extends Controller
{
    public function saveSettings(Request $request, $subdomain)
    {
        $role = $this->editableRole($subdomain);

        $request->validate(['review_signups' => ['required', 'boolean']]);

        AudienceSetting::storeReviewSignups($role, $request->boolean('review_signups'));

        return redirect()->to(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'followers']).'#subscriber-review')
            ->with('message', __('messages.settings_saved'));
    }

    public function approve(Request $request, $subdomain, $hash)
    {
        $role = $this->editableRole($subdomain);

        // Approving mails the link to confirm. Without it the sign-up would leave this list for nowhere.
        if (! InstallMail::sends()) {
            return back()->with('error', __('messages.no_mail_nothing_sent'));
        }

        $subscriber = RoleSubscriber::where('role_id', $role->id)
            ->where('id', UrlUtils::decodeId($hash))
            ->held()
            ->first();

        // Already approved in another tab, or deleted: nothing to send, and nothing to say about it.
        if ($subscriber) {
            $subscriber->forceFill(['held_at' => null])->save();
            SubscriberConfirmation::send($role, $subscriber);
        }

        return back()->with('message', __('messages.subscriber_approved'));
    }

    /**
     * Every sign-up waiting for review, gone. A held row that had confirmed once (somebody who
     * unsubscribed and signed up again) is only taken out of the queue, back to unsubscribed: it is
     * a real person's past subscription, and its follower row is theirs.
     */
    public function deleteHeld(Request $request, $subdomain)
    {
        $role = $this->editableRole($subdomain);

        RoleSubscriber::where('role_id', $role->id)->held()->whereNull('confirmed_at')->delete();
        RoleSubscriber::where('role_id', $role->id)->held()->update(['held_at' => null]);

        return back()->with('message', __('messages.held_subscribers_deleted'));
    }

    /**
     * Every sign-up nobody confirmed, gone: what a flood of fakes leaves behind. A confirmed
     * subscriber is never touched, and a held sign-up has its own list and its own button.
     */
    public function deleteUnconfirmed(Request $request, $subdomain)
    {
        $role = $this->editableRole($subdomain);

        RoleSubscriber::where('role_id', $role->id)->whereNull('confirmed_at')->notHeld()->delete();

        return redirect()->route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'followers'])
            ->with('message', __('messages.unconfirmed_subscribers_deleted'));
    }

    /**
     * Owner-facing removal from the followers/audience tab.
     */
    public function remove(Request $request, $subdomain, $hash)
    {
        $role = $this->editableRole($subdomain);

        // Ids visible to users are encoded, per the repo rule and every sibling route on this page.
        $id = UrlUtils::decodeId($hash);

        $subscriber = RoleSubscriber::where('role_id', $role->id)->where('id', $id)->first();

        if ($subscriber) {
            (new RemoveSubscriber)->handle($role, $subscriber);
        }

        return back()->with('message', __('messages.deleted_subscriber'));
    }

    /**
     * isEditor, NOT isMember: member() is ['owner','admin','viewer'], and a viewer is who you hand the
     * door to, not who prunes the mailing list. Reading the tab on isMember is right; destroying rows
     * is not. Matches AppointmentTypeController::destroy and friends.
     */
    private function editableRole($subdomain): Role
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user() || ! auth()->user()->isEditor($subdomain)) {
            abort(403);
        }

        return $role;
    }
}
