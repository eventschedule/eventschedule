<template>
    <div v-if="selectedMembers && selectedMembers.length > 0" class="event-list">
        <div v-for="member in selectedMembers" :key="member.id" class="event-list-row">
            <input type="hidden" v-bind:name="'members[' + member.id + '][email]'" v-bind:value="member.email" />
            <input type="hidden" v-bind:name="'members[' + member.id + '][phone]'" v-bind:value="member.phone" />
            <div v-show="editMemberId === member.id" class="w-full">
                <div class="event-grid2">
                    <div>
                        <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100">{{ words.name }}</label>
                        <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl mt-1 block w-full" dir="auto" autocomplete="off" v-bind:id="'edit_member_name_' + member.id"
                            v-bind:name="'members[' + member.id + '][name]'" type="text"
                            v-model="selectedMembers.find(m => m.id === member.id).name" v-bind:required="editMemberId === member.id"
                            @keydown.enter.prevent="editMember()">
                    </div>
                    <div v-if="! isBookingKey(member.id)">
                        <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100">{{ words.email }} <span class="font-normal text-gray-600 dark:text-gray-400">{{ words.label_optional_suffix }}</span></label>
                        <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl mt-1 block w-full" dir="auto" autocomplete="off" v-bind:id="'edit_member_email_' + member.id"
                            v-bind:name="'members[' + member.id + '][email]'" type="email"
                            v-model="selectedMembers.find(m => m.id === member.id).email" @keydown.enter.prevent="editMember()">
                    </div>
                    <div v-show="! isBookingKey(member.id)">
                        <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100">{{ words.phone_number }} <span class="font-normal text-gray-600 dark:text-gray-400">{{ words.label_optional_suffix }}</span></label>
                        <input type="tel" :id="'edit_member_phone_' + member.id" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"
                            @keydown.enter.prevent="editMember()" autocomplete="off" />
                    </div>
                    <div>
                        <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100">{{ words.youtube_video_url }} <span class="font-normal text-gray-600 dark:text-gray-400">{{ words.label_optional_suffix }}</span></label>
                        <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl mt-1 block w-full" dir="auto" autocomplete="off" v-bind:id="'edit_member_youtube_url_' + member.id"
                            v-bind:name="'members[' + member.id + '][youtube_url]'" type="url"
                            v-model="selectedMembers.find(m => m.id === member.id).youtube_url" @keydown.enter.prevent="editMember()">
                    </div>
                </div>
                <div class="mt-3 flex items-center gap-3">
                    <button type="button" class="event-link event-link-quiet" @click="cancelEditMember()">{{ words.cancel }}</button>
                    <button type="button" class="ap-btn-sm ap-secondary-btn inline-flex items-center justify-center px-4 py-2 border border-[rgb(var(--ap-border-strong))] dark:border-gray-600 rounded-xl font-semibold text-sm text-gray-900 dark:text-gray-200 focus:outline-none disabled:opacity-25 transition-all duration-200" @click="editMember()">{{ words.done }}</button>
                </div>
            </div>
            <div v-show="editMemberId !== member.id" class="flex items-center gap-3 w-full min-w-0">
                <span class="event-avatar" aria-hidden="true" v-text="(member.name || '?').trim().charAt(0).toUpperCase()"></span>
                <div class="min-w-0 flex-1">
                    <div class="event-list-name truncate">
                        <a v-if="member.url" :href="member.url" target="_blank" class="hover:underline">{{ member.name }}</a>
                        <template v-else>{{ member.name }}</template>
                        <span class="event-chip" v-if="roleIsTalent && member.id === roleEncodedId">{{ words.this_schedule }}</span>
                    </div>
                    <!-- This schedule's private booking details about them (the Participants tab), in a
                         new tab so the event's unsaved edits stay where they are. -->
                    <div class="event-list-sub" v-if="participantBookingLinks[member.id]">
                        <a :href="participantBookingLinks[member.id].url" target="_blank" class="event-link">{{ words.participant_booking_details }}</a>
                        <template v-if="participantBookingLinks[member.id].files > 0">
                            <span aria-hidden="true"> · </span>
                            <a :href="participantBookingLinks[member.id].url + '#participant-items-app'" target="_blank" class="event-link" v-text="participantBookingLinks[member.id].filesLabel"></a>
                        </template>
                    </div>
                    <div class="event-list-sub truncate" v-if="! (roleIsTalent && member.id === roleEncodedId) && (member.email || member.phone || member.youtube_url)">
                        <a v-if="member.email" :href="'mailto:' + member.email" class="hover:underline">{{ member.email }}</a>
                        <template v-else-if="member.phone">{{ member.phone }}</template>
                        <template v-if="member.youtube_url"><span v-if="member.email || member.phone" aria-hidden="true"> · </span><a :href="member.youtube_url" target="_blank" class="hover:underline">{{ words.video_link }}</a></template>
                    </div>
                    <div v-if="((member.id && member.id.toString().startsWith('new_')) || (!member.user_id)) && ((member.email && isHosted) || (member.phone && smsConfigured))" class="mt-1.5">
                        <div class="flex items-center">
                            <template v-if="member.email && isHosted">
                                <input type="checkbox" :id="'send_email_to_member_' + member.id" :name="'send_email_to_members[' + member.email + ']'" v-model="sendEmailToMembers[member.email]"
                                    class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300 rounded">
                                <label :for="'send_email_to_member_' + member.id" class="ms-2 block text-sm text-gray-700 dark:text-gray-300">{{ words.send_email_to_notify_them }}</label>
                            </template>
                            <template v-else-if="member.phone && smsConfigured && ! String(member.phone).trim().startsWith('+1')">
                                <input type="checkbox" :id="'send_sms_to_member_' + member.id" :name="'send_sms_to_members[' + member.phone + ']'" v-model="sendSmsToMembers[member.phone]"
                                    class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300 rounded">
                                <label :for="'send_sms_to_member_' + member.id" class="ms-2 block text-sm text-gray-700 dark:text-gray-300">{{ words.send_sms_to_notify_them }}</label>
                            </template>
                        </div>
                    </div>
                </div>
                <div class="event-list-actions">
                    <button v-if="! setup.addingOff && !member.user_id" @click="editMember(member)" type="button" class="event-link">{{ words.edit }}</button>
                    <button v-if="!(roleIsTalent && member.id === roleEncodedId)" @click="removeMember(member)" type="button" class="event-link is-danger">{{ words.remove }}</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Remove-only while the owning schedule has adding performers off (setup.addingOff): the
         ones already on the event can be taken off, and nothing adds one. The page says so under
         this list. -->
    <div v-if="! setup.addingOff && !showMemberTypeRadio" class="mt-3">
        <button type="button" @click="showAddMemberForm" class="event-link">+ {{ words.add_participant }}</button>
    </div>

    <!-- v-show, never v-if: the phone field inside is wired once on mount. Disabled while it is
         closed, so what it holds is never validated when the event is saved. -->
    <fieldset v-if="! setup.addingOff" v-show="showMemberTypeRadio" :disabled="! showMemberTypeRadio" class="event-fieldset event-add-box">
        <div v-if="memberType === 'use_existing' && filteredMembers.length > 0">
            <div class="flex items-center justify-between gap-3">
                <label :for="memberPickerIsSearch ? 'member_combobox' : 'selected_member'" class="block font-medium text-sm text-gray-700 dark:text-gray-300">{{ words.your_schedules }}</label>
                <button type="button" class="event-link" @click="memberType = 'create_new'">{{ words.someone_new }}</button>
            </div>
            <!-- A short list is a native dropdown, the better control on a phone. Past 15 schedules
                 (memberPickerSearchFrom) it is a search box over the same list, browsable while
                 empty. The count is the list as the page was drawn, never what is left to pick, or
                 the control would change under the person picking. Bookings not on an event yet
                 (the Participants tab) are their own group. -->
            <select v-if="! memberPickerIsSearch" v-model="selectedMember" @change="addExistingMember" id="selected_member" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                <option value="" disabled selected>{{ words.please_select }}</option>
                <option v-for="member in filteredPeople" :key="member.id" :value="member">
                    {{ member.name }} <template v-if="member.email">({{ member.email }})</template>
                </option>
                <optgroup v-if="filteredBookings.length" :label="words.participant_booking_not_on_event">
                    <option v-for="member in filteredBookings" :key="member.id" :value="member">{{ member.name }}</option>
                </optgroup>
            </select>
            <div v-else class="member-combobox">
                <input id="member_combobox" type="text" role="combobox" aria-autocomplete="list" autocomplete="off" data-no-dirty
                    :aria-expanded="memberComboOpen && memberComboShown.length ? 'true' : 'false'" aria-controls="member_combobox_list"
                    :aria-activedescendant="memberComboActive >= 0 ? 'member_combo_opt_' + memberComboActive : null"
                    v-model="memberComboQuery" :placeholder="words.search"
                    @focus="memberComboOpen = true" @click="memberComboOpen = true" @input="memberComboInput"
                    @keydown.down.prevent="memberComboMove(1)" @keydown.up.prevent="memberComboMove(-1)"
                    @keydown.enter.prevent="memberComboEnter" @keydown.escape.prevent="memberComboEscape"
                    @blur="memberComboOpen = false"
                    class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                <ul id="member_combobox_list" role="listbox" class="member-combobox-list" v-show="memberComboOpen && memberComboShown.length" :aria-label="words.your_schedules">
                    <li v-for="(member, index) in memberComboShown" :key="member.id" :id="'member_combo_opt_' + index" role="option"
                        :aria-selected="index === memberComboActive ? 'true' : 'false'"
                        :class="{ 'is-active': index === memberComboActive }"
                        @mousedown.prevent="memberComboPick(member)">
                        <bdi v-text="member.name"></bdi>
                        <span v-if="member.is_booking" class="event-chip">{{ words.participant_booking_not_on_event }}</span>
                    </li>
                </ul>
                <p class="event-hint mt-1" v-if="memberComboOpen && memberComboQuery && ! memberComboMatches.length">{{ words.no_results_found }}</p>
                <p class="event-hint mt-1" v-if="memberComboOpen && memberComboMore > 0" v-text="memberComboMoreText"></p>
            </div>
            <div class="mt-3" v-if="selectedMembers.length > 0">
                <button type="button" class="event-link event-link-quiet" @click="cancelAddMember">{{ words.cancel }}</button>
            </div>
        </div>

        <div v-show="memberType === 'create_new' || filteredMembers.length === 0">
            <div class="event-grid2">
                <div>
                    <div class="flex items-center justify-between gap-3">
                        <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100" for="member_name">{{ words.name }}</label>
                    </div>
                    <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl mt-1 block w-full" dir="auto" autocomplete="off" id="member_name" @keydown.enter.prevent="addMember"
                        v-model="memberName" type="text">
                </div>
                <div>
                    <div class="flex items-center justify-between gap-3">
                        <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100" for="member_email">{{ words.email }} <span class="font-normal text-gray-600 dark:text-gray-400">{{ words.label_optional_suffix }}</span></label>
                        <button type="button" class="event-link" v-if="filteredMembers.length > 0" @click="memberType = 'use_existing'">{{ words.pick_from_your_schedules }}</button>
                    </div>
                    <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl mt-1 block w-full" dir="auto" autocomplete="off" id="member_email" type="email"
                        @keydown.enter.prevent="addMember" @blur="searchMembers" v-model="memberEmail">
                </div>
            </div>
            <div class="event-links" v-if="! memberMoreOpen && ! memberYoutubeUrl">
                <button type="button" class="event-link" @click="memberMoreOpen = true">+ {{ words.phone_or_video_link }}</button>
            </div>
            <div class="event-grid2 mt-3" v-show="memberMoreOpen || memberYoutubeUrl">
                <div>
                    <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100" for="member_phone_input">{{ words.phone_number }} <span class="font-normal text-gray-600 dark:text-gray-400">{{ words.label_optional_suffix }}</span></label>
                    <input type="hidden" v-model="memberPhone">
                    <input type="tel" id="member_phone_input" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"
                        @keydown.enter.prevent="addMember" autocomplete="off" />
                </div>
                <div>
                    <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100" for="member_youtube_url">{{ words.youtube_video_url }} <span class="font-normal text-gray-600 dark:text-gray-400">{{ words.label_optional_suffix }}</span></label>
                    <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl mt-1 block w-full" dir="auto" autocomplete="off" id="member_youtube_url" @keydown.enter.prevent="addMember"
                        v-model="memberYoutubeUrl" type="url">
                </div>
            </div>

            <div v-if="(memberEmail && isHosted) || (memberPhone && smsConfigured)" class="mt-3">
                <div class="flex items-center">
                    <template v-if="memberEmail && isHosted">
                        <input id="send_email_to_new_member" type="checkbox" v-model="sendEmailToNewMember"
                            class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300 rounded">
                        <label for="send_email_to_new_member" class="ms-2 block text-sm text-gray-700 dark:text-gray-300">{{ words.send_email_to_notify_them }}</label>
                    </template>
                    <template v-else-if="memberPhone && smsConfigured">
                        <input id="send_sms_to_new_member" type="checkbox" v-model="sendSmsToNewMember"
                            class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300 rounded">
                        <label for="send_sms_to_new_member" class="ms-2 block text-sm text-gray-700 dark:text-gray-300">{{ words.send_sms_to_notify_them }}</label>
                    </template>
                </div>
            </div>

            <div v-if="memberSearchResults.length" class="mt-3">
                <p class="event-group-label">{{ words.matching_schedules }}</p>
                <div class="event-list">
                    <div v-for="member in memberSearchResults" :key="member.id" class="event-list-row is-centered">
                        <span class="event-avatar" aria-hidden="true" v-text="(member.name || '?').trim().charAt(0).toUpperCase()"></span>
                        <div class="min-w-0 flex-1">
                            <div class="event-list-name truncate"><a :href="member.url" target="_blank" class="hover:underline">{{ member.name }}</a></div>
                            <div class="event-list-sub truncate" v-if="member.email">{{ member.email }}</div>
                        </div>
                        <button type="button" class="ap-btn-sm ap-secondary-btn inline-flex items-center justify-center px-4 py-2 border border-[rgb(var(--ap-border-strong))] dark:border-gray-600 rounded-xl font-semibold text-sm text-gray-900 dark:text-gray-200 focus:outline-none disabled:opacity-25 transition-all duration-200" @click="selectMember(member)">{{ words.select }}</button>
                    </div>
                </div>
            </div>

            <div class="mt-4 flex items-center gap-3">
                <button v-if="selectedMembers.length > 0" type="button" class="event-link event-link-quiet" @click="cancelAddMember">{{ words.cancel }}</button>
                <button type="button" class="ap-btn-sm ap-secondary-btn inline-flex items-center justify-center px-4 py-2 border border-[rgb(var(--ap-border-strong))] dark:border-gray-600 rounded-xl font-semibold text-sm text-gray-900 dark:text-gray-200 focus:outline-none disabled:opacity-25 transition-all duration-200" id="add-member-btn" @click="addMember">{{ words.add }}</button>
            </div>
        </div>
    </fieldset>
