<?php

namespace App\View\Events;

use App\Services\Participants\ParticipantBookings;

/**
 * What the Lineup (the Participants tab) of the event form starts from
 * (resources/js/pages/event-edit/EventLineup.vue): the participants on the event, or what a refused
 * save sent of them, what the picker offers, the booking details each row links to, whether
 * anything may be added, and the component's words. All of it goes into the page's data island; a
 * participant's own text reaches the page only through Vue's bindings.
 */
final class LineupEditor
{
    /** @var array<int, mixed> */
    private array $rows;

    /**
     * @param  array<int, mixed>|null  $selectedMembers  the participants on the event (EventFormPage)
     * @param  array<int, mixed>|null  $members  the owner's schedules and the bookings not on an event yet
     * @param  array<string, mixed>|\stdClass  $bookingLinks  each row's booking details, by its key
     */
    public function __construct(
        ?array $selectedMembers,
        private ?array $members,
        private array|\stdClass $bookingLinks,
        private bool $addingOff,
    ) {
        // A save the server refused gives the list back as it was being edited, not as it is
        // stored, when the tab was part of that post (its marker field).
        $selectedMembersNow = $selectedMembers ?? [];
        if (old('members_submitted')) {
            $knownMembers = collect($selectedMembers ?? [])->merge($members ?? [])->keyBy('id');
            $selectedMembersNow = [];
            foreach ((array) old('members', []) as $postedId => $postedMember) {
                $knownMember = (array) ($knownMembers->get((string) $postedId) ?? ['id' => (string) $postedId, 'user_id' => null, 'url' => null]);
                // Only an unclaimed participant's details are editable here; a claimed schedule's are its own.
                $selectedMembersNow[] = empty($knownMember['user_id']) ? array_merge($knownMember, [
                    'name' => (string) ($postedMember['name'] ?? ($knownMember['name'] ?? '')),
                    'email' => (string) ($postedMember['email'] ?? ''),
                    'phone' => (string) ($postedMember['phone'] ?? ''),
                    'youtube_url' => (string) ($postedMember['youtube_url'] ?? ''),
                ]) : $knownMember;
            }
        }
        $this->rows = $selectedMembersNow;
    }

    /** The participants on the event, or what a refused save sent. */
    public function rows(): array
    {
        return $this->rows;
    }

    public function setup(): array
    {
        return [
            'members' => $this->members ?? [],
            'bookingLinks' => $this->bookingLinks,
            'addingOff' => $this->addingOff,
            'pickerKeyPrefix' => ParticipantBookings::PICKER_KEY_PREFIX,
            'searchUrl' => url('/search-roles'),
            'words' => [
                'name' => __('messages.name'),
                'email' => __('messages.email'),
                'phone_number' => __('messages.phone_number'),
                'youtube_video_url' => __('messages.youtube_video_url'),
                'label_optional_suffix' => __('messages.label_optional_suffix'),
                'cancel' => __('messages.cancel'),
                'done' => __('messages.done'),
                'this_schedule' => __('messages.this_schedule'),
                'participant_booking_details' => __('messages.participant_booking_details'),
                'video_link' => __('messages.video_link'),
                'send_email_to_notify_them' => __('messages.send_email_to_notify_them'),
                'send_sms_to_notify_them' => __('messages.send_sms_to_notify_them'),
                'edit' => __('messages.edit'),
                'remove' => __('messages.remove'),
                'add_participant' => __('messages.add_participant'),
                'your_schedules' => __('messages.your_schedules'),
                'someone_new' => __('messages.someone_new'),
                'please_select' => __('messages.please_select'),
                'participant_booking_not_on_event' => __('messages.participant_booking_not_on_event'),
                'search' => __('messages.search'),
                'no_results_found' => __('messages.no_results_found'),
                'pick_from_your_schedules' => __('messages.pick_from_your_schedules'),
                'phone_or_video_link' => __('messages.phone_or_video_link'),
                'matching_schedules' => __('messages.matching_schedules'),
                'select' => __('messages.select'),
                'add' => __('messages.add'),
                'participant_picker_narrow' => __('messages.participant_picker_narrow'),
            ],
        ];
    }
}
