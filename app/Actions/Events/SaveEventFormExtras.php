<?php

namespace App\Actions\Events;

use App\Actions\Events\Save\EventFields;
use App\Actions\Schedules\AutoCurateEvent;
use App\Models\Event;
use App\Models\EventPoll;
use App\Models\Role;
use App\Models\User;
use App\Services\Ai\AiImageIssuance;
use App\Services\Media\GalleryUtils;
use App\Services\Participants\ParticipantBookings;
use App\Services\Ticketing\EventSelling;
use App\Services\Ticketing\TicketPresets;
use App\Utils\UrlUtils;

/**
 * What the event form saves beside the event itself, once SaveEvent has saved it: the Participants
 * tab's booking details linked to the participants the save attached, the gallery, the polls, "Save
 * these tickets as a preset", the agenda's prompt, the photo an agenda scan kept and the agenda
 * settings the schedule remembers, the prompt made the schedule's default, and for a new event the
 * schedule's default curators. Only the form sends these: SaveEvent, which every door shares (the
 * API, the importers, the feeds, guest submissions), never reads them.
 *
 * The two doors, EventController::store() and update(), call it right after the save with what the
 * form sent as the save left it (SaveEventInput::$fields); each keeps its lookups, its refusals and
 * its answers. Moved out of the doors as they were (docs/REFACTOR_PLAN.md, lane 14i): the reads of
 * the request read the same fields, and the person saving is the save's actor. A new event and an
 * update differ where the doors differed (EventFormDoorsCharacterizationTest).
 */
final class SaveEventFormExtras
{
    /** An event's polls, in all: what the page's own poll button allows (EventPollController::storePoll()). */
    private const MAX_POLLS = 5;

    /** event_polls.question. */
    private const QUESTION_LENGTH = 500;

    public function handle(SaveEventFormExtrasInput $input): SaveEventFormExtrasOutcome
    {
        $role = $input->role;
        $event = $input->event;
        $fields = $input->fields;
        $actor = $input->actor;

        $kept = $this->linkParticipantBookings($role, $event, $input->talentBefore, $input->memberKeyMap, $actor);

        $gallery = $this->syncGallery($fields, $role, $event, $actor);

        if ($input->isNew) {
            $this->createPolls($fields, $role, $event);
        } else {
            $this->updatePolls($fields, $role, $event);
        }

        $this->saveTicketPreset($input, $event, $role->subdomain, $actor);

        $agendaImageRejected = false;
        if ($input->isNew) {
            $agendaImageRejected = $this->agendaOfNewEvent($fields, $role, $event);
        } else {
            $this->agendaPromptOfUpdate($fields, $event);
        }
        $this->rememberAgendaSettings($fields, $role);

        $this->saveAiPromptDefault($fields, $role);

        if ($input->isNew) {
            app(AutoCurateEvent::class)->handle($role, $event, $actor);
        }

        return new SaveEventFormExtrasOutcome($kept, $gallery, $agendaImageRejected);
    }

    /**
     * After the event form saved: link this schedule's booking details (the Participants tab) to
     * the participants the save attached. A booking picked in the picker goes to whatever its row
     * became (SaveEventOutcome::$memberKeyMap); a participant new to the event that nobody runs takes
     * the one unlinked booking of its name. Here and never inside saveEvent(), which also serves
     * guest submissions, feeds, imports and the API. Never in the way of the save itself.
     *
     * @param  int[]  $talentBefore
     * @param  array<string, int>  $memberKeyMap
     * @return string[] the names of the picked bookings kept where they were, for the door to say
     */
    private function linkParticipantBookings(Role $role, Event $event, array $talentBefore, array $memberKeyMap, ?User $actor): array
    {
        $kept = [];

        try {
            if (! $actor?->isEditor($role->subdomain)) {
                return $kept;
            }

            // A picked booking whose row became a participant this schedule already has booking
            // details about stays where it was; the door says so, or the second copy looks lost.
            $kept = ParticipantBookings::linkPicked($role, $memberKeyMap);

            $talentNow = $event->roles()->where('roles.type', 'talent')->pluck('roles.id')->all();
            ParticipantBookings::linkByName($role, array_diff($talentNow, $talentBefore));
        } catch (\Throwable $e) {
            report($e);
        }

        return $kept;
    }