</template>

<script setup>
// The Lineup (the Participants tab) of the event form (event/edit), drawn on the form's own Vue
// app (tools/vite-page-vue.mjs). The participants are the form's and are edited here in place,
// because its tabs, its save bar, the copied-lineup notice and the event's name read them. The
// rest is the tab's own: the add form (Save adds what is typed in it and not added, through
// pendingMember and addMember below), each row's edit, the picker and the search by address or
// number. App\View\Events\LineupEditor says the words, what the picker offers and whether
// anything may be added.
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue';
import * as phoneInputs from './phone.js';

const props = defineProps({
    selectedMembers: { type: Array, required: true },
    setup: { type: Object, required: true },
    roleIsTalent: { type: Boolean, default: false },
    roleEncodedId: { type: String, default: '' },
    isHosted: { type: Boolean, default: false },
    smsConfigured: { type: Boolean, default: false },
});

// A participant added, which fires no `input` for the form to hear.
const emit = defineEmits(['changed']);

const words = props.setup.words;
const members = props.setup.members;
// This schedule's booking details about the participants already on the event, by their encoded
// id: a row links to them (EventController, ParticipantDirectory).
const participantBookingLinks = props.setup.bookingLinks;
const memberPickerSearchFrom = 15;

const memberMoreOpen = ref(false);
const memberComboQuery = ref('');
const memberComboOpen = ref(false);
const memberComboActive = ref(-1);
const memberType = ref('use_existing');
const memberSearchResults = ref([]);
const selectedMember = ref("");
const editMemberId = ref("");
const editMemberOriginalPhone = ref("");
const editMemberSnapshot = ref(null);
const editMemberOriginalEmail = ref("");
const memberEmail = ref("");
const memberName = ref("");
const memberPhone = ref("");
const memberYoutubeUrl = ref("");
const showMemberTypeRadio = ref(props.selectedMembers.length === 0);
const sendEmailToMembers = reactive({});
const sendEmailToNewMember = ref(false);
const sendSmsToMembers = reactive({});
const sendSmsToNewMember = ref(false);
// The add form's phone field and a row's, while it is being edited (./phone.js).
const phoneInputInstances = {};
let phoneSearchTimeout = null;

