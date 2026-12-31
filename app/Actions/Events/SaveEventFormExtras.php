<?php

namespace App\Actions\Events;

use App\Actions\Events\Save\EventFields;
use App\Actions\Polls\AddPolls;
use App\Actions\Polls\EditPoll;
use App\Actions\Polls\PollInput;
use App\Actions\Polls\SuggestPollOption;
use App\Actions\Schedules\AutoCurateEvent;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Ai\AiImageIssuance;
use App\Services\Media\GalleryUtils;
use App\Services\Participants\ParticipantBookings;
use App\Services\Ticketing\EventSelling;
use App\Services\Ticketing\TicketPresets;
use App\Support\AfterCommit;
use App\Support\LostTransaction;
use App\Utils\TextUtils;
use App\Utils\UrlUtils;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * What the event form saves beside the event itself, in the transaction of its save: the Participants
 * tab's booking details linked to the participants the save attached, the gallery, the polls, "Save
 * these tickets as a preset", the agenda's prompt, the photo an agenda scan kept and the agenda
 * settings the schedule remembers, the prompt made the schedule's default, and for a new event the
 * schedule's default curators. Only the form sends these: SaveEvent, which every door shares (the
 * API, the importers, the feeds, guest submissions), never reads them.
 *
 * SaveEventForm hands it to the save with what the form sent as the save left it
 * (SaveEventInput::$fields). It runs while the event's rows are locked and again when the save is
 * tried again, so nothing here asks or tells anybody outside, or touches a stored file: what has to
 * waits for the commit (AfterCommit). A new event and an
 * update differ where the doors differed (EventFormDoorsCharacterizationTest).
 */
final class SaveEventFormExtras
{
    /** event_polls.question. */
    private const QUESTION_LENGTH = 500;

    /** One of a poll's choices, as its own address takes it (EventPollStoreRequest). */
    private const OPTION_LENGTH = 200;

    public function __construct(
        private readonly AddPolls $addPolls,
        private readonly EditPoll $editPoll,
    ) {}

    public function handle(SaveEventFormExtrasInput $input): SaveEventFormExtrasOutcome
    {
        $role = $input->role;
        $event = $input->event;
        $fields = $input->fields;
        $actor = $input->actor;

        $kept = $this->linkParticipantBookings($role, $event, $input->talentBefore, $input->memberKeyMap, $actor);

        $gallery = $this->syncGallery($fields, $role, $event, $actor);

        $this->savePolls($fields, $role, $event, $input->isNew);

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
        } catch (Throwable $e) {
            LostTransaction::rethrow($e);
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
     * The polls the form sent, five looked at, on Pro. On an update one sent with the hash of one of
     * this event's own is edited, and a hash that is not this event's is dropped; the rest are added
     * while there is room (AddPolls). A new event has none of its own, so a hash there says nothing.
     */
    private function savePolls(EventFields $fields, Role $role, Event $event, bool $isNew): void
    {
        if (! $role->isPro() || ! $fields->has('polls')) {
            return;
        }

        $new = [];
        foreach (array_slice((array) $fields->input('polls', []), 0, AddPolls::MAX_POLLS) as $posted) {
            $poll = $this->typedPoll($posted);

            if ($poll && ! $isNew && ! empty($posted['hash'])) {
                $this->editPoll->handle($event, UrlUtils::decodeId($posted['hash']), $poll);
            } elseif ($poll) {
                $new[] = $poll;
            }
        }

        $this->addPolls->handle($event, $new);
    }

    /** One of the form's polls, cut to what is kept, or null: not finished (no question, one choice), or no poll at all. */
    private function typedPoll(mixed $posted): ?PollInput
    {
        $typed = fn (mixed $text) => is_scalar($text) ? trim((string) $text) : '';
        $question = $typed($posted['question'] ?? '');
        $options = json_decode($typed($posted['options'] ?? ''), true);
        // A choice of "0" is a choice.
        $options = is_array($options) ? array_values(array_filter(array_map($typed, $options), fn ($option) => $option !== '')) : [];

        if ($question === '' || count($options) < 2) {
            return null;
        }

        return new PollInput(
            question: mb_substr($question, 0, self::QUESTION_LENGTH),
            options: array_map(fn ($option) => mb_substr($option, 0, self::OPTION_LENGTH), array_slice($options, 0, SuggestPollOption::MAX_OPTIONS)),
            allowUserOptions: ! empty($posted['allow_user_options']),
            requireOptionApproval: ! empty($posted['require_option_approval']),
        );
    }

    private function saveTicketPreset(SaveEventFormExtrasInput $input, Event $event, string $subdomain, ?User $actor): void
    {
        // "Save these tickets as a preset" (Tickets tab, bottom). Written to the event's OWN schedule,
        // not the one in the address, and only by whoever may change that schedule's presets: its
        // owner, or an editor while the team does not pick from presets (TicketPresets::mayEdit()).
        if ($input->fields->boolean('save_ticket_preset')) {
            $presetSchedule = (new EventSelling($event))->ticketingRole() ?? Role::subdomain($subdomain)->first();
            if ($presetSchedule && TicketPresets::mayEdit($actor, $presetSchedule)) {
                $stored = $event->fresh(['tickets', 'addons', 'promoCodes']);
                TicketPresets::saveFromEvent(
                    $presetSchedule,
                    $stored,
                    (string) $input->fields->input('ticket_preset_name', ''),
                    $input->fields->boolean('ticket_preset_default'),
                );
                // The webhook of this save names the preset the event stands on.
                $event->ticket_preset_id = $stored->ticket_preset_id;
                $event->syncOriginalAttribute('ticket_preset_id');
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

                // Used up once the save that stores it is, as a flyer is (EventPictures).
                AfterCommit::run(fn () => AiImageIssuance::consume($agendaUrl));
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

        // Only one that changes (none chosen is a setting of its own). The rows written so far point to the schedule, which holds its row
        // for others to read: two people saving events of one schedule could neither go on to write it.
        $stored = $settings ? (array) DB::table('roles')->where('id', $role->id)->first(array_keys($settings)) : [];
        $changed = array_filter($settings, fn (bool $on, string $column) => $stored[$column] === null || $on !== (bool) $stored[$column], ARRAY_FILTER_USE_BOTH);

        if ($changed) {
            $role->writeOperationalColumns($changed);
        }
    }

    /**
     * "Make this the schedule's default": the agenda prompt the form sent becomes it. A targeted
     * write for the reasons above, and because a save would ask the map service where the schedule is
     * while the event's rows are locked; so the text is cut here as the schedule's hook would.
     */
    private function saveAiPromptDefault(EventFields $fields, Role $role): void
    {
        if ($fields->input('save_ai_prompt_default')) {
            $role->writeOperationalColumns(['agenda_ai_prompt' => TextUtils::clamp(TextUtils::normalizeNewlines($fields->input('agenda_ai_prompt')), 500)]);
        }
    }
}
