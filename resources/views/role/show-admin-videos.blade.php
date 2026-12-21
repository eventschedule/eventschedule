{{-- The Videos tab (curator schedules): a YouTube video for each act on the schedule's upcoming
     events that nobody runs. One row per act: its picture and booking, then its candidates in
     YouTube's own order, the one whose channel is the act's chosen in advance (none when no channel
     clearly is), a search the owner can change, Save and Skip; Save all saves every chosen one, and
     a Skip can be taken back under Skipped. The script is resources/js/pages/videos-tab.js, its
     words and addresses the island below. Everything an act or a video carries is printed by Vue
     as text (@{{ }} inside <bdi>) or bound to an attribute, never by Blade inside this mount. --}}
@php
    $videosTabConfig = [
        'urls' => [
            'list' => url('/'.$role->subdomain.'/match-videos'),
            'search' => url('/'.$role->subdomain.'/search-youtube'),
            'save' => url('/'.$role->subdomain.'/save-videos'),
            'restore' => url('/'.$role->subdomain.'/restore-video-act'),
        ],
        'isViewer' => (bool) $isViewer,
        't' => [
            'viewEvent' => __('messages.view_event'),
            'preview' => __('messages.preview_video'),
            'channelMatches' => __('messages.videos_channel_matches'),
            'chosen' => __('messages.videos_chosen'),
            'watch' => __('messages.videos_watch_on_youtube'),
            'showMore' => __('messages.show_more'),
            'showLess' => __('messages.show_less'),
            'suggestedHint' => __('messages.videos_suggested_hint'),
            'unsureHint' => __('messages.videos_unsure_hint'),
            'count' => __('messages.videos_count', ['count' => ':count']),
            'saveAll' => __('messages.videos_save_all', ['count' => ':count']),
            'skippedHeading' => __('messages.videos_skipped_heading', ['count' => ':count']),
            'notSetUp' => __('messages.youtube_search_not_set_up'),
            'unavailable' => __('messages.youtube_search_unavailable'),
            'searchFailed' => __('messages.error_searching_videos'),
            'errorSaving' => __('messages.error_saving_videos'),
            'saved' => __('messages.videos_saved_for', ['name' => ':name']),
            'skipped' => __('messages.videos_skipped_for', ['name' => ':name']),
            'restored' => __('messages.videos_offered_again', ['name' => ':name']),
        ],
    ];
@endphp
<div class="page-head">
    <p class="page-lead">{{ __('messages.videos_lead') }}</p>
</div>

