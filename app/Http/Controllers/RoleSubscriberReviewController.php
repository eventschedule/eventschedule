<?php

namespace App\Http\Controllers;

use App\Models\AudienceSetting;
use App\Models\Role;
use App\Models\RoleSubscriber;
use App\Services\Audience\SubscriberConfirmation;
use App\Utils\UrlUtils;
use Illuminate\Http\Request;

/**
 * The owner's side of reviewing sign-ups (issue #144), on the schedule's Followers tab: the switch
 * that holds new sign-ups (AudienceSetting), approving one (which sends its confirmation email,
 * the double opt-in is unchanged), and clearing the queue in one go when it is a flood of fakes.
 * Deleting a single row is RoleSubscriberController::remove(), as for any other subscriber.
 *
 * isEditor throughout, matching remove(): a viewer reads the tab and does not prune the list.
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

    private function editableRole($subdomain): Role
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user() || ! auth()->user()->isEditor($subdomain)) {
            abort(403);
        }

        return $role;
    }
}