function initPhoneInput(inputId, callback, initialValue) {
    phoneInputs.initPhoneInput(phoneInputInstances, inputId, callback, initialValue);
}

function destroyPhoneInput(inputId) {
    phoneInputs.destroyPhoneInput(phoneInputInstances, inputId);
}

const filteredMembers = computed(() => {
    return members.filter(member => !props.selectedMembers.some(selected => selected.id === member.id));
});

const filteredPeople = computed(() => {
    return filteredMembers.value.filter(member => ! member.is_booking);
});

const filteredBookings = computed(() => {
    return filteredMembers.value.filter(member => member.is_booking);
});

// The list as the page was drawn, never what is left to pick: picking one would otherwise
// turn the search box back into a dropdown under the person using it.
const memberPickerIsSearch = computed(() => {
    return members.length > memberPickerSearchFrom;
});

const memberComboMatches = computed(() => {
    const query = (memberComboQuery.value || '').trim().toLocaleLowerCase();
    const list = filteredPeople.value.concat(filteredBookings.value);
    return query ? list.filter(member => (member.name || '').toLocaleLowerCase().includes(query)) : list;
});

const memberComboShown = computed(() => {
    return memberComboMatches.value.slice(0, 50);
});

const memberComboMore = computed(() => {
    return Math.max(0, memberComboMatches.value.length - 50);
});

