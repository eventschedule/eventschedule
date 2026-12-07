<?php

namespace App\View\Events;

use App\Models\Event;
use App\Models\EventPoll;
use App\Utils\UrlUtils;
use Illuminate\Support\Collection;

/**
 * What the Polls row of the event form starts from (resources/js/pages/event-edit/EventPolls.vue):
 * the polls, or what a refused save sent of them, and the component's words and addresses. Both go
 * into the page's data island; every poll's own text reaches the page only through Vue's bindings.
 */
final class PollsEditor
{
    public function __construct(
        private Event $event,
        private string $subdomain,
    ) {}

    /**
     * @param  Collection<int, EventPoll>  $polls  with votes_count
     */
    public function polls(Collection $polls): Collection
    {
        $rows = $polls->map(function ($poll) {
            return [
                'hash' => UrlUtils::encodeId($poll->id),
                'question' => $poll->question,
                'options' => $poll->options,
                'is_active' => $poll->is_active,
                'allow_user_options' => $poll->allow_user_options,
                'require_option_approval' => $poll->require_option_approval,
                'pending_options' => $poll->pending_options ?? [],
                'votes_count' => $poll->votes_count ?? 0,
                'results' => $poll->getResults(),
            ];
        })->values();

        // After a refused save: the polls as they were being edited. One that has votes cannot
        // be edited, so it stays as stored.
        if (is_array(old('polls'))) {
            $storedPolls = $rows->keyBy('hash');
            $rows = collect(old('polls'))->map(function ($posted) use ($storedPolls) {
                $stored = $storedPolls->get($posted['hash'] ?? '') ?? ['hash' => null, 'is_active' => true, 'pending_options' => [], 'votes_count' => 0, 'results' => []];
                if (($stored['votes_count'] ?? 0) > 0) {
                    return $stored;
                }
                $postedOptions = json_decode($posted['options'] ?? '[]', true);

                return array_merge($stored, [
                    'question' => (string) ($posted['question'] ?? ''),
                    'options' => is_array($postedOptions) ? array_values(array_map('strval', $postedOptions)) : [],
                    'allow_user_options' => (bool) ($posted['allow_user_options'] ?? false),
                    'require_option_approval' => (bool) ($posted['require_option_approval'] ?? false),
                ]);
            })->values();
        }

        return $rows;
    }

    /** The component's words and addresses. An event that is not saved yet has no poll to act on. */
    public function setup(): array
    {
        return [
            'csrf' => csrf_token(),
            'urls' => [
                'toggle' => $this->url('event.toggle_poll'),
                'remove' => $this->url('event.delete_poll'),
                'approve' => $this->url('event.approve_poll_option'),
                'reject' => $this->url('event.reject_poll_option'),
            ],
            'words' => [
                'poll_question' => __('messages.poll_question'),
                'poll_active' => __('messages.poll_active'),
                'poll_closed_status' => __('messages.poll_closed_status'),
                'votes' => __('messages.votes'),
                'cannot_edit_poll_with_votes' => __('messages.cannot_edit_poll_with_votes'),
                'poll_options' => __('messages.poll_options'),
                'option_placeholder' => __('messages.option_placeholder'),
                'remove' => __('messages.remove'),
                'add_option' => __('messages.add_option'),
                'allow_user_options' => __('messages.allow_user_options'),
                'require_option_approval' => __('messages.require_option_approval'),
                'pending_options' => __('messages.pending_options'),
                'approve' => __('messages.approve'),
                'reject' => __('messages.reject'),
                'close_poll' => __('messages.close_poll'),
                'reopen_poll' => __('messages.reopen_poll'),
                'delete' => __('messages.delete'),
                'delete_poll' => __('messages.delete_poll').'?',
                'no_polls' => __('messages.no_polls'),
                'add_poll' => __('messages.add_poll'),
                'error' => __('messages.error'),
            ],
        ];
    }

    private function url(string $route): string
    {
        return $this->event->exists
            ? route($route, ['subdomain' => $this->subdomain, 'event_hash' => UrlUtils::encodeId($this->event->id), 'poll_hash' => 'POLL_HASH'])
            : '';
    }
}
