<x-app-admin-layout>
    {{-- Booking details: what this schedule's team keeps about one of the people on its events
         (ParticipantBookingController::show()). Private to the team: the participant never sees
         it. A viewer's page has no contacts and no notes, and only the files and links an owner
         or admin marked for them. Everybody's own text is printed as text, with v-pre, names in
         <bdi>; the one Vue mount (the files) starts only on its data-vue-root element. --}}
    @php
        $here = ['subdomain' => $role->subdomain, 'by' => $by, 'ref' => $ref];
        $name = $participant?->name ?: $booking?->name;
        $takenDown = (bool) $participant?->is_deleted;
        $runsIt = $participant && ! $takenDown && auth()->user()->isEditor($participant->subdomain);
        $nobodyRuns = $participant && ! $takenDown && \App\Services\Participants\ParticipantBookings::nobodyRuns($participant);
        $publicLinks = $participant && ! $takenDown ? $participant->decodeLinks('social_links') : [];
        $publicVideo = $participant && ! $takenDown ? ($participant->decodeLinks('youtube_links')[0] ?? null) : null;
        $publicText = $participant && ! $takenDown ? trim(strip_tags((string) $participant->description_html)) : '';
        $contacts = old('contacts', $booking
            ? $booking->contacts->map(fn ($c) => $c->only(['label', 'name', 'organisation', 'email_address', 'phone', 'website']))->all()
            : ($suggestedContact ? [$suggestedContact] : []));
        if ($contacts === []) {
            $contacts = [['label' => '', 'name' => '', 'organisation' => '', 'email_address' => '', 'phone' => '', 'website' => '']];
        }
        $zone = $role->timezone ?: config('app.timezone');
        $clock = $role->use_24_hour_time ? 'H:i' : 'g:i A';

        // Labels offered for a file or a link: the kind of schedule decides the first few.
        $fileLabels = $role->isVenue()
            ? ['participant_booking_label_tech_rider', 'participant_booking_label_hospitality_rider', 'participant_booking_label_stage_plot', 'participant_booking_label_input_list', 'participant_booking_label_contract']
            : ['participant_booking_label_bio', 'participant_booking_label_headshot', 'participant_booking_label_slides', 'participant_booking_label_contract'];
        $fileLabels = array_map(fn ($k) => __('messages.'.$k), array_merge($fileLabels, ['participant_booking_label_press_kit']));
        $linkLabels = array_merge($fileLabels, ['Instagram', 'Facebook', 'Spotify', 'YouTube', 'TikTok', 'SoundCloud', 'Bandcamp', 'Linktree', __('messages.website')]);
        $contactLabels = array_map(fn ($k) => __('messages.'.$k), ['participant_booking_label_booking_contact', 'participant_booking_label_agent', 'participant_booking_label_manager', 'participant_booking_label_tour_manager', 'participant_booking_label_sound', 'participant_booking_label_assistant']);

        $itemPayloads = $booking
            ? $items->map(fn ($item) => \App\Http\Controllers\ParticipantBookingController::itemPayload($role, $booking, $item, $editor))->values()->all()
            : [];
        $islandConfig = [
            'editor' => $editor,
            'canUpload' => $canUpload,
            'hasViewers' => $hasViewers,
            'maxBytes' => $maxUploadBytes,
            'maxLabel' => round($maxUploadBytes / 1048576, 1).' MB',
            'addUrl' => route('participant_booking.add_item', $here),
            'items' => $itemPayloads,
            'fileLabels' => $fileLabels,
            'linkLabels' => $linkLabels,
            'subscribeUrl' => route('role.subscribe', ['subdomain' => $role->subdomain, 'tier' => 'pro', 'source' => 'participants']),
            // Only the owner can buy the plan (SubscriptionController); an admin's lock is a label.
            'canUpgrade' => auth()->id() == $role->user_id,
            'strings' => [
                'tooLarge' => __('messages.participant_booking_too_large_named'),
                'removed' => __('messages.participant_booking_removed'),
                'undo' => __('messages.undo'),
                'uploaded' => __('messages.participant_booking_uploaded_named'),
                'removeFailed' => __('messages.participant_booking_remove_failed'),
                'failed' => __('messages.participant_booking_upload_failed'),
                'labelRequired' => __('messages.participant_booking_label_required'),
            ],
        ];
    @endphp

    <div class="page-shell">
        <x-page-header :title="$name" :lead="__('messages.participant_booking_card_lead')"
                       :back="$back" :back-label="__('messages.participants')"
                       :image="$participant && ! $takenDown ? $participant->profile_image_url : null" />

        @if ($nextEvent)
        {{-- The soonest coming occurrence (ParticipantBookingController::nextHere()), in the
             event's own zone. --}}
        <p class="participant-sub mb-4">
            {{ __('messages.participant_booking_next_here', ['date' => $nextDate->translatedFormat('D j M')]) }}
            <bdi dir="ltr">{{ $nextDate->format($clock) }}</bdi>
            <bdi v-pre>{{ $nextEvent->translatedName() }}</bdi>
        </p>
        @endif

        <div class="page-stack">
            {{-- 1. Their public page: read here, never written from here. --}}
            <x-page-card :title="__('messages.participant_booking_public_page')">
                @if (! $participant)
                <p class="participant-sub">{{ __('messages.participant_booking_not_on_event_long') }}</p>
                @elseif ($takenDown)
                <p class="participant-sub">{{ __('messages.participant_booking_state_taken_down') }}</p>
                @else
                <p class="participant-sub mb-3">
                    @if ($runsIt)
                    {{ __('messages.participant_booking_state_you_run') }}
                    <a class="event-link" href="{{ route('role.edit', ['subdomain' => $participant->subdomain]) }}">{{ __('messages.edit') }}</a>
                    @elseif ($nobodyRuns)
                    {{ __('messages.participant_booking_state_unclaimed') }}
                    @else
                    {{ __('messages.participant_booking_state_claimed') }}
                    @endif
                </p>
                <div class="page-kv">
                    <x-link href="{{ $participant->getGuestUrl(true) }}" target="_blank"><bdi v-pre>{{ $participant->name }}</bdi></x-link>
                    @if ($participant->website)
                    <x-link href="{{ $participant->website }}" target="_blank"><bdi dir="ltr" v-pre>{{ preg_replace('#^https?://#', '', rtrim($participant->website, '/')) }}</bdi></x-link>
                    @endif
                    @foreach ($publicLinks as $link)
                    <x-link href="{{ $link->url }}" target="_blank"><bdi v-pre>{{ $link->name ?? preg_replace('#^https?://#', '', $link->url) }}</bdi></x-link>
                    @endforeach
                    @if ($publicVideo)
                    <x-link href="{{ $publicVideo->url }}" target="_blank">{{ __('messages.participant_booking_video') }}</x-link>
                    @endif
                </div>
                @if ($publicText !== '')
                <p class="participant-public-text" v-pre>{{ \Illuminate\Support\Str::limit($publicText, 400) }}</p>
                @endif
                @endif

                @if ($editor && $booking && ! $booking->participant_id)
                {{-- Not on an event yet: point it at somebody on the list. --}}
                @php
                    $linkable = \App\Services\Participants\ParticipantDirectory::page($role, '', 'name', 1, false, false);
                @endphp
                @if (count(array_filter($linkable['rows'], fn ($r) => $r['participant_id'] && ! $r['booking_id'])))
                <form method="POST" action="{{ route('participant_booking.act', $here + ['action' => 'link']) }}" class="page-filters mt-3">
                    @csrf
                    <div class="page-filter is-grow">
                        <x-input-label for="participant-link-pick" :value="__('messages.participant_booking_link_to')" />
                        <select id="participant-link-pick" name="participant" class="mt-1 block w-full">
                            @foreach ($linkable['rows'] as $row)
                            @if ($row['participant_id'] && ! $row['booking_id'])
                            <option value="{{ \App\Utils\UrlUtils::encodeId($row['participant_id']) }}" v-pre>{{ $row['name'] }}</option>
                            @endif
                            @endforeach
                        </select>
                    </div>
                    <div class="page-filter is-end">
                        <x-secondary-button type="submit">{{ __('messages.participant_booking_link') }}</x-secondary-button>
                    </div>
                </form>
                @endif
                @endif
            </x-page-card>

            @if ($editor)
            <form method="POST" action="{{ route('participant_booking.save', $here) }}" id="participant-booking-form" class="page-stack">
                @csrf
                <input type="hidden" name="contacts_submitted" value="1">

                {{-- 2. Contacts: the people to reach about this participant. Nothing is sent to
                     them. An agent is a contact with the agency as its organisation. --}}
                <x-page-card :title="__('messages.participant_booking_contacts')" :lead="__('messages.participant_booking_contacts_lead')">
                    <div id="participant-contacts" class="page-stack">
                        {{-- By the keys they were posted under, so a refused save puts each
                             message under its own row. --}}
                        @foreach (array_values(array_keys($contacts)) as $position => $i)
                        @include('role.partials.participant-contact-row', ['i' => $i, 'number' => $position + 1, 'contact' => $contacts[$i], 'folded' => $position >= 4 && ! $errors->has('contacts.'.$i.'.*')])
                        @endforeach
                    </div>
                    <template id="participant-contact-template">
                        @include('role.partials.participant-contact-row', ['i' => '__INDEX__', 'number' => '', 'contact' => [], 'folded' => false])
                    </template>
                    <div class="mt-3 flex flex-wrap gap-3">
                        <x-secondary-button type="button" id="participant-contact-add">{{ __('messages.participant_booking_add_contact') }}</x-secondary-button>
                        @if (count($contacts) > 4)
                        <button type="button" class="event-link" id="participant-contacts-unfold">{{ __('messages.participant_booking_show_all_contacts', ['count' => count($contacts)]) }}</button>
                        @endif
                    </div>
                    <p class="participant-sub mt-2" id="participant-org-filled" aria-live="polite"></p>
                    <datalist id="participant-contact-labels">
                        @foreach ($contactLabels as $label)
                        <option value="{{ $label }}"></option>
                        @endforeach
                    </datalist>
                    <datalist id="participant-organisations">
                        @foreach ($organisations as $org)
                        <option value="{{ $org['organisation'] }}"></option>
                        @endforeach
                    </datalist>
                </x-page-card>

                {{-- 3. Notes. --}}
                <x-page-card :title="__('messages.participant_booking_notes')">
                    <x-input-label for="participant-notes" class="sr-only" :value="__('messages.participant_booking_notes')" />
                    <textarea id="participant-notes" name="notes" rows="4" maxlength="20000" class="block w-full" placeholder="{{ __('messages.participant_booking_notes_placeholder') }}" v-pre>{{ old('notes', $booking?->notes) }}</textarea>
                    <x-input-error class="mt-2" :messages="$errors->get('notes')" />
                </x-page-card>

                {{-- 6. Promo text, in the form so one Save keeps it with the rest. Empty, it is
                     one row ("Add promo text") until opened. --}}
                @php $promo = (string) old('promo_text', $booking?->promo_text); @endphp
                <x-page-card :title="__('messages.participant_booking_promo_text')">
                    @if (trim($promo) === '')
                    <x-secondary-button type="button" id="participant-promo-open">{{ __('messages.participant_booking_add_promo') }}</x-secondary-button>
                    @endif
                    <div id="participant-promo-body" @if (trim($promo) === '') hidden @endif>
                        <x-input-label for="participant-promo" class="sr-only" :value="__('messages.participant_booking_promo_text')" />
                        <textarea id="participant-promo" name="promo_text" rows="5" maxlength="20000" class="block w-full" v-pre>{{ $promo }}</textarea>
                        <x-input-error class="mt-2" :messages="$errors->get('promo_text')" />
                        <div class="mt-2 flex flex-wrap gap-4">
                            <button type="button" class="event-link" id="participant-promo-copy" data-copied="{{ __('messages.copied') }}">{{ __('messages.copy') }}</button>
                            @if ($publicText !== '')
                            <button type="button" class="event-link" id="participant-promo-from-page" data-text="{{ $publicText }}" data-confirm-text="{{ __('messages.participant_booking_replace_promo_confirm') }}">{{ __('messages.participant_booking_copy_from_page') }}</button>
                            @endif
                        </div>
                    </div>
                </x-page-card>

                {{-- Contacts, notes and promo text save together, through the forms' save bar:
                     it says what is unsaved and asks before the page is left with it. Files,
                     links and photos below save on their own, as they are added. --}}
                @include('partials.form-save-bar', ['saveBarSaved' => session('message') === __('messages.participant_booking_saved'), 'saveBarDemo' => is_demo_mode()])
            </form>
            @endif

            {{-- 4 and 5. Files and links, and photos: one Vue island, which uploads at once. --}}
            <div id="participant-items-app" data-vue-root class="page-stack" v-cloak>
                <x-page-card :title="__('messages.participant_booking_files_links')">
                    <p class="participant-sub" v-if="! files.length && ! adding">{{ $editor ? __('messages.participant_booking_files_empty') : __('messages.participant_booking_files_empty_viewer') }}</p>
                    <ul class="participant-items" role="list" v-if="files.length">
                        <li v-for="item in files" :key="item.id" class="participant-item">
                            <div class="min-w-0">
                                <a class="event-link" :href="item.url" target="_blank" rel="noopener noreferrer"><bdi v-text="item.label"></bdi></a>
                                <div class="participant-sub" v-if="item.kind === 'file'"><bdi v-text="item.name"></bdi> &middot; <span v-text="size(item.size)"></span></div>
                                <div class="participant-sub" v-else><bdi dir="ltr" v-text="host(item.url)"></bdi></div>
                            </div>
                            <div class="participant-item-actions" v-if="config.editor">
                                <button type="button" v-if="config.hasViewers" class="participant-switch" role="switch" :aria-checked="item.viewers_can_see ? 'true' : 'false'" @click="toggleViewers(item)">
                                    <span class="participant-switch-track" aria-hidden="true"><span class="participant-switch-dot"></span></span>
                                    <span>{{ __('messages.participant_booking_viewers_can_see') }}</span>
                                </button>
                                <a v-if="item.download_url" class="event-link" :href="item.download_url" :download="item.name || ''">{{ __('messages.download') }}</a>
                                <button type="button" class="event-link is-danger" @click="remove(item, $event)">{{ __('messages.remove') }}</button>
                            </div>
                        </li>
                    </ul>

                    <div v-if="config.editor" class="mt-3">
                        <div v-if="adding" class="page-form-fields participant-add-item">
                            <div>
                                <x-input-label for="participant-item-label" :value="__('messages.participant_booking_item_label')" />
                                <x-text-input id="participant-item-label" type="text" class="mt-1 block w-full" maxlength="100" list="participant-item-labels" v-model="draft.label" autocomplete="off" />
                            </div>
                            <div v-if="adding === 'link'">
                                <x-input-label for="participant-item-url" :value="__('messages.participant_booking_item_url')" />
                                <x-text-input id="participant-item-url" type="url" class="mt-1 block w-full" maxlength="2000" placeholder="https://" v-model="draft.url" />
                            </div>
                            <div v-else>
                                <x-input-label for="participant-item-file" :value="__('messages.participant_booking_item_file')" />
                                <input id="participant-item-file" type="file" class="mt-1 block w-full" accept=".pdf,.docx,.xlsx,.jpg,.jpeg,.png" @change="pick($event)">
                                <p class="participant-sub mt-1">{{ __('messages.participant_booking_file_hint', ['size' => round($maxUploadBytes / 1048576, 1).' MB']) }}</p>
                            </div>
                            <p class="participant-error" v-if="error && errorAt === 'files'" role="alert" v-text="error"></p>
                            <div class="page-form-actions">
                                <x-secondary-button type="button" @click="cancelAdd">{{ __('messages.cancel') }}</x-secondary-button>
                                <x-secondary-button type="button" @click="submitItem" v-bind:disabled="busy">{{ __('messages.add') }}</x-secondary-button>
                            </div>
                        </div>
                        <div v-else class="flex flex-wrap gap-3">
                            <x-secondary-button type="button" id="participant-add-link" @click="startAdd('link')">{{ __('messages.participant_booking_add_link') }}</x-secondary-button>
                            <x-secondary-button type="button" v-if="config.canUpload" @click="startAdd('file')">{{ __('messages.participant_booking_upload_file') }}</x-secondary-button>
                            <span v-else-if="! config.canUpgrade" class="participant-locked">
                                {{ __('messages.participant_booking_upload_file') }}
                                <x-lock-badge tier="pro" />
                            </span>
                            <a v-else class="ap-btn-sm ap-secondary-btn inline-flex items-center justify-center gap-2 px-4 py-2 border border-[rgb(var(--ap-border-strong))] dark:border-gray-600 rounded-xl font-semibold text-sm text-gray-900 dark:text-gray-200 transition-all duration-200" :href="config.subscribeUrl">
                                {{ __('messages.participant_booking_upload_file') }}
                                <x-lock-badge tier="pro" />
                            </a>
                        </div>
                        <p class="participant-error mt-2" v-if="error && errorAt === 'files' && ! adding" role="alert" v-text="error"></p>
                        <datalist id="participant-item-labels">
                            <option v-for="label in labels" :key="label" :value="label"></option>
                        </datalist>
                    </div>
                </x-page-card>

                <x-page-card :title="__('messages.participant_booking_photos')">
                    @if ($editor && ! $canUpload)
                    <x-plan-gate variant="banner" tier="pro" :role="$role" :subdomain="$role->subdomain" source="participants"
                                 :canUpgrade="auth()->id() == $role->user_id" :title="__('messages.participant_booking_photos_pro')" />
                    @endif
                    <p class="participant-sub" v-if="! photos.length">{{ $editor ? __('messages.participant_booking_photos_empty') : __('messages.participant_booking_photos_empty_viewer') }}</p>
                    <ul class="participant-photos" role="list" v-if="photos.length">
                        <li v-for="item in photos" :key="item.id" class="participant-photo">
                            <a :href="item.url" target="_blank" rel="noopener" :aria-label="item.name"><img :src="item.thumb_url || item.url" alt="" loading="lazy"></a>
                            <div class="participant-photo-actions">
                                <a class="event-link" :href="item.download_url" :download="item.name || ''">{{ __('messages.download') }}</a>
                                <button v-if="config.editor" type="button" class="event-link is-danger" @click="remove(item, $event)">{{ __('messages.remove') }}</button>
                            </div>
                        </li>
                    </ul>
                    <div v-if="config.editor && config.canUpload" class="mt-3">
                        <label class="ap-btn-sm ap-secondary-btn inline-flex items-center justify-center gap-2 px-4 py-2 border border-[rgb(var(--ap-border-strong))] dark:border-gray-600 rounded-xl font-semibold text-sm text-gray-900 dark:text-gray-200 transition-all duration-200 cursor-pointer focus-within:ring-2 focus-within:ring-[var(--brand-blue)]">
                            {{ __('messages.participant_booking_add_photos') }}
                            <input type="file" class="sr-only" accept=".jpg,.jpeg,.png,.webp" multiple @change="uploadPhotos($event)">
                        </label>
                        <p class="participant-sub mt-1">{{ __('messages.participant_booking_photo_hint', ['size' => round($maxUploadBytes / 1048576, 1).' MB']) }}</p>
                    </div>
                    <p class="participant-error mt-2" v-if="error && errorAt === 'photos'" role="alert" v-text="error"></p>
                    @if ($editor && $ceilingBytes)
                    <p class="participant-sub mt-3">{{ __('messages.participant_booking_storage_used', ['used' => round($usedBytes / 1048576).' MB', 'total' => round($ceilingBytes / 1048576).' MB']) }}</p>
                    @endif
                </x-page-card>

                <p class="sr-only" aria-live="polite" v-text="announce"></p>
                <div class="participant-toast" v-if="pending" role="status">
                    <span v-text="config.strings.removed"></span>
                    <button type="button" class="event-link" ref="undoButton" @click="undo" v-text="config.strings.undo"></button>
                </div>
            </div>

            {{-- A viewer's card leads with the files and photos; the promo text follows them. --}}
            @if (! $editor && $booking && trim((string) $booking->promo_text) !== '')
            <x-page-card :title="__('messages.participant_booking_promo_text')">
                <p class="participant-public-text" v-pre>{{ $booking->promo_text }}</p>
            </x-page-card>
            @endif

            {{-- 7. Their events here. --}}
            @if ($events->isNotEmpty())
            <x-page-card :title="__('messages.participant_booking_events_here')" flush>
                <ul class="participant-events" role="list">
                    @foreach ($events as $event)
                    @php
                        $when = $event->days_of_week
                            ? ($event->nextOccurrenceFrom() ? \Carbon\Carbon::parse($event->nextOccurrenceFrom())->translatedFormat('D j M Y') : $event->getStartDateTime(null, true)->translatedFormat('D j M Y'))
                            : $event->getStartDateTime(null, true)->translatedFormat('D j M Y');
                        $publicHref = ! $editor && ! $event->is_draft && ! $event->is_private ? $event->getGuestUrl($role->subdomain) : null;
                    @endphp
                    <li class="participant-event">
                        @if ($editor)
                        <a class="event-link" href="{{ route('event.edit', ['subdomain' => $role->subdomain, 'hash' => \App\Utils\UrlUtils::encodeId($event->id)]) }}"><bdi v-pre>{{ $event->translatedName() }}</bdi></a>
                        @elseif ($publicHref)
                        <a class="event-link" href="{{ $publicHref }}"><bdi v-pre>{{ $event->translatedName() }}</bdi></a>
                        @else
                        <bdi v-pre>{{ $event->translatedName() }}</bdi>
                        @endif
                        <span class="participant-sub">{{ $when }}@if ($event->is_cancelled) &middot; {{ __('messages.cancelled') }}@endif</span>
                    </li>
                    @endforeach
                </ul>
            </x-page-card>
            @endif

            @if ($editor)
            <div class="participant-foot">
                @if ($booking?->hidden_at)
                <form method="POST" action="{{ route('participant_booking.act', $here + ['action' => 'unhide']) }}">
                    @csrf
                    <button type="submit" class="event-link">{{ __('messages.participant_booking_unhide') }}</button>
                </form>
                @else
                <form method="POST" action="{{ route('participant_booking.act', $here + ['action' => 'hide']) }}">
                    @csrf
                    <button type="submit" class="event-link">{{ __('messages.participant_booking_hide') }}</button>
                </form>
                @endif
                @if ($booking && $booking->participant_id)
                <form method="POST" action="{{ route('participant_booking.act', $here + ['action' => 'unlink']) }}" data-confirm="{{ __('messages.participant_booking_unlink_confirm') }}">
                    @csrf
                    <button type="submit" class="event-link">{{ __('messages.participant_booking_unlink') }}</button>
                </form>
                @endif
                @if ($booking)
                <form method="POST" action="{{ route('participant_booking.clear', $here) }}"
                      data-confirm="{{ $booking->participant_id ? __('messages.participant_booking_clear_confirm_linked') : __('messages.participant_booking_clear_confirm_unlinked') }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="event-link is-danger">{{ __('messages.participant_booking_clear') }}</button>
                </form>
                @endif
            </div>
            @endif
        </div>
    </div>

    <style {!! nonce_attr() !!}>
        .participant-sub { font-size: 0.8125rem; color: rgb(var(--ap-ink-3)); }
        .participant-item .event-link { font-weight: 600; }
        .participant-public-text { margin-top: 0.75rem; color: rgb(var(--ap-ink-2)); white-space: pre-line; overflow-wrap: anywhere; }
        .participant-items { display: flex; flex-direction: column; }
        .participant-item { display: flex; justify-content: space-between; align-items: center; gap: 1rem; padding: 0.75rem 0; border-top: 1px solid rgb(var(--ap-border)); }
        .participant-item:first-child { border-top: 0; }
        .participant-item-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 0.75rem 1rem; flex-shrink: 0; }
        .participant-photos { display: grid; grid-template-columns: repeat(auto-fill, minmax(8.5rem, 1fr)); gap: 0.75rem; }
        .participant-photo img { width: 100%; aspect-ratio: 1; object-fit: cover; border-radius: 0.625rem; background: rgb(var(--ap-bg)); }
        .participant-photo-actions { display: flex; justify-content: space-between; gap: 0.5rem; margin-top: 0.375rem; font-size: 0.8125rem; }
        .participant-events { display: flex; flex-direction: column; }
        .participant-event { display: flex; justify-content: space-between; gap: 1rem; padding: 0.75rem 1.25rem; border-top: 1px solid rgb(var(--ap-border)); }
        .participant-event:first-child { border-top: 0; }
        .participant-foot { display: flex; flex-wrap: wrap; align-items: center; gap: 1rem 1.5rem; }
        .participant-foot form:last-child { margin-inline-start: auto; }
        /* Above the support chat's launcher (bottom-6 end-6, 3.5rem) and the save bar a phone
           pins to the bottom, so Undo is never under either. */
        .participant-toast { position: fixed; inset-inline-end: 1.5rem; bottom: 7rem; z-index: 60; display: flex; gap: 1rem; align-items: center; padding: 0.75rem 1rem; border-radius: 0.75rem; background: rgb(var(--ap-ink)); color: rgb(var(--ap-surface)); box-shadow: var(--ap-shadow-md, 0 8px 24px rgba(0,0,0,.2)); }
        .participant-toast .event-link { color: inherit; text-decoration: underline; }
        .participant-error { color: rgb(220 38 38); font-size: 0.875rem; margin-top: 0.5rem; }
        .dark .participant-error { color: rgb(248 113 113); }
        .participant-locked { display: inline-flex; align-items: center; gap: 0.5rem; min-height: 44px; color: rgb(var(--ap-ink-3)); font-size: 0.875rem; font-weight: 600; }
        .participant-switch { display: inline-flex; align-items: center; gap: 0.5rem; font-size: 0.8125rem; color: rgb(var(--ap-ink-2)); }
        .participant-switch-track { position: relative; width: 2.25rem; height: 1.25rem; border-radius: 999px; background: rgb(var(--ap-border-strong)); transition: all 200ms; }
        .participant-switch-dot { position: absolute; top: 0.125rem; inset-inline-start: 0.125rem; width: 1rem; height: 1rem; border-radius: 999px; background: #fff; transition: all 200ms; }
        .participant-switch[aria-checked="true"] .participant-switch-track { background: var(--brand-button-bg); }
        .participant-switch[aria-checked="true"] .participant-switch-dot { inset-inline-start: 1.125rem; }
        .participant-switch:focus-visible { outline: 2px solid var(--brand-blue); outline-offset: 2px; border-radius: 0.375rem; }
        .participant-contact-card { padding: 1rem; border: 1px solid rgb(var(--ap-border)); border-radius: 0.75rem; }
        .participant-contact.is-folded { display: none; }
        .participant-contacts-open .participant-contact.is-folded { display: block; }
        @media (max-width: 640px) {
            .participant-item { flex-direction: column; align-items: flex-start; }
            .participant-event { flex-direction: column; gap: 0.25rem; }
        }
    </style>

    <script {!! nonce_attr() !!}>
    document.addEventListener('DOMContentLoaded', function () {
        // Contacts: add a row from the template, unfold the folded ones, and fill an agency's
        // details from another participant that has it. Plain DOM: nothing here is a Vue mount.
        var list = document.getElementById('participant-contacts');
        var template = document.getElementById('participant-contact-template');
        var add = document.getElementById('participant-contact-add');
        var max = {{ \App\Models\ParticipantBookingContact::MAX_PER_BOOKING }};
        var organisations = @json($organisations);
        var filled = document.getElementById('participant-org-filled');
        var filledText = @json(__('messages.participant_booking_filled_from'));
        var form = document.getElementById('participant-booking-form');

        var countRows = function () {
            return list ? list.querySelectorAll('.participant-contact').length : 0;
        };
        // "Contact 1", "Contact 2"... for a screen reader, kept in order as rows come and go.
        var contactWord = @json(__('messages.participant_booking_contact'));
        var renumber = function () {
            if (! list) {
                return;
            }
            list.querySelectorAll('.participant-contact').forEach(function (row, index) {
                var legend = row.querySelector('legend');
                if (legend) {
                    legend.textContent = contactWord + ' ' + (index + 1);
                }
            });
        };
        // At the limit the button says so by being off, never by doing nothing.
        var syncAdd = function () {
            if (add) {
                add.disabled = countRows() >= max;
            }
        };
        var unfoldAll = function () {
            if (list) {
                list.classList.add('participant-contacts-open');
            }
            var unfoldButton = document.getElementById('participant-contacts-unfold');
            if (unfoldButton) {
                unfoldButton.remove();
            }
            list && list.querySelectorAll('.participant-contact.is-folded').forEach(function (row) {
                row.classList.remove('is-folded');
            });
        };

        if (list && template && add) {
            syncAdd();
            add.addEventListener('click', function () {
                if (countRows() >= max) {
                    return;
                }
                unfoldAll();
                var index = Date.now();
                var html = template.innerHTML.split('__INDEX__').join(String(index));
                var wrap = document.createElement('div');
                wrap.innerHTML = html.trim();
                var row = wrap.firstElementChild;
                list.appendChild(row);
                syncAdd();
                renumber();
                if (window._markFormDirty) {
                    window._markFormDirty();
                }
                var first = row.querySelector('input');
                if (first) {
                    first.focus();
                }
            });

            list.addEventListener('click', function (e) {
                var button = e.target.closest('[data-contact-remove]');
                if (! button) {
                    return;
                }
                var row = button.closest('.participant-contact');
                if (! row) {
                    return;
                }
                // Focus goes to the next contact shown, or to Add contact, never to the page.
                var next = row.nextElementSibling || row.previousElementSibling;
                if (next && next.classList.contains('is-folded')) {
                    unfoldAll();
                }
                row.remove();
                syncAdd();
                renumber();
                if (window._markFormDirty) {
                    window._markFormDirty();
                }
                var target = next ? next.querySelector('input') : add;
                if (target) {
                    target.focus();
                }
            });

            list.addEventListener('change', function (e) {
                var input = e.target;
                if (! input.matches('[data-contact-organisation]')) {
                    return;
                }
                var value = input.value.trim().toLowerCase();
                var found = organisations.find(function (o) { return o.organisation.toLowerCase() === value; });
                if (! found) {
                    return;
                }
                var row = input.closest('.participant-contact');
                var did = false;
                ['email_address', 'phone', 'website'].forEach(function (field) {
                    var target = row.querySelector('[data-contact-field="' + field + '"]');
                    if (target && ! target.value && found[field]) {
                        target.value = found[field];
                        did = true;
                    }
                });
                if (did && filled) {
                    filled.textContent = filledText;
                }
            });
        }

        var unfold = document.getElementById('participant-contacts-unfold');
        if (unfold) {
            unfold.addEventListener('click', unfoldAll);
        }

        if (form) {
            // A field the browser refuses inside a folded contact would stop Save with nothing
            // on screen: open the fold first.
            form.addEventListener('invalid', function (e) {
                if (e.target.closest && e.target.closest('.participant-contact.is-folded')) {
                    unfoldAll();
                }
            }, true);
            // A save that got past the browser's checks is not "leaving with unsaved changes".
            form.addEventListener('submit', function () {
                document.dispatchEvent(new CustomEvent('formkit:saving', { detail: { saving: true } }));
            });
        }

        var promo = document.getElementById('participant-promo');
        var promoOpen = document.getElementById('participant-promo-open');
        var promoBody = document.getElementById('participant-promo-body');
        if (promoOpen && promoBody && promo) {
            promoOpen.addEventListener('click', function () {
                promoBody.hidden = false;
                promoOpen.remove();
                promo.focus();
            });
        }

        var copy = document.getElementById('participant-promo-copy');
        if (promo && copy) {
            if (! navigator.clipboard) {
                copy.remove();
            } else {
                var copyLabel = copy.textContent;
                copy.addEventListener('click', function () {
                    navigator.clipboard.writeText(promo.value).then(function () {
                        copy.textContent = copy.getAttribute('data-copied');
                        setTimeout(function () { copy.textContent = copyLabel; }, 2000);
                    });
                });
            }
        }
        var fromPage = document.getElementById('participant-promo-from-page');
        if (promo && fromPage) {
            fromPage.addEventListener('click', function () {
                // Text already there is the team's own: asked before it is replaced.
                if (promo.value.trim() !== '' && ! window.confirm(fromPage.getAttribute('data-confirm-text'))) {
                    return;
                }
                promo.value = fromPage.getAttribute('data-text');
                promo.dispatchEvent(new Event('input', { bubbles: true }));
            });
        }

        // Files, links and photos: a Vue island, mounted only on its own data-vue-root element.
        var config = @json($islandConfig);
        var csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        var root = document.querySelector('#participant-items-app[data-vue-root]');
        if (! root || typeof Vue === 'undefined') {
            return;
        }

        Vue.createApp({
            data: function () {
                return {
                    config: config,
                    items: config.items.slice(),
                    adding: '',
                    draft: { label: '', url: '', file: null },
                    busy: false,
                    error: '',
                    // Which card the error belongs to ('files' or 'photos'): it is shown there,
                    // beside what went wrong, not at the foot of the page.
                    errorAt: '',
                    announce: '',
                    pending: null,
                    leaving: false,
                };
            },
            computed: {
                files: function () {
                    var pending = this.pending;
                    return this.items.filter(function (i) { return i.kind !== 'photo' && (! pending || pending.item.id !== i.id); });
                },
                photos: function () {
                    var pending = this.pending;
                    return this.items.filter(function (i) { return i.kind === 'photo' && (! pending || pending.item.id !== i.id); });
                },
                labels: function () {
                    return this.adding === 'link' ? this.config.linkLabels : this.config.fileLabels;
                },
            },
            methods: {
                size: function (bytes) {
                    if (bytes >= 1048576) {
                        return (bytes / 1048576).toFixed(1) + ' MB';
                    }
                    return Math.max(1, Math.round(bytes / 1024)) + ' KB';
                },
                host: function (url) {
                    try {
                        return new URL(url).host;
                    } catch (e) {
                        return url;
                    }
                },
                fail: function (where, message) {
                    this.errorAt = where;
                    this.error = message;
                },
                // A live region says a sentence again only when it changes: cleared first.
                say: function (text) {
                    var self = this;
                    self.announce = '';
                    self.$nextTick(function () { self.announce = text; });
                },
                startAdd: function (kind) {
                    var self = this;
                    self.adding = kind;
                    self.error = '';
                    self.draft = { label: '', url: '', file: null };
                    self.$nextTick(function () {
                        var label = document.getElementById('participant-item-label');
                        if (label) {
                            label.focus();
                        }
                    });
                },
                cancelAdd: function () {
                    this.adding = '';
                    this.error = '';
                    this.focusAddLink();
                },
                focusAddLink: function () {
                    this.$nextTick(function () {
                        var button = document.getElementById('participant-add-link');
                        if (button) {
                            button.focus();
                        }
                    });
                },
                pick: function (event) {
                    this.draft.file = event.target.files[0] || null;
                },
                tooLarge: function (file) {
                    return this.config.strings.tooLarge.replace(':name', file.name).replace(':size', this.config.maxLabel);
                },
                // One request. Resolves to { ok, item, error }; it never sets the page's error
                // itself, so a batch can say what failed after the last one.
                send: function (form) {
                    var self = this;
                    self.busy = true;
                    return fetch(self.config.addUrl, {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                        body: form,
                        credentials: 'same-origin',
                    }).then(function (response) {
                        return response.json().catch(function () {
                            // A body PHP or the web server refused before the app saw it (413).
                            return { success: false, error: response.status === 413 ? null : self.config.strings.failed, tooLarge: response.status === 413 };
                        });
                    }).then(function (data) {
                        self.busy = false;
                        if (! data.success) {
                            return { ok: false, error: data.error, tooLarge: !! data.tooLarge };
                        }
                        self.items.push(data.item);
                        return { ok: true, item: data.item };
                    }).catch(function () {
                        self.busy = false;
                        return { ok: false, error: self.config.strings.failed };
                    });
                },
                submitItem: function () {
                    var self = this;
                    self.error = '';
                    var label = (self.draft.label || '').trim();
                    if (! label) {
                        self.fail('files', self.config.strings.labelRequired);
                        return;
                    }
                    var form = new FormData();
                    form.append('kind', self.adding);
                    form.append('label', label);
                    if (self.adding === 'link') {
                        form.append('url', (self.draft.url || '').trim());
                    } else {
                        if (! self.draft.file) {
                            self.fail('files', self.config.strings.failed);
                            return;
                        }
                        if (self.draft.file.size > self.config.maxBytes) {
                            self.fail('files', self.tooLarge(self.draft.file));
                            return;
                        }
                        form.append('file', self.draft.file);
                    }
                    var file = self.draft.file;
                    self.send(form).then(function (result) {
                        if (! result.ok) {
                            self.fail('files', result.tooLarge && file ? self.tooLarge(file) : (result.error || self.config.strings.failed));
                            return;
                        }
                        self.adding = '';
                        self.say(self.config.strings.uploaded.replace(':name', label));
                        self.focusAddLink();
                    });
                },
                // Several photos, one after another. Every one that could not be added is named
                // at the end: a later success no longer wipes an earlier failure.
                uploadPhotos: function (event) {
                    var self = this;
                    var files = Array.prototype.slice.call(event.target.files || []);
                    event.target.value = '';
                    self.error = '';
                    var failures = [];
                    var added = [];
                    var chain = Promise.resolve();
                    files.forEach(function (file) {
                        chain = chain.then(function () {
                            if (file.size > self.config.maxBytes) {
                                failures.push(self.tooLarge(file));
                                return null;
                            }
                            var form = new FormData();
                            form.append('kind', 'photo');
                            form.append('file', file);
                            return self.send(form).then(function (result) {
                                if (result.ok) {
                                    added.push(file.name);
                                } else {
                                    failures.push(result.tooLarge ? self.tooLarge(file) : file.name + ': ' + (result.error || self.config.strings.failed));
                                }
                            });
                        });
                    });
                    chain.then(function () {
                        if (failures.length) {
                            self.fail('photos', failures.join(' '));
                        }
                        if (added.length) {
                            self.say(self.config.strings.uploaded.replace(':name', added.join(', ')));
                        }
                    });
                },
                toggleViewers: function (item) {
                    var self = this;
                    var next = ! item.viewers_can_see;
                    item.viewers_can_see = next;
                    var form = new FormData();
                    form.append('viewers_can_see', next ? '1' : '0');
                    fetch(item.update_url, {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                        body: form,
                        credentials: 'same-origin',
                    }).then(function (r) { return r.json(); }).then(function (data) {
                        if (! data.success) {
                            item.viewers_can_see = ! next;
                            self.fail('files', data.error || self.config.strings.failed);
                        }
                    }).catch(function () {
                        item.viewers_can_see = ! next;
                        self.fail('files', self.config.strings.failed);
                    });
                },
                // Remove with Undo: the DELETE waits for the undo window to close, so nothing is
                // ever restored on the server. A second remove sends the first one at once.
                // Focus moves to Undo, which is what can be pressed next.
                remove: function (item) {
                    var self = this;
                    if (self.pending) {
                        self.commit();
                    }
                    self.pending = { item: item, at: item.kind === 'photo' ? 'photos' : 'files', timer: setTimeout(function () { self.commit(); }, 6000) };
                    self.$nextTick(function () {
                        if (self.$refs.undoButton) {
                            self.$refs.undoButton.focus();
                        }
                    });
                },
                undo: function () {
                    if (this.pending) {
                        clearTimeout(this.pending.timer);
                        this.pending = null;
                        this.focusAddLink();
                    }
                },
                commit: function () {
                    var self = this;
                    var pending = self.pending;
                    if (! pending) {
                        return;
                    }
                    clearTimeout(pending.timer);
                    // The toast goes with the pending removal: focus moves on before it does.
                    var hadFocus = self.$refs.undoButton && document.activeElement === self.$refs.undoButton;
                    self.pending = null;
                    if (hadFocus && ! self.leaving) {
                        self.focusAddLink();
                    }
                    var index = self.items.findIndex(function (i) { return i.id === pending.item.id; });
                    self.items = self.items.filter(function (i) { return i.id !== pending.item.id; });
                    var putBack = function () {
                        // The page is still here and the item is still on the server: say so,
                        // and show it again where it was.
                        if (self.leaving) {
                            return;
                        }
                        self.items.splice(Math.max(0, Math.min(index, self.items.length)), 0, pending.item);
                        self.fail(pending.at, self.config.strings.removeFailed);
                    };
                    fetch(pending.item.delete_url, {
                        method: 'DELETE',
                        headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                        credentials: 'same-origin',
                        keepalive: true,
                    }).then(function (response) {
                        // 404: a teammate removed it first, which is what was asked for.
                        if (! response.ok && response.status !== 404) {
                            putBack();
                        }
                    }).catch(putBack);
                },
            },
            mounted: function () {
                var self = this;
                // Leaving the page inside the undo window still removes it.
                window.addEventListener('pagehide', function () {
                    self.leaving = true;
                    self.commit();
                });
            },
        }).mount('#participant-items-app[data-vue-root]');
    });
    </script>
    @if ($editor)
    @include('partials.form-save-bar-script', ['tabs' => []])
    <script {!! nonce_attr() !!}>
    (function () {
        // The bar's Cancel goes back to the list it came from. The layout's own cancel follows
        // history, and after a save the page before this one is this page.
        var cancel = document.getElementById('form-cancel-real');
        if (cancel) {
            cancel.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                window._skipUnsavedWarning = true;
                window.location = @json($back);
            });
        }
        @if ($errors->any())
        // A refused save came back with what was typed: still unsaved, and asked about on leaving.
        if (window._markFormDirty) {
            window._markFormDirty();
        }
        @endif
    })();
    </script>
    @endif
</x-app-admin-layout>