const memberComboMoreText = computed(() => {
    const n = memberComboMore.value;
    return words.participant_picker_narrow.replace(':count', n.toLocaleString());
});

// Something typed into the add form and not added yet. The form shows for "someone new" and
// also when there is nobody to pick from, which leaves memberType on its first value.
const pendingMember = computed(() => {
    return !! (showMemberTypeRadio.value &&
      (memberType.value === 'create_new' || filteredMembers.value.length === 0) &&
      (memberName.value.trim() || memberEmail.value.trim() || memberPhone.value.trim() || memberYoutubeUrl.value.trim()));
});

function searchMembers() {
    if (! memberEmail.value) {
      return;
    }

    const emailInput = document.getElementById('member_email');

    if (!emailInput.checkValidity()) {
      emailInput.reportValidity();
      return;
    }

    searchMember(memberEmail.value);
}

function searchByPhone() {
    if (!memberPhone.value || memberPhone.value.length < 8) {
      return;
    }

    searchMember(memberPhone.value);
}

function searchMember(search) {
    fetch(`${props.setup.searchUrl}?type=member&search=${encodeURIComponent(search)}`, {
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json',
      }
    })
    .then(response => {
      if (!response.ok) throw new Error('Request failed');
      return response.json();
    })
    .then(data => {
      memberSearchResults.value = data;
    })
    .catch(error => {
      console.error('Error searching members:', error);
    });
}

