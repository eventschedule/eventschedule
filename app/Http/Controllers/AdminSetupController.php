<?php

namespace App\Http\Controllers;

use App\Actions\Setups\EndSetup;
use App\Actions\Setups\StartSetup;
use App\Actions\Setups\TellTopicIsBuilt;
use App\Models\SetupRequest;
use App\Services\Setups\SetupKeys;
use App\Services\Setups\SetupTopics;
use App\Utils\UrlUtils;
use App\View\Admin\SetupRequestsPage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * /admin/setups: what people asked us to set up ("Describe it"), and what they asked for that the app
 * does not do. Registered on every install and 404'd off the nexus, as the copies page is.
 */
class AdminSetupController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorizeNexusAdmin();

        return view('admin.setups', SetupRequestsPage::data($request->string('topic')->value()));
    }

    /** One that waits: let it through, or tell the person to set it up themselves. */
    public function decide(Request $request, string $hash, StartSetup $start): RedirectResponse
    {
        $this->authorizeNexusAdmin();

        $lets = $request->validate(['action' => ['required', 'in:release,refuse']])['action'] === 'release';
        $setup = SetupRequest::findOrFail(UrlUtils::decodeId($hash));
        $done = $lets ? $start->released($setup) : EndSetup::refused($setup);

        return redirect()->to(route('admin.setups').'#waiting')
            ->with($done ? 'message' : 'error', __($done ? 'messages.saved' : 'messages.describe_admin_answered'));
    }

    public function topic(Request $request, string $topic): RedirectResponse
    {
        $this->authorizeNexusAdmin();
        abort_unless(in_array($topic, SetupKeys::TOPICS, true), 404);

        $said = $request->validate([
            'state' => ['required', Rule::in(SetupTopics::STATES)],
            'link' => ['nullable', 'required_if:state,built', 'url:https', 'max:255'],
        ]);
        SetupTopics::decide($topic, $said['state'], (string) ($said['link'] ?? ''));

        return $this->toTopic($topic)->with('message', __('messages.saved'));
    }

    /** The mail to everybody who ticked it. Nothing goes while it is not marked built. */
    public function tell(string $topic, TellTopicIsBuilt $tell): RedirectResponse
    {
        $this->authorizeNexusAdmin();
        abort_unless(in_array($topic, SetupKeys::TOPICS, true), 404);

        $people = $tell->handle($topic);

        return $this->toTopic($topic)->with('message', trans_choice('messages.describe_admin_told', $people, ['count' => $people]));
    }

    private function toTopic(string $topic): RedirectResponse
    {
        return redirect()->to(route('admin.setups', ['topic' => $topic]).'#topic');
    }

    private function authorizeNexusAdmin(): void
    {
        abort_unless((bool) config('app.is_nexus'), 404);
        abort_unless((bool) auth()->user()?->isAdmin(), 403);
    }
}
