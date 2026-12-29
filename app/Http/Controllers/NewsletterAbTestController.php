<?php

namespace App\Http\Controllers;

use App\Actions\Newsletters\CreateAbTest;
use App\Actions\Newsletters\CreateAbTestInput;
use App\Actions\Newsletters\NewsletterRefused;
use App\Actions\Newsletters\SendAbTest;
use App\Models\Newsletter;
use App\Models\Role;
use App\Utils\UrlUtils;
use Illuminate\Http\Request;

/** A schedule newsletter's A/B test: making the second variant, and sending the test. */
class NewsletterAbTestController extends Controller
{
    use Traits\ScopesNewsletterToSchedule;
    use Traits\WordsNewsletterRefusals;

    public function createAbTest(Request $request, string $hash, CreateAbTest $createAbTest)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);
        $newsletter = $this->newsletterOf($role, $hash);

        $validated = $request->validate([
            'test_field' => 'required|in:subject,blocks',
            'sample_percentage' => 'required|integer|min:5|max:50',
            'winner_criteria' => 'required|in:open_rate,click_rate',
            'winner_wait_hours' => 'required|integer|min:1|max:72',
        ]);

        $variantB = $createAbTest->handle($newsletter, new CreateAbTestInput(
            field: $validated['test_field'],
            samplePercentage: (int) $validated['sample_percentage'],
            winnerCriteria: $validated['winner_criteria'],
            waitHours: (int) $validated['winner_wait_hours'],
        ));

        if ($variantB instanceof NewsletterRefused) {
            return back()->with('error', $this->newsletterRefusal($variantB));
        }

        return redirect()->route('newsletter.edit', [
            'hash' => UrlUtils::encodeId($variantB->id),
            'role_id' => UrlUtils::encodeId($role->id),
        ])->with('status', __('messages.ab_test_created'));
    }

    public function sendAbTest(Request $request, string $hash, SendAbTest $sendAbTest)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        if ($refused = $sendAbTest->handle($this->newsletterOf($role, $hash), $role, $request->user())) {
            return back()->with('error', $this->newsletterRefusal($refused));
        }

        return redirect()->route('newsletter.index', $this->roleIdParam($role))
            ->with('status', __('messages.ab_test_sending'));
    }

    private function newsletterOf(Role $role, string $hash): Newsletter
    {
        return Newsletter::where('role_id', $role->id)
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();
    }
}