function selectMember(member) {
    if (! props.selectedMembers.some(m => m.id === member.id)) {
      props.selectedMembers.push(member);
      if (!member.user_id) {
        if (member.email) {
          sendEmailToMembers[member.email] = false;
        } else if (member.phone) {
          sendSmsToMembers[member.phone] = false;
        }
      }
    }
    memberSearchResults.value = [];
    memberEmail.value = "";
    memberName.value = "";
    memberPhone.value = "";
    memberYoutubeUrl.value = "";
    sendEmailToNewMember.value = false;
    sendSmsToNewMember.value = false;
    clearNewMemberPhone();
    memberMoreOpen.value = false;
    showMemberTypeRadio.value = false;
}

function removeMember(member) {
    if (props.roleIsTalent && member.id === props.roleEncodedId) {
      return;
    }
    if (editMemberId.value === member.id) {
      destroyPhoneInput('edit_member_phone_' + member.id);
      editMemberId.value = "";
    }
    // In place: the list is the form's.
    const kept = props.selectedMembers.filter(m => m.id !== member.id);
    props.selectedMembers.splice(0, props.selectedMembers.length, ...kept);
    // Remove from sendEmailToMembers/sendSmsToMembers
    if (member.email && sendEmailToMembers[member.email] !== undefined) {
      delete sendEmailToMembers[member.email];
    }
    if (member.phone && sendSmsToMembers[member.phone] !== undefined) {
      delete sendSmsToMembers[member.phone];
    }
    if (props.selectedMembers.length === 0) {
      showMemberTypeRadio.value = true;
    }
}

