{{-- The agenda maker's "Publish as a live event" filled this form (App\Services\Events\AgendaHandoff):
     four short steps from here to a live event, each a button that takes the person to the place it
     names (agendaGuideStep() in resources/js/pages/event-edit.js), and a way to put it away. Inside
     the form's Vue mount: it prints no user text, only the app's own words, each behind v-pre.
     Not after a refused save, which is somebody already working through the form. --}}
@php
    $agendaSteps = [
        ['key' => 'agenda', 'title' => __('messages.agenda_guide_step_agenda'), 'help' => __('messages.agenda_guide_step_agenda_help'), 'action' => __('messages.agenda_guide_show')],
        ['key' => 'where', 'title' => __('messages.agenda_guide_step_where'), 'help' => __('messages.agenda_guide_step_where_help'), 'action' => __('messages.agenda_guide_add')],
        ['key' => 'tickets', 'title' => __('messages.agenda_guide_step_tickets'), 'help' => __('messages.agenda_guide_step_tickets_help'), 'action' => __('messages.agenda_guide_choose')],
        ['key' => 'publish', 'title' => __('messages.agenda_guide_step_publish'), 'help' => __('messages.agenda_guide_step_publish_help'), 'action' => __('messages.agenda_guide_go')],
    ];
@endphp
<section v-cloak v-if="agendaGuideOpen" class="ap-card rounded-xl p-4 sm:p-5 mb-4 {{ $stacked ? 'max-w-[42rem]' : '' }}" aria-labelledby="agenda-guide-title" data-agenda-guide>
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <h3 id="agenda-guide-title" class="text-base font-semibold text-gray-900 dark:text-gray-100" v-pre>{{ __('messages.agenda_guide_title') }}</h3>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400" v-pre>{{ $guide['has_date'] ? __('messages.agenda_guide_intro') : __('messages.agenda_guide_intro_no_date') }}</p>
            @if (($guide['days'] ?? 1) > 1 && $guide['has_date'])
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400" data-agenda-guide-days v-pre>{{ __('messages.agenda_guide_intro_days', ['from' => $guide['from'], 'to' => $guide['to']]) }}</p>
            @elseif (($guide['days'] ?? 1) > 1)
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400" data-agenda-guide-days v-pre>{{ __('messages.agenda_guide_intro_days_no_date') }}</p>
            @endif
        </div>
        <button type="button" @click="agendaGuideOpen = false" aria-label="{{ __('messages.agenda_guide_hide') }}" title="{{ __('messages.agenda_guide_hide') }}"
            class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg text-gray-500 transition-all duration-200 hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)] dark:text-gray-400 dark:hover:bg-gray-700 dark:hover:text-gray-100">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
        </button>
    </div>
    <ol class="mt-3 divide-y divide-gray-200 dark:divide-gray-700">
        @foreach ($agendaSteps as $index => $step)
        <li class="flex items-center gap-3 py-2.5" data-agenda-step="{{ $step['key'] }}">
            <span aria-hidden="true"
                :class="['inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-sm font-semibold transition-all duration-200', agendaGuideDone.includes('{{ $step['key'] }}') ? 'bg-[var(--brand-button-bg)] text-white' : 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-200']">
                <svg v-if="agendaGuideDone.includes('{{ $step['key'] }}')" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="3" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12.5l4.5 4.5L19 7.5" /></svg>
                <span v-else>{{ $index + 1 }}</span>
            </span>
            <span class="min-w-0 flex-1" v-pre>
                <span class="block text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $step['title'] }}</span>
                <span class="block text-sm text-gray-500 dark:text-gray-400">{{ $step['help'] }}</span>
            </span>
            <button type="button" class="ap-secondary-btn ap-btn-sm inline-flex shrink-0 items-center justify-center rounded-lg border border-[rgb(var(--ap-border-strong))] px-3 text-sm font-semibold text-gray-900 transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)] dark:border-gray-600 dark:text-gray-200"
                @click="agendaGuideStep('{{ $step['key'] }}')"><span v-pre>{{ $step['action'] }}</span></button>
        </li>
        @endforeach
    </ol>
</section>
