<?php

namespace App\Http\Controllers\Api;

use App\Actions\Webhooks\AddWebhook;
use App\Actions\Webhooks\RemoveWebhook;
use App\Http\Controllers\Controller;
use App\Http\Controllers\WebhookSettingsController;
use App\Models\User;
use App\Models\Webhook;
use App\Services\Outbound\SafeFetch;
use App\Utils\UrlUtils;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The account's webhooks over the API, so an integration (Zapier, Make, n8n) can subscribe when
 * somebody turns its workflow on and unsubscribe when they turn it off. The same webhooks as on
 * Settings > Developers.
 */
class ApiWebhookController extends Controller
{
    /** Each event is one request per webhook, sent while the page that caused it finishes. */
    public const MAX_WEBHOOKS = 50;

    public function index()
    {
        $webhooks = auth()->user()->webhooks()->orderBy('id')->get();

        return $this->json(['data' => $webhooks->map(fn (Webhook $webhook) => $webhook->toApiData())->values()]);
    }

    public function store(Request $request, AddWebhook $addWebhook)
    {
        $user = auth()->user();

        if (is_demo_mode()) {
            return $this->json(['error' => __('messages.demo_mode_restriction')], 403);
        }

        if (! $this->mayReceive($user)) {
            return $this->json(['error' => 'API usage is limited to Pro accounts'], 403);
        }

        $validator = Validator::make($request->all(), [
            'url' => ['required', 'string', 'url', 'max:2048'],
            'description' => ['nullable', 'string', 'max:255'],
            'event_types' => ['nullable', 'array'],
            'event_types.*' => ['string', Rule::in(Webhook::EVENT_TYPES)],
        ]);

        $validator->after(function ($validator) use ($request) {
            if ($validator->errors()->has('url')) {
                return;
            }

            if (WebhookSettingsController::isOwnIncomingWebhook($request->input('url'))) {
                $validator->errors()->add('url', __('messages.webhook_url_is_ours'));
            } elseif (SafeFetch::validatedTarget($request->input('url')) === null) {
                $validator->errors()->add('url', __('messages.webhook_url_not_allowed'));
            }
        });

        if ($validator->fails()) {
            return $this->json(['error' => 'Validation failed', 'errors' => $validator->errors()], 422);
        }

        if ($user->webhooks()->count() >= self::MAX_WEBHOOKS) {
            return $this->json(['error' => 'An account can have '.self::MAX_WEBHOOKS.' webhooks. Delete one that is no longer used.'], 422);
        }

        [$webhook, $secret] = $addWebhook->handle($user, $request->input('url'), $request->input('description'), $request->input('event_types'));

        // The one time the secret is told.
        return $this->json(['data' => $webhook->toApiData() + ['secret' => $secret]], 201);
    }

    public function destroy(string $id, RemoveWebhook $removeWebhook)
    {
        if (is_demo_mode()) {
            return $this->json(['error' => __('messages.demo_mode_restriction')], 403);
        }

        $webhookId = UrlUtils::decodeId($id);
        $webhook = $webhookId ? auth()->user()->webhooks()->find($webhookId) : null;

        if (! $webhook) {
            return $this->json(['error' => 'Webhook not found'], 404);
        }

        $removeWebhook->handle(auth()->user(), $webhook);

        return $this->json(['data' => ['message' => 'Webhook deleted successfully']]);
    }

    /** Whether any schedule the account runs would ever send one: a Pro schedule, or any on a selfhosted install. */
    private function mayReceive(User $user): bool
    {
        return ! config('app.hosted')
            || $user->manageableRoles()->loadMissing('subscriptions')->contains(fn ($role) => $role->isPro());
    }

    private function json(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status, [], JSON_PRETTY_PRINT);
    }
}