<div id="videos-app" data-vue-root v-cloak>
    <p class="sr-only" role="status" aria-live="polite">@{{ said }}</p>

    <div v-if="loading" class="page-card ap-card rounded-xl p-6 text-sm text-gray-500 dark:text-gray-400" role="status">
        {{ __('messages.loading') }}
    </div>

    <div v-else-if="loadFailed" class="bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3 flex items-start gap-3">
        <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" /></svg>
        <div class="flex-1 text-sm text-gray-800 dark:text-gray-200">
            <p>{{ __('messages.videos_load_failed') }}</p>
            <x-secondary-button class="mt-2" v-on:click="load">{{ __('messages.try_again') }}</x-secondary-button>
        </div>
    </div>

    <div v-else class="space-y-4">
        {{-- Search cannot run at all here: said once, and no Skip is offered for "nothing found". --}}
        <div v-if="!searchAvailable && acts.length" class="bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3 flex items-start gap-3">
            <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" /></svg>
            <p class="text-sm text-gray-800 dark:text-gray-200">@{{ unavailableText }}</p>
        </div>

        <div v-if="acts.length" class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm font-semibold text-gray-700 dark:text-gray-300">@{{ countText }}</p>
            <x-brand-button v-if="!isViewer && readyCount > 0" v-on:click="saveAll" v-bind:disabled="busy">@{{ saveAllText }}</x-brand-button>
        </div>

        <div v-if="!acts.length" class="page-empty ap-card rounded-xl">
            <p>{{ __('messages.videos_all_done') }}</p>
        </div>

        <ul class="space-y-4" role="list">
            <li v-for="act in acts" :key="act.id" :data-act-id="act.id" class="ap-card rounded-xl p-4 sm:p-5">
                <div class="flex items-start gap-3">
                    <img v-if="act.profile_image_url" :src="act.profile_image_url" alt="" class="w-12 h-12 rounded-lg object-cover flex-shrink-0" loading="lazy">
                    <span v-else class="w-12 h-12 rounded-lg flex-shrink-0 flex items-center justify-center bg-gray-100 dark:bg-gray-700 text-lg font-semibold text-gray-500 dark:text-gray-300" aria-hidden="true">@{{ initial(act.name) }}</span>
                    <div class="min-w-0 flex-1">
                        {{-- Not an h3: the kit draws a card's h3 as its small capitals title, and this is a name. --}}
                        <p role="heading" aria-level="3" class="text-base font-semibold text-gray-900 dark:text-gray-100"><bdi>@{{ act.name }}</bdi></p>
                        <p v-if="act.event_name" class="mt-0.5 flex flex-wrap items-center gap-x-2 text-sm text-gray-500 dark:text-gray-400">
                            <a v-if="act.event_url" :href="act.event_url" target="_blank" rel="noopener noreferrer" :title="t.viewEvent"
                               class="font-medium text-[var(--brand-blue)] hover:underline"><bdi>@{{ act.event_name }}</bdi></a>
                            <bdi v-else class="font-medium text-gray-700 dark:text-gray-300">@{{ act.event_name }}</bdi>
                            <span v-if="act.event_date">@{{ act.event_date }}</span>
                        </p>
                    </div>
                </div>

                <div class="mt-4">
                    <p v-if="act.state === 'waiting' || act.state === 'searching'" class="text-sm text-gray-500 dark:text-gray-400">{{ __('messages.searching_youtube') }}</p>

                    <div v-else-if="act.state === 'unavailable' || act.state === 'failed'" class="text-sm text-gray-600 dark:text-gray-300 flex flex-wrap items-center gap-3">
                        <span>@{{ act.message }}</span>
                        <button v-if="searchAvailable" type="button" class="ap-text-action text-[var(--brand-blue)] font-semibold" @click="search(act)">{{ __('messages.try_again') }}</button>
                    </div>

                    <template v-else-if="act.state === 'done'">
                        <p v-if="act.videos.length" class="text-sm text-gray-600 dark:text-gray-300 mb-3">@{{ act.suggested ? t.suggestedHint : t.unsureHint }}</p>
                        <p v-else class="text-sm text-gray-600 dark:text-gray-300 mb-3">{{ __('messages.no_videos_found') }}</p>

                        <div v-if="act.videos.length" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                            <div v-for="video in shownVideos(act)" :key="video.id"
                                 class="relative rounded-lg border-2 overflow-hidden transition-colors flex sm:block"
                                 :class="isChosen(act, video) ? 'border-[var(--brand-blue)]' : 'border-gray-200 dark:border-gray-600'">
                                {{-- On a phone a candidate is a row, its picture at the side, so six do not fill six screens. --}}
                                <div class="aspect-video w-32 flex-shrink-0 self-start sm:w-auto bg-gray-100 dark:bg-gray-700 relative">
                                    <iframe v-if="previewing === video.id && video.embed_url" :src="video.embed_url" :title="video.title"
                                            class="w-full h-full" frameborder="0"
                                            allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                                            referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
                                    <template v-else>
                                        <img v-if="video.thumbnail" :src="video.thumbnail" alt="" class="w-full h-full object-cover" loading="lazy">
                                        <button v-if="video.embed_url" type="button" @click="previewing = video.id" :aria-label="t.preview + ': ' + video.title"
                                                class="absolute inset-0 flex items-center justify-center bg-black/20 hover:bg-black/40 transition-colors focus:outline-none focus:ring-2 focus:ring-inset focus:ring-[var(--brand-blue)]">
                                            <span class="flex items-center justify-center w-12 h-12 rounded-full bg-black/60 text-white">
                                                <svg class="w-6 h-6" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg>
                                            </span>
                                        </button>
                                    </template>
                                </div>
                                <div class="min-w-0 flex-1">
                                <button type="button" class="block w-full text-start p-3 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-[var(--brand-blue)]"
                                        :aria-pressed="isChosen(act, video) ? 'true' : 'false'" :disabled="isViewer" @click="choose(act, video)">
                                    <span class="block text-sm font-medium text-gray-900 dark:text-gray-100 line-clamp-2" dir="auto">@{{ video.title }}</span>
                                    <span class="mt-1 flex flex-wrap items-center gap-x-2 text-xs text-gray-500 dark:text-gray-400">
                                        <bdi>@{{ video.channelTitle }}</bdi>
                                        <span>@{{ formatViews(video.viewCount) }}</span>
                                        <span v-if="video.match === 'strong'" class="font-semibold text-green-700 dark:text-green-400">@{{ t.channelMatches }}</span>
                                    </span>
                                    <span v-if="isChosen(act, video)" class="mt-2 inline-flex items-center gap-1 text-xs font-semibold text-[var(--brand-blue)]">
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" /></svg>
                                        @{{ t.chosen }}
                                    </span>
                                </button>
                                <a :href="video.url" target="_blank" rel="noopener noreferrer" class="block px-3 pb-3 text-xs font-medium text-[var(--brand-blue)] hover:underline">@{{ t.watch }}</a>
                                </div>
                            </div>
                        </div>

                        <button v-if="act.videos.length > 3" type="button" class="mt-3 ap-text-action text-sm font-semibold text-[var(--brand-blue)]" @click="act.expanded = !act.expanded">
                            @{{ act.expanded ? t.showLess : t.showMore }}
                        </button>
                    </template>

                    <form v-if="act.state === 'done' || act.state === 'failed'" class="mt-4 flex flex-wrap items-center gap-2" @submit.prevent="search(act)">
                        <label class="sr-only" :for="'video-query-' + act.id">{{ __('messages.videos_search_label') }}</label>
                        <input :id="'video-query-' + act.id" v-model="act.query" type="search" maxlength="100" dir="auto"
                               class="flex-1 min-w-[12rem] rounded-xl border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm">
                        <x-secondary-button type="submit">{{ __('messages.search') }}</x-secondary-button>
                    </form>

                    <div v-if="!isViewer && act.state !== 'waiting' && act.state !== 'searching'" class="mt-4 flex flex-wrap items-center justify-end gap-3">
                        <button v-if="act.state !== 'unavailable'" type="button" class="ap-text-action text-sm font-semibold text-gray-600 dark:text-gray-300" @click="skip(act)" :disabled="act.saving">{{ __('messages.skip') }}</button>
                        <x-secondary-button v-if="act.chosen" v-on:click="save(act)" v-bind:disabled="act.saving">{{ __('messages.save') }}</x-secondary-button>
                    </div>
                    <p v-if="act.error" class="mt-2 text-sm text-red-600 dark:text-red-400" role="alert">@{{ act.error }}</p>
                </div>
            </li>
        </ul>

        <details v-if="skipped.length" class="ap-card rounded-xl p-4 sm:p-5">
            <summary class="cursor-pointer text-sm font-semibold text-gray-700 dark:text-gray-300">@{{ skippedHeading }}</summary>
            <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">{{ __('messages.videos_skipped_help') }}</p>
            <ul class="mt-3 divide-y divide-gray-100 dark:divide-gray-700" role="list">
                <li v-for="act in skipped" :key="act.id" class="py-2 flex items-center justify-between gap-3">
                    <span class="min-w-0 text-sm text-gray-900 dark:text-gray-100"><bdi>@{{ act.name }}</bdi></span>
                    <button v-if="!isViewer" type="button" class="ap-text-action text-sm font-semibold text-[var(--brand-blue)]" @click="restore(act)">{{ __('messages.videos_offer_again') }}</button>
                </li>
            </ul>
        </details>
    </div>
</div>

<style {!! nonce_attr() !!}>#videos-app[v-cloak] { display: none; }</style>
<script src="{{ asset('js/vue.global.prod.js') }}" {!! nonce_attr() !!}></script>
<script {!! nonce_attr() !!}>
    window.VideosTabConfig = @json($videosTabConfig);
</script>
@php
    request()->attributes->set('page_vite_entries', array_merge(request()->attributes->get('page_vite_entries', []), ['resources/js/pages/videos-tab.js']));
@endphp
