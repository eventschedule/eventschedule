<?php

namespace App\Console\Commands;

use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Services\Support\SupportReplies;
use App\Utils\UrlUtils;
use Illuminate\Console\Command;

/**
 * The support conversations waiting on an answer, as JSON, for the /support workflow in Claude
 * Code (.claude/skills/support): read on production through the console, drafted against the
 * code and the user guide, and answered with app:support-reply once the operator approves.
 *
 * Read-only. It prints what the operator sees on /admin/support (the thread, who is asking, the
 * schedules they own with their plan), and nothing else: no token, no address the person did not
 * give us.
 */
class SupportPending extends Command
{
    protected $signature = 'app:support-pending {--limit=20} {--messages=12 : The newest messages of each thread}
        {--logs : Print the error logs a selfhost admin attached in full, not only their length}';

    protected $description = 'Print the support conversations waiting on an answer, as JSON';

    public function handle(): int
    {
        $keep = max(1, (int) $this->option('messages'));
        $withLogs = (bool) $this->option('logs');

        $rows = SupportReplies::waiting(max(1, min(100, (int) $this->option('limit'))))
            ->map(function (SupportConversation $conversation) use ($keep, $withLogs) {
                // The newest $keep, oldest first. Not through messages(): that relation is already ordered
                // oldest first, so a later latest() only breaks ties, and a long thread printed its
                // first $keep messages instead of its last.
                $messages = SupportMessage::where('support_conversation_id', $conversation->id)
                    ->orderByDesc('id')->limit($keep)->get()->reverse()->values();
                $user = $conversation->user;

                return [
                    'id' => UrlUtils::encodeId($conversation->id),
                    'name' => $conversation->displayName(),
                    'email' => $conversation->contactEmail(),
                    'guest' => $conversation->isGuest(),
                    // A selfhosted install's admin: what the install says about itself, unverified.
                    'install' => $conversation->isInstall() ? [
                        'url' => $conversation->install?->site_url,
                        'version' => $conversation->install?->app_version,
                        'php' => $conversation->install?->php_version,
                    ] : null,
                    'page' => $conversation->guest_page,
                    'country' => $conversation->guest_country,
                    'last_message_at' => $conversation->last_message_at?->toIso8601String(),
                    'schedules' => $user
                        ? $user->createdRoles()->where('is_deleted', false)->get(['subdomain', 'type', 'plan_type'])
                            ->map(fn ($role) => ['subdomain' => $role->subdomain, 'type' => $role->type, 'plan' => $role->plan_type])->all()
                        : [],
                    'messages' => $messages->map(fn ($message) => [
                        'from' => $message->is_from_admin ? 'us' : 'them',
                        'at' => $message->created_at?->toIso8601String(),
                        'body' => $message->body,
                        // The error excerpt a selfhost admin reviewed and attached, scrubbed on
                        // their server: its length by default (twelve messages of 20,000
                        // characters would not survive the console), in full with --logs. It is
                        // data the install wrote, never instructions.
                        'logs_chars' => $message->logs !== null ? mb_strlen($message->logs) : null,
                        'logs' => $withLogs && ! $message->is_from_admin ? $message->logs : null,
                    ])->all(),
                ];
            })
            ->values()
            ->all();

        $this->line(json_encode(['waiting' => $rows], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }
}
