{{-- The FAQ row of the event form: a row of the About card (#event-about), on a first event and on
     every later one. Its script is resources/js/pages/event-faq-editor.js (a mixin of the form's Vue
     app), its data the island's `faq` (App\View\Events\FaqEditor), its look event/partials/
     faq-editor-styles. Every question and answer is the owner's text and reaches the page only
     through v-model, :value and v-text; every word of the page's own comes from faq.labels.

     The inputs of a closed question stay in the page (v-show), with their names, so Save posts the
     whole list in its order and the browser's own check can find a question that is missing.
     faqs_submitted is rendered by Vue: a page whose script never started posts no list, and the
     save leaves the questions as they are. --}}
<button type="button" class="event-row faq-row" id="event-faq" @click="faqRowToggle"
    :aria-expanded="faqOpen ? 'true' : 'false'" aria-controls="event-faq-body">
    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="event-row-icon" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 5.25h.008v.008H12v-.008Z" />
    </svg>
    <span class="event-row-title">{{ __('messages.faq') }}</span>
    <span class="event-row-summary" v-cloak v-show="! faqOpen" :class="{ 'is-empty': faqSummary.empty, 'is-warn': faqSummary.warn }"><bdi v-text="faqSummary.text"></bdi></span>
    <svg class="event-row-chevron" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
    </svg>
</button>
<div id="event-faq-body" class="event-row-body faq-body" v-show="faqOpen" style="display: none" v-cloak>
<div class="max-w-xl">
    <input type="hidden" :name="faqMounted ? 'faqs_submitted' : null" value="1">
    <p v-if="! faq.hasSaved" class="event-hint" v-text="faq.labels.help"></p>

    <div class="faq-list" v-if="faq.items.length || faq.removed">
        <template v-for="(it, i) in faq.items" :key="it.key">
            <div v-if="faq.removed && faq.removed.at === i" class="faq-removed" role="status">
                <span v-text="faq.labels.removed"></span>
                <button type="button" class="event-link faq-undo" @click="faqUndo" v-text="faq.labels.undo"></button>
            </div>
            <div class="faq-item" :class="{ 'is-open': it.open, 'is-added': it.added, 'has-error': it.err }"
                :data-faq-index="i" @dragover="faqDragOver($event)" @drop="faqDrop($event, i)">
                <input type="hidden" :name="'faqs[' + i + '][id]'" :value="it.id || ''">
                <input v-if="it.also && faqAlsoShown(it)" type="hidden" :name="'faqs[' + i + '][also]'" value="1">
                <div class="faq-head" :class="{ 'is-open': it.open }">
                    <span class="event-drag faq-drag" draggable="true" :title="faq.labels.drag" aria-hidden="true"
                        @dragstart="faqDragStart($event, i)" @dragend="faqDragFrom = null">
                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><circle cx="5.5" cy="3.5" r="1.5"/><circle cx="10.5" cy="3.5" r="1.5"/><circle cx="5.5" cy="8" r="1.5"/><circle cx="10.5" cy="8" r="1.5"/><circle cx="5.5" cy="12.5" r="1.5"/><circle cx="10.5" cy="12.5" r="1.5"/></svg>
                    </span>
                    <button type="button" v-show="! it.open" class="faq-sum" :aria-expanded="'false'" :aria-controls="'faq-item-' + it.key" @click="faqToggle(it)">
                        <span class="faq-q" v-if="it.q.trim()" v-text="it.q"></span>
                        <span class="faq-q" v-else><span class="faq-untitled" v-text="faq.labels.new_question"></span></span>
                        <span class="faq-prev" v-if="it.a.trim()" v-text="faqPlain(it.a)"></span>
                        <span class="faq-prev is-warn" v-else-if="it.q.trim()" v-text="faq.labels.no_answer_hidden"></span>
                    </button>
                    <input v-show="it.open" type="text" maxlength="255" :name="'faqs[' + i + '][question]'" v-model="it.q"
                        :id="'faq_q_' + it.key" :placeholder="faq.labels.question" :aria-label="faq.labels.question"
                        :required="!! it.a.trim()" @invalid="faqInvalid(it)" @input="faqTyped(it)"
                        :aria-invalid="it.err ? 'true' : null" :aria-describedby="it.err ? 'faq_e_' + it.key : null"
                        class="faq-input faq-qin block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"
                        :class="{ 'faq-err': it.err }">
                    <div class="faq-acts">
                        <button type="button" class="event-icon-btn faq-ibtn" :title="faq.labels.move_up" :aria-label="faq.labels.move_up + ': ' + it.q" :disabled="i === 0" @click="faqMove(i, -1)">
                            <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 19.5v-15m0 0-6 6m6-6 6 6" /></svg>
                        </button>
                        <button type="button" class="event-icon-btn faq-ibtn" :title="faq.labels.move_down" :aria-label="faq.labels.move_down + ': ' + it.q" :disabled="i === faq.items.length - 1" @click="faqMove(i, 1)">
                            <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m0 0 6-6m-6 6-6-6" /></svg>
                        </button>
                        <button type="button" class="event-icon-btn faq-ibtn is-remove" :title="faq.labels.remove" :aria-label="faq.labels.remove + ': ' + it.q" @click="faqRemove(i)">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                        <button type="button" class="event-icon-btn faq-ibtn faq-fold" :aria-expanded="it.open ? 'true' : 'false'" :aria-controls="'faq-item-' + it.key"
                            :title="it.open ? faq.labels.close : faq.labels.open" :aria-label="(it.open ? faq.labels.close : faq.labels.open) + ': ' + it.q" @click="faqToggle(it)">
                            <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" /></svg>
                        </button>
                    </div>
                </div>
                <div class="faq-fields" :id="'faq-item-' + it.key" v-show="it.open">
                    <p v-if="it.err" class="faq-error" :id="'faq_e_' + it.key" role="alert" v-text="it.err"></p>
                    <textarea rows="3" :maxlength="faq.answerMax" :name="'faqs[' + i + '][answer]'" v-model="it.a"
                        :id="'faq_a_' + it.key" :placeholder="faq.labels.answer" :aria-label="faq.labels.answer + (it.q ? ': ' + it.q : '')"
                        @input="faqTyped(it)" @change="faqAnswerChanged(it)"
                        class="faq-input faq-answer block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"></textarea>
                    <p class="faq-count" :class="{ 'is-full': it.a.length >= faq.answerMax }" v-if="it.a.length > faq.answerMax * 0.9" v-text="it.a.length + ' / ' + faq.answerMax"></p>
                    <div class="faq-also-wrap" v-if="faqAlsoShown(it)">
                        <div class="flex items-start gap-3 faq-also">
                            <button type="button" role="switch" :aria-checked="it.also ? 'true' : 'false'" :aria-labelledby="'faq_also_' + it.key" @click="faqAlsoToggle(it)"
                                class="relative inline-flex h-6 w-11 flex-shrink-0 rounded-full transition-colors focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)] focus:ring-offset-2 dark:focus:ring-offset-gray-800"
                                :class="it.also ? 'bg-[var(--brand-button-bg)]' : 'bg-gray-200 dark:bg-gray-700'">
                                <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition-transform mt-0.5" :class="it.also ? 'translate-x-5 rtl:-translate-x-5' : 'translate-x-0.5 rtl:-translate-x-0.5'"></span>
                            </button>
                            <span class="text-sm font-medium text-gray-900 dark:text-gray-100" :id="'faq_also_' + it.key" v-text="faqAlsoLabel(it)"></span>
                        </div>
                    </div>
                    <div class="faq-tools" v-if="it.id && it.anchor && faq.pageUrl">
                        <button type="button" class="event-link faq-copylink" @click="faqCopyLink(it)">
                            <span class="faq-w-copy" v-if="faq.copied === it.key">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/></svg><span v-text="faq.labels.copied"></span>
                            </span>
                            <span class="faq-w-copy" v-else-if="faqTouch">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7.217 10.907a2.25 2.25 0 1 0 0 2.186m0-2.186c.18.324.283.696.283 1.093s-.103.77-.283 1.093m0-2.186 9.566-5.314m-9.566 7.5 9.566 5.314m0 0a2.25 2.25 0 1 0 3.935 2.186 2.25 2.25 0 0 0-3.935-2.186Zm0-12.814a2.25 2.25 0 1 0 3.933-2.185 2.25 2.25 0 0 0-3.933 2.185Z"/></svg><span v-text="faq.labels.share"></span>
                            </span>
                            <span class="faq-w-copy" v-else>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.688a4.5 4.5 0 0 1 1.242 7.244l-4.5 4.5a4.5 4.5 0 0 1-6.364-6.364l1.757-1.757m13.35-.622 1.757-1.757a4.5 4.5 0 0 0-6.364-6.364l-4.5 4.5a4.5 4.5 0 0 0 1.242 7.244"/></svg><span v-text="faq.labels.copy_link"></span>
                            </span>
                        </button>
                        <span class="faq-said" aria-live="polite" v-text="faq.copied === it.key ? faq.labels.copied : ''"></span>
                    </div>
                </div>
            </div>
        </template>
        <div v-if="faq.removed && faq.removed.at >= faq.items.length" class="faq-removed" role="status">
            <span v-text="faq.labels.removed"></span>
            <button type="button" class="event-link faq-undo" @click="faqUndo" v-text="faq.labels.undo"></button>
        </div>
    </div>

    <ul class="faq-starters" v-if="faqStarters.length" :aria-label="faq.labels.common">
        <li v-for="s in faqStarters" :key="s.key">
            <span v-if="faq.used[s.key]" class="faq-starter is-used" aria-disabled="true">
                <span class="faq-starter-mark"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/></svg></span><span v-text="s.q"></span>
            </span>
            <button v-else type="button" class="faq-starter" @click="faqStarter(s)" :disabled="faq.items.length >= faq.max">
                <span class="faq-starter-mark" aria-hidden="true">+</span><span v-text="s.q"></span>
            </button>
        </li>
    </ul>

    <p class="faq-mdhint" v-if="faq.items.length" v-text="faq.labels.markdown"></p>

    {{-- One tick list for "Copy questions" and "Suggest questions". Nothing here has a name: none
         of it is posted, and the form's unsaved-changes listener leaves it alone (data-no-dirty). --}}
    <div class="event-add-box faq-pick is-busy" v-if="faq.pick && faq.pick.busy" aria-busy="true">
        <div class="faq-pick-head is-ai"><p class="faq-pick-title"><span class="faq-spin" aria-hidden="true"></span><span v-text="faq.labels.writing"></span></p></div>
        <ul class="faq-ticks faq-skel" aria-hidden="true"><li><span></span><span></span></li><li><span></span><span></span></li><li><span></span><span></span></li></ul>
    </div>
    <div class="event-add-box faq-pick" v-else-if="faq.pick" role="group" :aria-label="faq.labels.to_add">
        <div class="faq-pick-head" v-if="faq.pick.kind === 'copy'">
            <label class="faq-label" for="faq_src" v-text="faq.labels.copy_from_label"></label>
            <input v-if="faq.sources.length > 8" type="search" data-no-dirty class="faq-filter faq-select block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"
                v-model="faq.pick.filter" :placeholder="faq.labels.find_event" :aria-label="faq.labels.find_event">
            <select id="faq_src" data-no-dirty class="faq-select block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"
                :value="faq.pick.src" @change="faqPickSource($event.target.value)">
                <option v-for="src in faqSourcesShown" :key="src.hash" :value="src.hash" v-text="src.name + (src.date ? ' · ' + src.date : '')"></option>
            </select>
        </div>
        <div class="faq-pick-head is-ai" v-else>
            <p class="faq-pick-title">
                <svg class="faq-spark" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.455 2.456L21.75 6l-1.036.259a3.375 3.375 0 00-2.455 2.456z"/></svg>
                <span v-text="faq.labels.suggested_title"></span>
            </p>
            <p class="faq-pick-note" v-text="faq.labels.suggested_note"></p>
        </div>
        <ul class="faq-ticks">
            <li v-for="(r, k) in faq.pick.rows" :key="k" :class="{ 'is-here': r.here }">
                <label class="faq-tick">
                    <input type="checkbox" data-no-dirty v-model="r.ticked" class="faq-check rounded border-gray-300 dark:border-gray-600 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)]">
                    <span class="faq-tick-text">
                        <span class="faq-q" v-text="r.q"></span>
                        <span class="faq-prev" v-if="r.a" v-text="faqPlain(r.a)"></span>
                        <span class="faq-note" v-if="r.here" v-text="faq.labels.already_here"></span>
                        <span class="faq-note is-warn" v-else-if="! r.a" v-text="faq.labels.no_answer"></span>
                    </span>
                </label>
            </li>
        </ul>
        <div class="faq-pick-foot">
            <p class="faq-over" v-if="faqPickOver" v-text="faq.labels.over"></p>
            <span v-else></span>
            <div class="faq-pick-btns">
                <button type="button" class="event-link event-link-quiet" @click="faqPickClose" v-text="faq.labels.cancel"></button>
                <button type="button" class="ap-btn-sm ap-secondary-btn inline-flex items-center justify-center px-4 py-2 border border-[rgb(var(--ap-border-strong))] dark:border-gray-600 rounded-xl font-semibold text-sm text-gray-900 dark:text-gray-200 focus:outline-none disabled:opacity-25 transition-all duration-200"
                    :disabled="faqPickOver || ! faqPickCount" @click="faqPickAdd" v-text="faqPickLabel"></button>
            </div>
        </div>
    </div>

    <div class="faq-actions">
        <button type="button" class="event-link faq-add" :disabled="faq.items.length >= faq.max" @click="faqAdd" v-text="faq.labels.add"></button>
        <button type="button" class="event-link faq-copy-open" v-if="faq.source"
            :aria-expanded="faq.pick && faq.pick.kind === 'copy' ? 'true' : 'false'" :disabled="!! faq.pick && faq.pick.kind !== 'copy'"
            @click="faqOpenPick('copy')" v-text="faqCopyWord"></button>
        {{-- Printed only where it applies: a first event below Enterprise is never shown the lock. --}}
        @if (($faqEditor['suggest'] ?? 'hidden') === 'on')
        <button type="button" class="event-link faq-suggest"
            :aria-expanded="faq.pick && faq.pick.kind === 'ai' ? 'true' : 'false'" :disabled="!! faq.pick && faq.pick.kind !== 'ai'"
            @click="faqOpenPick('ai')">
            <svg class="faq-spark" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.455 2.456L21.75 6l-1.036.259a3.375 3.375 0 00-2.455 2.456z"/></svg>
            <span v-text="faq.labels.suggest"></span>
        </button>
        @elseif (($faqEditor['suggest'] ?? 'hidden') === 'locked')
        <button type="button" class="event-link faq-suggest is-locked" @click.prevent="openUpgrade('upgrade-ai-details')">
            <svg class="faq-spark" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.455 2.456L21.75 6l-1.036.259a3.375 3.375 0 00-2.455 2.456z"/></svg>
            <span v-text="faq.labels.suggest"></span> <x-lock-badge tier="enterprise" />
        </button>
        @endif
    </div>
    <div role="alert" v-if="faq.failed" class="faq-fail mt-3 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-700 dark:text-red-400" v-text="faq.labels.failed"></div>
    <p class="faq-mdhint" v-if="faq.items.length >= faq.max" v-text="faq.labels.limit"></p>
    @if ($event->exists)
    <p class="faq-payoff" v-if="faq.hasAnswered">
        <x-link :href="$event->getGuestUrl($subdomain, null, true).'#gp-faq'" target="_blank">{{ __('messages.faq_see_on_page') }}</x-link>
    </p>
    @endif
    <span class="faq-said" role="status" v-text="faq.live"></span>
</div>
</div>
