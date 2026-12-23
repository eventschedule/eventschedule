{{-- Sign-ups in the last 24 hours: the count, a bar per hour with that hour's plan upgrades
     beside it, and how far those people have got. One of the four panels at the top (it was the
     foot of the Now card until 2026-11); the Sign-ups card further down (_signups) keeps the list
     of who they are. Read from the audit log, so it ignores the page's filters and tracking. --}}
<section class="realtime-panel-signups ap-card rounded-xl p-4 sm:p-6" aria-labelledby="realtime-signups-panel-heading">
    <div class="grid grid-cols-1 sm:grid-cols-[auto_minmax(0,1fr)] gap-x-6 gap-y-3 items-end">
        <div class="flex items-center gap-3 min-w-0">
            <span class="dashboard-stat-value text-3xl font-bold leading-none tabular-nums text-gray-900 dark:text-white">@{{ fmt(signups.total || 0) }}</span>
            <div class="min-w-0">
                <h2 id="realtime-signups-panel-heading" class="text-sm font-semibold text-gray-900 dark:text-white">@{{ msg.signups }}</h2>
                <p class="text-xs text-gray-500 dark:text-gray-400">
                    @{{ msg.last24h }}<template v-if="lastSignupAgo !== null"> · @{{ msg.lastSignup.replace(':time', ago(lastSignupAgo, true)) }}</template><template v-if="p.filtered"> · @{{ msg.notFiltered }}</template>
                </p>
            </div>
        </div>

        {{-- When they came, and when schedules moved to a paid plan: two bars per hour on one
             scale, the hour that just passed last. Upgrades are the feed's (its Upgrades chip),
             in the feed's green; the key beside the title tells the two apart. An hour with no
             sign-up keeps its grey baseline; an hour with no upgrade has none, so the green
             stands out. --}}
        <div class="min-w-0" role="img" :aria-label="msg.perHour + ': ' + msg.signups + ' ' + fmt(signups.total || 0) + ', ' + msg.upgrades + ' ' + fmt(signups.upgrades || 0)">
            <div class="mb-1 flex flex-wrap items-center justify-between gap-x-3 gap-y-1" aria-hidden="true">
                <h3 class="text-xs font-medium text-gray-600 dark:text-gray-400">@{{ msg.perHour }}</h3>
                <span class="inline-flex items-center gap-3 text-xs text-gray-500 dark:text-gray-400" data-signups-key>
                    <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm bg-[var(--brand-blue)]"></span>@{{ msg.signups }}</span>
                    <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm realtime-upgrade-fill"></span>@{{ msg.upgrades }}</span>
                </span>
            </div>
            {{-- An hour's two bars sit closer to each other than to the next hour's. --}}
            <div class="flex items-end gap-1.5 h-12">
                <span v-for="(bar, index) in hourBars" :key="index" class="flex-1 flex items-end gap-0.5 h-full" :title="bar.title">
                    <span class="flex-1 rounded-sm transition-all duration-200"
                          :class="bar.count ? 'bg-[var(--brand-blue)]' : 'bg-gray-200 dark:bg-gray-700'"
                          :style="{ height: bar.count ? bar.height + '%' : '2px' }"></span>
                    <span class="flex-1 rounded-sm realtime-upgrade-fill transition-all duration-200"
                          :style="{ height: bar.upgrades ? bar.upgradeHeight + '%' : '0' }"></span>
                </span>
            </div>
            <div class="mt-1 flex justify-between text-[11px] tabular-nums text-gray-500 dark:text-gray-400" aria-hidden="true">
                <span>@{{ ago(86399, true) }}</span><span>@{{ msg.axisNow }}</span>
            </div>
        </div>
    </div>

    {{-- Which homepage sent them, while two are tested against each other. "Other" is everybody the
         test did not send: another page, or before it began. --}}
    <dl v-if="signups.homepages && signups.homepages.length" class="mt-4 flex flex-wrap gap-x-5 gap-y-1 text-sm" data-signups-homepages>
        <div v-for="page in signups.homepages" :key="page.key" class="inline-flex items-baseline gap-1.5">
            <dt class="text-gray-600 dark:text-gray-400">@{{ page.label }}</dt>
            <dd class="font-semibold tabular-nums text-gray-900 dark:text-white">@{{ fmt(page.count) }}</dd>
        </div>
    </dl>

    {{-- How far these people have got: the steps after the account itself, which is the count
         above, each with the share who reached it. Cells, not a sentence: as a sentence it
         wrapped and left an arrow starting a line. --}}
    <ol v-if="signups.total" class="mt-4 grid grid-cols-3 gap-x-4 gap-y-3">
        <li v-for="step in signups.steps.slice(1)" :key="step.key" class="min-w-0">
            <p class="flex items-baseline gap-1.5">
                <span class="text-lg font-semibold leading-6 tabular-nums text-gray-900 dark:text-white">@{{ fmt(step.count) }}</span>
                <span class="text-xs tabular-nums text-gray-500 dark:text-gray-400">@{{ stepShare(step) }}%</span>
            </p>
            <p class="text-xs leading-tight text-gray-700 dark:text-gray-300">@{{ step.label }}</p>
            <div class="mt-1.5 h-1.5 rounded-full overflow-hidden bg-gray-200 dark:bg-gray-700" aria-hidden="true">
                <div class="h-full rounded-full bg-[var(--brand-button-bg)] transition-all duration-200" :style="{ width: stepShare(step) + '%' }"></div>
            </div>
        </li>
    </ol>
</section>