function migrateEditedMemberPreferences() {
    var editedMember = props.selectedMembers.find(m => m.id === editMemberId.value);
    if (!editedMember) return;
    if (editMemberOriginalPhone.value && editedMember.phone !== editMemberOriginalPhone.value) {
      if (sendSmsToMembers[editMemberOriginalPhone.value] !== undefined) {
        if (editedMember.phone) {
          sendSmsToMembers[editedMember.phone] = sendSmsToMembers[editMemberOriginalPhone.value];
        }
        delete sendSmsToMembers[editMemberOriginalPhone.value];
      }
    }
    if (editMemberOriginalEmail.value && editedMember.email !== editMemberOriginalEmail.value) {
      if (sendEmailToMembers[editMemberOriginalEmail.value] !== undefined) {
        if (editedMember.email) {
          sendEmailToMembers[editedMember.email] = sendEmailToMembers[editMemberOriginalEmail.value];
        }
        delete sendEmailToMembers[editMemberOriginalEmail.value];
      }
    }
}

function editMember(member) {
    if (member) {
      if (editMemberId.value && editMemberId.value !== member.id) {
        closeMemberEdit();
      }
      // The add form closes for the edit, unless something is typed into it: that stays, and
      // Save still adds it.
      if (! pendingMember.value) {
        showMemberTypeRadio.value = false;
      }
      editMemberId.value = member.id;
      editMemberSnapshot.value = { name: member.name, email: member.email, phone: member.phone, youtube_url: member.youtube_url };
      editMemberOriginalPhone.value = member.phone || "";
      editMemberOriginalEmail.value = member.email || "";
      nextTick(() => {
        const memberNameInput = document.getElementById(`edit_member_name_${member.id}`);
        if (memberNameInput) {
          memberNameInput.focus();
        }
        var editPhoneId = 'edit_member_phone_' + member.id;
        var memberData = props.selectedMembers.find(m => m.id === member.id);
        initPhoneInput(editPhoneId, (number) => { memberData.phone = number; }, memberData.phone);
      });
    } else {
       const memberNameInput = document.getElementById(`edit_member_name_${editMemberId.value}`);
       if (memberNameInput && !memberNameInput.checkValidity()) {
        memberNameInput.reportValidity();
        return;
      }

      const emailInput = document.getElementById(`edit_member_email_${editMemberId.value}`);
      if (emailInput && emailInput.value && !emailInput.checkValidity()) {
        emailInput.reportValidity();
        return;
      }

      const youtubeInput = document.getElementById(`edit_member_youtube_url_${editMemberId.value}`);
      if (youtubeInput && youtubeInput.value && !youtubeInput.checkValidity()) {
        youtubeInput.reportValidity();
        return;
      }

      closeMemberEdit();
    }
}