    /**
     * Commit the edit form's gallery (GalleryUtils::sync()) against the event's owning schedule:
     * its plan decides whether guests see the gallery, and a new event is owned by the schedule it
     * is being created on.
     *
     * @return array<string, int|bool>|null
     */
    private function syncGallery(EventFields $fields, Role $role, Event $event, ?User $actor): ?array
    {
        if (! $fields->has('gallery_images')) {
            return null;
        }

        $event->unsetRelation('creatorRole');
        $owner = (new EventSelling($event))->ticketingRole() ?? $role;

        return GalleryUtils::sync($owner, $event, $fields->input('gallery_images'), $fields->input('gallery_draft_token'), $actor, $fields->input('gallery_known_ids'));
    }

    /**
     * A new event's polls: the first five the form sent, each kept when it has a question and
     * two options, numbered from 0 among those kept. On Pro.
     */
    private function createPolls(EventFields $fields, Role $role, Event $event): void
    {
        // Create polls from form data
        if ($role->isPro() && $fields->has('polls')) {
            $sortOrder = 0;
            foreach (array_slice($fields->input('polls', []), 0, self::MAX_POLLS) as $pollData) {
                $question = trim($pollData['question'] ?? '');
                $options = json_decode($pollData['options'] ?? '[]', true);
                $options = array_values(array_filter(array_map('trim', $options ?: [])));
                if ($question && count($options) >= 2) {
                    EventPoll::create([
                        'event_id' => $event->id,
                        'question' => mb_substr($question, 0, self::QUESTION_LENGTH),
                        'options' => array_slice($options, 0, 10),
                        'sort_order' => $sortOrder++,
                        'allow_user_options' => ! empty($pollData['allow_user_options']) && $pollData['allow_user_options'] !== '0',
                        'require_option_approval' => ! empty($pollData['require_option_approval']) && $pollData['require_option_approval'] !== '0',
                    ]);
                }
            }
        }
    }

    /**
     * An update's polls: a poll the form sent with the hash of one of this event's own
     * is edited (its options only while nobody has voted), one without a hash is added after
     * the highest while the event has fewer than five, and a hash that is not this event's is
     * dropped. Five looked at, on Pro.
     */
    private function updatePolls(EventFields $fields, Role $role, Event $event): void
    {
        // Sync polls from form data
        if ($role->isPro() && $fields->has('polls')) {
            $maxSort = $event->polls()->max('sort_order') ?? 0;
            $room = self::MAX_POLLS - $event->polls()->count();
            foreach (array_slice($fields->input('polls', []), 0, self::MAX_POLLS) as $pollData) {
                $question = trim($pollData['question'] ?? '');
                $options = json_decode($pollData['options'] ?? '[]', true);
                $options = array_values(array_filter(array_map('trim', $options ?: [])));
                $hash = $pollData['hash'] ?? '';

                if (! $question || count($options) < 2) {
                    continue;
                }

                $allowUserOptions = ! empty($pollData['allow_user_options']) && $pollData['allow_user_options'] !== '0';
                $requireOptionApproval = ! empty($pollData['require_option_approval']) && $pollData['require_option_approval'] !== '0';

                if ($hash) {
                    $poll = EventPoll::where('event_id', $event->id)
                        ->find(UrlUtils::decodeId($hash));
                    if ($poll) {
                        $data = [
                            'question' => mb_substr($question, 0, self::QUESTION_LENGTH),
                            'allow_user_options' => $allowUserOptions,
                            'require_option_approval' => $requireOptionApproval,
                        ];
                        if (! $poll->votes()->exists()) {
                            $data['options'] = array_slice($options, 0, 10);
                        }
                        $poll->update($data);
                    }
                } elseif ($room-- > 0) {
                    EventPoll::create([
                        'event_id' => $event->id,
                        'question' => mb_substr($question, 0, self::QUESTION_LENGTH),
                        'options' => array_slice($options, 0, 10),
                        'sort_order' => ++$maxSort,
                        'allow_user_options' => $allowUserOptions,
                        'require_option_approval' => $requireOptionApproval,
                    ]);
                }
            }
        }
    }

