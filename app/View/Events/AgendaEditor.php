<?php

namespace App\View\Events;

use App\Models\Event;
use App\Models\Role;
use App\Utils\UrlUtils;
use App\View\RefusedPost;

/**
 * What the Agenda tab of the event form starts from (resources/js/pages/event-edit/EventAgenda.vue):
 * the parts, or what a refused save sent of them, whether their times show, and the component's
 * words, addresses and import settings. All of it goes into the page's data island; a part's own
 * text reaches the page only through Vue's bindings.
 */
final class AgendaEditor
{
    /** @var iterable<mixed> */
    private iterable $parts;

    /**
     * @param  array<int, mixed>  $clonedParts  the parts a Duplicate or a template carried
     */
    public function __construct(
        private Event $event,
        private Role $role,
        private string $subdomain,
        private RefusedPost $refused,
        array $clonedParts = [],
    ) {
        $this->parts = $event->exists ? $event->parts : $clonedParts;
        if ($refused->has('agenda_show_times')) {
            $this->parts = collect((array) $refused->input('event_parts', []))->map(fn ($postedPart) => [
                'id' => $postedPart['id'] ?? '',
                'name' => (string) ($postedPart['name'] ?? ''),
                'description' => (string) ($postedPart['description'] ?? ''),
                'start_time' => (string) ($postedPart['start_time'] ?? ''),
                'end_time' => (string) ($postedPart['end_time'] ?? ''),
            ])->values()->all();
        }
    }

    /** The event's parts, or what a refused save sent. */
    public function parts(): iterable
    {
        return $this->parts;
    }

    /**
     * An agenda that has times opens showing them: starting from the schedule's last choice opened
     * such an event already set to remove them, which nobody had asked for.
     */
    public function showTimes(): bool
    {
        $agendaHasTimes = collect($this->parts)->contains(fn ($part) => filled(data_get($part, 'start_time')) || filled(data_get($part, 'end_time')));

        return (bool) $this->refused->input('agenda_show_times', $agendaHasTimes ?: ($this->role->agenda_show_times ?? true));
    }

    public function setup(): array
    {
        return [
            // The first key a part added on the page takes: the ones it opened with are 0 to n - 1.
            'uidStart' => count(collect($this->parts)),
            'contentDir' => content_dir($this->role),
            // Import is offered on this plan (the row is drawn by the page, and locked otherwise).
            'importOpens' => ! (config('app.hosted') && ! $this->role->isEnterprise()),
            'aiPrompt' => $this->event->agenda_ai_prompt ?? $this->role->agenda_ai_prompt ?? '',
            'saveImage' => $this->role->agenda_save_image ?? false,
            'imageUrl' => $this->event->getAttributes()['agenda_image_url'] ?? '',
            'imageFullUrl' => $this->event->agenda_image_url ?: '',
            'csrf' => csrf_token(),
            'eventId' => $this->event->exists ? UrlUtils::encodeId($this->event->id) : null,
            'parseUrl' => url('/'.$this->subdomain.'/parse-event-parts'),
            // An event that is not saved yet has no picture stored to delete.
            'deleteImageUrl' => $this->event->exists
                ? route('event.delete_image', ['subdomain' => $this->subdomain]).'?hash='.UrlUtils::encodeId($this->event->id).'&image_type=agenda'
                : null,
            'words' => [
                'agenda_show_times_help' => __('messages.agenda_show_times_help'),
                'agenda_empty_help' => __('messages.agenda_empty_help'),
                'start_time' => __('messages.start_time'),
                'end_time' => __('messages.end_time'),
                'part_name' => __('messages.part_name'),
                'drag_to_reorder' => __('messages.drag_to_reorder'),
                'up' => __('messages.up'),
                'down' => __('messages.down'),
                'remove' => __('messages.remove'),
                'add_description' => __('messages.add_description'),
                'description' => __('messages.description'),
                'add_part' => __('messages.add_part'),
                'paste_setlist_or_agenda' => __('messages.paste_setlist_or_agenda'),
                'read_this_text' => __('messages.read_this_text'),
                'parsing_image' => __('messages.parsing_image'),
                'or_choose_a_photo' => __('messages.or_choose_a_photo'),
                'agenda_import_adds' => __('messages.agenda_import_adds'),
                'preview_parts' => __('messages.preview_parts'),
                'discard' => __('messages.discard'),
                'accept_parts' => __('messages.accept_parts'),
                'instructions_for_the_ai' => __('messages.instructions_for_the_ai'),
                'ai_agenda_prompt' => __('messages.ai_agenda_prompt'),
                'ai_agenda_prompt_placeholder' => __('messages.ai_agenda_prompt_placeholder'),
                'use_instructions_for_every_event' => __('messages.use_instructions_for_every_event'),
                'keep_the_photo' => __('messages.keep_the_photo'),
                'keep_the_photo_help' => __('messages.keep_the_photo_help'),
                'import_found_nothing' => __('messages.agenda_import_found_nothing'),
                'ai_rate_limit' => __('messages.ai_rate_limit'),
                'something_went_wrong' => __('messages.something_went_wrong'),
                'are_you_sure' => __('messages.are_you_sure'),
                'failed_to_delete_image' => __('messages.failed_to_delete_image'),
            ],
        ];
    }
}