// Close the row being edited, keeping what was typed. A name left empty goes back to what it
// was: the field is only required while its row is open, so an empty one could be posted by
// pressing another row's Edit.
function closeMemberEdit() {
    var member = props.selectedMembers.find(m => m.id === editMemberId.value);
    if (member && ! (member.name || '').trim() && editMemberSnapshot.value) {
      member.name = editMemberSnapshot.value.name;
    }
    migrateEditedMemberPreferences();
    destroyPhoneInput('edit_member_phone_' + editMemberId.value);
    editMemberId.value = "";
    editMemberSnapshot.value = null;
}

// Leave the row being edited as it was before Edit was pressed.
function cancelEditMember() {
    var member = props.selectedMembers.find(m => m.id === editMemberId.value);
    if (member && editMemberSnapshot.value) {
      Object.assign(member, editMemberSnapshot.value);
    }
    destroyPhoneInput('edit_member_phone_' + editMemberId.value);
    editMemberId.value = "";
    editMemberSnapshot.value = null;
}

function isBookingKey(id) {
    return typeof id === 'string' && id.indexOf(props.setup.pickerKeyPrefix) === 0;
}

function memberComboMove(step) {
    const count = memberComboShown.value.length;
    if (! count) {
      return;
    }
    memberComboOpen.value = true;
    memberComboActive.value = (memberComboActive.value + step + count) % count;
}

// Typing highlights the first match, so Enter takes what is shown highlighted; an empty
// box highlights nothing.
function memberComboInput() {
    memberComboOpen.value = true;
    memberComboActive.value = (memberComboQuery.value || '').trim() && memberComboShown.value.length ? 0 : -1;
}

// Enter adds only the highlighted schedule: in an empty box, or after Escape, it adds nothing.
function memberComboEnter() {
    if (memberComboOpen.value && memberComboActive.value >= 0) {
      memberComboPick();
    }
}

function memberComboEscape() {
    if (memberComboOpen.value) {
      memberComboOpen.value = false;
    } else {
      memberComboQuery.value = '';
    }
    memberComboActive.value = -1;
}

// Taken on the explicit choice (a click or Enter), never on the box's input.
function memberComboPick(member) {
    const chosen = member || memberComboShown.value[memberComboActive.value];
    if (! chosen) {
      return;
    }
    selectedMember.value = chosen;
    addExistingMember();
    memberComboQuery.value = '';
    memberComboActive.value = -1;
    memberComboOpen.value = false;
}

function addExistingMember() {
    if (selectedMember.value && !props.selectedMembers.some(m => m.id === selectedMember.value.id)) {
      props.selectedMembers.push(selectedMember.value);
      // Initialize sendEmailToMembers/sendSmsToMembers for selected member
      if (!selectedMember.value.user_id) {
        if (selectedMember.value.email) {
          sendEmailToMembers[selectedMember.value.email] = false;
        } else if (selectedMember.value.phone) {
          sendSmsToMembers[selectedMember.value.phone] = false;
        }
      }
      nextTick(() => {
        selectedMember.value = "";
      });
      showMemberTypeRadio.value = false;
    }
}