    private function saveTicketPreset(SaveEventFormExtrasInput $input, Event $event, string $subdomain, ?User $actor): void
    {
        // "Save these tickets as a preset" (Tickets tab, bottom). Written to the event's OWN schedule,
        // not the one in the address, and only by whoever may change that schedule's presets: its
        // owner, or an editor while the team does not pick from presets (TicketPresets::mayEdit()).
        if ($input->fields->boolean('save_ticket_preset')) {
            $presetSchedule = (new EventSelling($event))->ticketingRole() ?? Role::subdomain($subdomain)->first();
            if ($presetSchedule && TicketPresets::mayEdit($actor, $presetSchedule)) {
                TicketPresets::saveFromEvent(
                    $presetSchedule,
                    $event->fresh(['tickets', 'addons', 'promoCodes']),
                    (string) $input->fields->input('ticket_preset_name', ''),
                    $input->fields->boolean('ticket_preset_default'),
                );
            }
        }
    }

    /**
     * A new event keeps an agenda prompt only when one is filled, and the photo an agenda scan
     * kept. Returns whether that photo was refused.
     */
    private function agendaOfNewEvent(EventFields $fields, Role $role, Event $event): bool
    {
        if ($fields->input('agenda_ai_prompt')) {
            $event->agenda_ai_prompt = $fields->input('agenda_ai_prompt');
            $event->save();
        }
        // The photo an agenda scan on this create form kept (parseEventParts()), posted back by
        // name. Deleting the event's agenda image deletes the file it names, so only a name issued
        // to this schedule is taken (AiImageIssuance); the shape check alone took any schedule's
        // agenda file. Enterprise, as agenda scanning is: that endpoint is the only issuer, and
        // this covers a plan that lapsed between the scan and the save.
        $agendaImageRejected = false;
        if ($fields->input('agenda_image_url') && $role->isEnterprise()) {
            $agendaUrl = AiImageIssuance::accept('agenda', $fields->input('agenda_image_url'), $role);
            if ($agendaUrl) {
                $event->agenda_image_url = $agendaUrl;
                $event->save();

                // Used up right after the save that stores it, as a flyer is in saveEvent().
                AiImageIssuance::consume($agendaUrl);
            } else {
                $agendaImageRejected = true;
            }
        }

        return $agendaImageRejected;
    }

    /**
     * An update writes the agenda prompt it was sent, an empty one included.
     */
    private function agendaPromptOfUpdate(EventFields $fields, Event $event): void
    {
        if ($fields->has('agenda_ai_prompt')) {
            $event->agenda_ai_prompt = $fields->input('agenda_ai_prompt');
            $event->save();
        }
    }

    /**
     * The agenda tab's settings belong to the schedule, remembered for its next event.
     *
     * Only a setting the form sent. Read with boolean(), a save from a page that did not render
     * the inputs switched all three off for the whole schedule - which is every install with no
     * AI key, where they sat inside the import block and no control existed to bring them back.
     * And a targeted write, never a save(): these are an editor's preferences, and a save runs the
     * schedule's geocode hook and moves the updated_at its guest page publishes as <lastmod>, on
     * every event save. AgendaSettingsTest.
     */
    private function rememberAgendaSettings(EventFields $fields, Role $role): void
    {
        $settings = [];

        foreach (['agenda_show_times' => 'agenda_show_times', 'agenda_show_description' => 'agenda_show_description', 'agenda_save_image' => 'save_agenda_image'] as $column => $input) {
            if ($fields->has($input)) {
                $settings[$column] = $fields->boolean($input);
            }
        }

        if ($settings) {
            $role->writeOperationalColumns($settings);
        }
    }

    /**
     * "Make this the schedule's default": the agenda prompt the form sent becomes it.
     */
    private function saveAiPromptDefault(EventFields $fields, Role $role): void
    {
        if ($fields->input('save_ai_prompt_default')) {
            $role->agenda_ai_prompt = $fields->input('agenda_ai_prompt');
            $role->save();
        }
    }
}