function addMember() {
    // Check if name is empty (since we can't use HTML required attribute)
    if (!memberName.value.trim()) {
      const nameInput = document.getElementById('member_name');
      nameInput.focus();
      return false;
    }

    const nameInput = document.getElementById('member_name');
    if (!nameInput.checkValidity()) {
      nameInput.reportValidity();
      return false;
    }

    const emailInput = document.getElementById('member_email');
    if (!emailInput.checkValidity()) {
      emailInput.reportValidity();
      return false;
    }

    const youtubeInput = document.getElementById('member_youtube_url');
    if (youtubeInput && youtubeInput.value && !youtubeInput.checkValidity()) {
      youtubeInput.reportValidity();
      return false;
    }

    const newMember = {
      id: 'new_' + Date.now(),
      name: memberName.value,
      email: memberEmail.value,
      phone: memberPhone.value,
      youtube_url: memberYoutubeUrl.value,
    };

    props.selectedMembers.push(newMember);
    // Initialize sendEmailToMembers/sendSmsToMembers for new member using the checkbox value
    if (newMember.email) {
      sendEmailToMembers[newMember.email] = sendEmailToNewMember.value;
    } else if (newMember.phone) {
      sendSmsToMembers[newMember.phone] = sendSmsToNewMember.value;
    }
    memberSearchResults.value = [];
    memberName.value = "";
    memberEmail.value = "";
    memberPhone.value = "";
    memberYoutubeUrl.value = "";
    sendEmailToNewMember.value = false;
    sendSmsToNewMember.value = false;
    clearNewMemberPhone();
    memberMoreOpen.value = false;
    showMemberTypeRadio.value = false;
    emit('changed');

    return true;
}

// The add form's phone field is wired once and kept (it sits under v-show): emptied, never
// destroyed. Destroying and rewiring it per state is how it came to be unwired in three.
function clearNewMemberPhone() {
    var instance = phoneInputInstances['member_phone_input'];
    if (instance) {
      instance.iti.setNumber('');
    }
    memberPhone.value = "";
}

function setFocusBasedOnMemberType() {
    nextTick(() => {
      if (memberType.value === 'create_new') {
        const nameInput = document.getElementById('member_name');
        if (nameInput) {
          nameInput.focus();
        }
      }
    });
}

function cancelAddMember() {
    memberName.value = "";
    memberEmail.value = "";
    memberYoutubeUrl.value = "";
    memberSearchResults.value = [];
    sendEmailToNewMember.value = false;
    sendSmsToNewMember.value = false;
    clearNewMemberPhone();
    memberMoreOpen.value = false;
    showMemberTypeRadio.value = false;
}

function showAddMemberForm() {
    if (editMemberId.value) {
      closeMemberEdit();
    }
    showMemberTypeRadio.value = true;
    if (filteredMembers.value.length === 0) {
      memberType.value = 'create_new';
    }
    setFocusBasedOnMemberType();
}

watch(memberType, () => {
    memberSearchResults.value = [];
    setFocusBasedOnMemberType();
});

watch(memberPhone, (newValue) => {
    clearTimeout(phoneSearchTimeout);
    if (newValue && newValue.length >= 8) {
      phoneSearchTimeout = setTimeout(() => {
        searchByPhone();
      }, 400);
    }
});

watch(() => props.selectedMembers, (newValue, oldValue) => {
    // Clean up sendEmailToMembers/sendSmsToMembers for removed members
    if (oldValue && Array.isArray(oldValue)) {
      oldValue.forEach(oldMember => {
        const newMember = newValue.find(m => m.id === oldMember.id);
        if (!newMember) {
          if (oldMember.email && sendEmailToMembers[oldMember.email] !== undefined) {
            delete sendEmailToMembers[oldMember.email];
          }
          if (oldMember.phone && sendSmsToMembers[oldMember.phone] !== undefined) {
            delete sendSmsToMembers[oldMember.phone];
          }
        }
      });
    }
}, { deep: true });

// Initialize sendEmailToMembers/sendSmsToMembers for existing selectedMembers
props.selectedMembers.forEach(member => {
    if ((member.id && member.id.toString().startsWith('new_')) || !member.user_id) {
      if (member.email) {
        sendEmailToMembers[member.email] = false;
      } else if (member.phone) {
        sendSmsToMembers[member.phone] = false;
      }
    }
});

// The add form's phone field, wired once: its element is always on the page.
onMounted(() => {
    nextTick(() => initPhoneInput('member_phone_input', (number) => { memberPhone.value = number; }));
});

// The form's Save adds what is typed into the add form and not added yet (validateForm); the
// browser tests open the form and read it here.
defineExpose({ pendingMember, memberName, memberEmail, addMember, showAddMemberForm, phoneInputInstances });
</script>
