{{-- The promotions network ("On this site") and web push are described only where they can be
     used: on hosted each is hidden while the operator has not switched it on; a selfhost operator
     reads about both either way. --}}
@php
    $guidePromotions = config('ads.enabled') || ! config('app.hosted');
    $guidePush = \App\Services\Messaging\OneSignalService::isConfigured() || ! config('app.hosted');
@endphp
<x-docs-page
    key="boost"
    title="Boost Setup Guide: Meta Ads and Promotions - Event Schedule"
    plan="pro"
    :description="$guidePromotions ? 'Learn how to promote your events with Boost: Facebook and Instagram ad campaigns, and promoted cards on other schedules on the same site.' : 'Learn how to promote your events with Boost: Facebook and Instagram ad campaigns, built from the event and managed for you.'"
    :lede="$guidePromotions ? 'Promote your events two ways from one page: Facebook and Instagram ads bought through Meta, and promoted cards shown on other schedules on the same site.' : 'Promote your events with Facebook and Instagram ads bought through Meta, built from the event and managed for you.'"
>
    <x-slot:toc>
        <x-doc-nav-link href="#overview">Overview</x-doc-nav-link>
        @if ($guidePromotions)
        <x-doc-nav-link href="#on-network">On-Network Promotions</x-doc-nav-link>
        <x-doc-nav-link href="#on-network-pricing" sub>Choosing How You Pay</x-doc-nav-link>
        <x-doc-nav-link href="#on-network-review" sub>Review</x-doc-nav-link>
        <x-doc-nav-link href="#on-network-hosting" sub>Hosting Other Schedules' Promotions</x-doc-nav-link>
        @endif
        <x-doc-nav-link href="#quick-mode">Quick Mode</x-doc-nav-link>
        <x-doc-nav-link href="#boost-from-event" sub>The Boost Event Button on an Event</x-doc-nav-link>
        <x-doc-nav-link href="#advanced-mode">Advanced Mode</x-doc-nav-link>
        <x-doc-nav-link href="#smart-defaults">Smart Defaults</x-doc-nav-link>
        <x-doc-nav-link href="#managing-campaigns">Managing Campaigns</x-doc-nav-link>
        <x-doc-nav-link href="#spending-limits">Spending Limits</x-doc-nav-link>
        <x-doc-nav-link href="#analytics">Analytics</x-doc-nav-link>
        <x-doc-nav-link href="#billing">Billing &amp; Refunds</x-doc-nav-link>
        <x-doc-nav-link href="#partners">Boosting Under Your Own Page</x-doc-nav-link>
        <x-doc-nav-link href="#partners-requests" sub>Every Boost Is a Request</x-doc-nav-link>
        <x-doc-nav-link href="#partners-campaigns" sub>Campaigns and Statements</x-doc-nav-link>
        <x-doc-nav-link href="#tips">Tips</x-doc-nav-link>
        <x-doc-nav-link href="#see-also">See Also</x-doc-nav-link>
    </x-slot:toc>

    <!-- Overview -->
    <section id="overview" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
            </svg>
            Overview
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Boost turns an event you have already published into a paid promotion, without needing ad manager experience. It lives under <strong class="text-gray-900 dark:text-white">Boost</strong> in the sidebar,
            @if ($guidePromotions)
            an entry that is there only when the site has at least one of the two channels below set up. It sells two different things from the same page, and each one is set up, priced and reported separately.
            @else
            an entry that is there only when the site has Facebook and Instagram ads set up.
            @endif
        </p>

        <x-doc-screenshot id="boost--page" alt="The Boost Event form for Facebook and Instagram: the event summary, the ad budget slider and the ad preview" loading="eager" />

        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Channel</th>
                        <th>Where the promotion appears</th>
                        <th>What you pay</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Facebook &amp; Instagram</span></td>
                        <td>A real Meta ad campaign, created and managed for you on Facebook and Instagram</td>
                        <td>Your ad budget, plus a service fee on hosted sites</td>
                    </tr>
                    @if ($guidePromotions)
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">On this site</span></td>
                        <td>A promoted card on other schedules' public pages on the same Event Schedule site</td>
                        <td>Per 1,000 views or per click, with no service fee</td>
                    </tr>
                    @endif
                </tbody>
            </table>
        </div>

        @if ($guidePromotions)
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Both are bought the same way: open <strong class="text-gray-900 dark:text-white">Boost</strong>, press <strong class="text-gray-900 dark:text-white">Boost Event</strong> at the end of the title row, pick one of your upcoming events in the dialog, then press the channel's button: <strong class="text-gray-900 dark:text-white">On this site</strong> or <strong class="text-gray-900 dark:text-white">Facebook &amp; Instagram</strong>. A channel's button appears only if the site has that channel set up, so you may see one or both. If the schedule you have picked is on the Free plan, or all of your schedules are, the page shows a Pro plan notice and no Boost Event button.
        </p>
        @else
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            To buy one, open <strong class="text-gray-900 dark:text-white">Boost</strong>, press <strong class="text-gray-900 dark:text-white">Boost Event</strong> at the end of the title row, pick one of your upcoming events in the dialog, then press <strong class="text-gray-900 dark:text-white">Facebook &amp; Instagram</strong>. If the schedule you have picked is on the Free plan, or all of your schedules are, the page shows a Pro plan notice and no Boost Event button.
        </p>
        @endif

        <p class="text-gray-600 dark:text-gray-300 mb-4">
            With Boost you can:
        </p>
        <ul class="doc-list mb-6">
            <li>Promote any published upcoming or in-progress event on a Pro schedule. Draft events cannot be boosted.</li>
            <li>Set your own budget, from the site minimum up to your current <a href="#spending-limits" class="doc-link">spending limit</a>.</li>
            <li>Run Meta ads on Facebook and Instagram, with the audience built automatically from the event.</li>
            <li>Refine the audience by age and interests, and rewrite the ad copy, in Advanced Mode.</li>
            <li>Track impressions, reach, clicks and conversions, refreshed every 15 minutes.</li>
            <li>Get unspent budget back automatically when the campaign ends.</li>
        </ul>

        <div class="doc-callout doc-callout-plan">
            <div class="doc-callout-title">Boost is a Pro feature</div>
            <p>
                <x-doc-badge plan="pro" link /> The schedule that pays for the campaign must be on a <a href="{{ marketing_url('/pricing') }}" class="doc-link">Pro plan</a> or higher. Selfhosted installations count as Enterprise, so the plan gate never blocks anything there.
            </p>
            <p class="mt-2">
                On hosted sites you also need a verified phone number on your account before you can buy. If yours is missing, Boost sends you to <a href="{{ route('marketing.docs.account_settings') }}#profile" class="doc-link">Account Settings</a> to add and verify it.
            </p>
        </div>

        <p class="text-gray-600 dark:text-gray-300">
            The Facebook and Instagram channel offers two modes: <strong class="text-gray-900 dark:text-white">Quick Mode</strong>, which fills everything in for you, and <strong class="text-gray-900 dark:text-white">Advanced Mode</strong>, which exposes the budget type, schedule, audience and creative.
            @if ($guidePromotions)
            On-network promotions have a single form and no advanced mode.
            @endif
        </p>
        <p class="text-gray-600 dark:text-gray-300 mt-4">
            Amounts on this page are the defaults, in US dollars. A site can set its own minimums and its own currency for each channel, and the forms always show the figures that apply.
        </p>
    </section>

    @if ($guidePromotions)
    <!-- On-Network Promotions -->
    <section id="on-network" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.34 15.84c-.688-.06-1.386-.09-2.09-.09H7.5a4.5 4.5 0 110-9h.75c.704 0 1.402-.03 2.09-.09m0 9.18c.253.962.584 1.892.985 2.783.247.55.06 1.21-.463 1.511l-.657.38c-.551.318-1.26.117-1.527-.461a20.845 20.845 0 01-1.44-4.282m3.102.069a18.03 18.03 0 01-.59-4.59c0-1.586.205-3.124.59-4.59m0 9.18a23.848 23.848 0 018.835 2.535M10.34 6.66a23.847 23.847 0 008.835-2.535m0 0A23.74 23.74 0 0018.795 3m.38 1.125a23.91 23.91 0 011.014 5.395m-1.014 8.855c-.118.38-.245.754-.38 1.125m.38-1.125a23.91 23.91 0 001.014-5.395m0-3.46c.495.413.811 1.035.811 1.73 0 .695-.316 1.317-.811 1.73m0-3.46a24.347 24.347 0 010 3.46" />
            </svg>
            On-Network Promotions
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Alongside Facebook and Instagram, some Event Schedule sites run their own promotions network. Your event appears as a promoted card on other schedules' public pages, in front of people already browsing events on the same site. The channel is called <strong class="text-gray-900 dark:text-white">On this site</strong> in the Boost Event dialog.
        </p>
        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Availability</div>
            <p>This is a per-site feature: it only appears if the operator of your Event Schedule site has switched it on. If you do not see an <strong>On this site</strong> button when you press Boost Event, the site is not running a promotions network.</p>
            <p class="mt-2">Promoted cards are only ever shown on <strong>free-plan</strong> schedules' public pages. Pro and Enterprise schedules never carry them, so the pool of pages your promotion can appear on is smaller than the site's total traffic.</p>
        </div>

        <h3 id="on-network-eligibility" class="doc-subheading">What you can promote</h3>
        <ul class="doc-list mb-6">
            <li>The schedule buying the promotion must be on a <strong class="text-gray-900 dark:text-white">Pro plan</strong> or higher, and you must be a member of it.</li>
            <li>The event must be <strong class="text-gray-900 dark:text-white">publicly visible</strong>. Draft, internal and unlisted events are rejected, because nobody clicking the card could open them.</li>
            <li>If another schedule added your schedule to their event, the invitation has to be accepted before you can promote it.</li>
            <li>You can run up to <strong class="text-gray-900 dark:text-white">2</strong> on-network campaigns at a time by default. This cap is separate from the Facebook and Instagram one, so neither channel uses up the other's slots.</li>
        </ul>

        <h3 id="on-network-card" class="doc-subheading">Writing the card</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The form is one page, <strong class="text-gray-900 dark:text-white">Promote on the Event Schedule network</strong>, with a link back to Boost above its title and three cards: Creative, Budget &amp; Duration and Targeting. The Creative card asks for two pieces of copy, and <strong class="text-gray-900 dark:text-white">How it will look</strong> previews the result using the exact card component visitors will see, so what you approve is what ships:
        </p>
        <ul class="doc-list mb-6">
            <li><strong>Headline</strong> - up to 80 characters. Leave it empty and the event name is used.</li>
            <li><strong>Short description</strong> - up to 180 characters, shown under the headline.</li>
        </ul>
        <p class="text-gray-600 dark:text-gray-300 mb-6">
            The image is your event's flyer, and the card is labelled <strong class="text-gray-900 dark:text-white">Promoted</strong> with your schedule name underneath. There is nothing else to design.
        </p>

        <h3 id="on-network-pricing" class="doc-subheading">Choosing how you pay</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            You prepay a fixed budget and, under <strong class="text-gray-900 dark:text-white">How you want to pay</strong>, pick one of two pricing models. The rates are set by the site operator and are shown next to each option:
        </p>
        <ul class="doc-list mb-6">
            <li><strong>Per 1,000 views (CPM)</strong> - you pay for every thousand times your promotion is shown. Best when you want maximum visibility for an event with broad appeal.</li>
            <li><strong>Per click (CPC)</strong> - you pay only when someone clicks through to your event. Views are free, so this is the safer choice when you care about visits rather than awareness.</li>
        </ul>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The budget starts at the site minimum, $5 by default, and is capped by your current <a href="#spending-limits" class="doc-link">per-campaign spending limit</a>. The rate you buy at is stored on the campaign, so a later rate change never re-prices something you have already paid for.
        </p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Two lines under the budget field tell you different things, and both matter. The first is what your budget buys at the current rate. The second is how much traffic the site's eligible schedules have actually been getting recently, and for CPM it estimates how many days delivering your budget in full would take. A large budget cannot deliver more views than the site has visitors.
        </p>
        <p class="text-gray-600 dark:text-gray-300 mb-6">
            Start and end dates are optional. With no end date the campaign runs until the budget is exhausted or the event is over.
        </p>
        <p class="text-gray-600 dark:text-gray-300 mb-6">
            If the schedule has boost credit that covers the whole budget, the promotion is paid from it and no card is asked for. If the credit is less than the budget, it is not used and the card pays all of it. See <a href="#billing" class="doc-link">How you pay</a>.
        </p>

        <h3 id="on-network-targeting" class="doc-subheading">Targeting</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Targeting is optional, and leaving it empty reaches the widest audience:
        </p>
        <ul class="doc-list mb-6">
            <li><strong>Show on these kinds of schedules</strong> - restrict to event, venue or curator schedules, so a gig promotion can run on venue pages and nowhere else.</li>
            <li><strong>Show to visitors in these countries</strong> - your promotion is only shown to visitors in the countries you tick. Useful for a local event on a site with international traffic.</li>
        </ul>
        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Narrow targeting can stall a campaign</div>
            <p>Every filter you add reduces the pages your promotion can appear on. If you target a country the site gets little traffic from, the campaign may spend slowly or not at all. Your budget is not lost: unspent money is refunded when the campaign ends.</p>
        </div>

        <h3 id="on-network-review" class="doc-subheading">Review</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Press <strong class="text-gray-900 dark:text-white">Submit promotion</strong> to pay and send it in. Because your promotion appears on other people's schedules, your first campaigns are checked by the site operator before they go live. You will see <strong class="text-gray-900 dark:text-white">Awaiting review</strong> on the campaign until then, usually for about one business day, and you get an email either way. A rejected campaign is refunded in full, and the reason the operator gave is shown on the campaign page.
        </p>
        <p class="text-gray-600 dark:text-gray-300 mb-6">
            Once you have a track record of approved campaigns that actually delivered, three by default, later ones start immediately. A single rejection puts your schedule back into the review queue for good.
        </p>

        <h3 id="on-network-results" class="doc-subheading">Results</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The campaign page opens with four figures: Views, Clicks, CTR and Spend. The <strong class="text-gray-900 dark:text-white">Delivery</strong> card under them shows a bar of what is spent against what remains, then the budget, the cost per click, the cost per 1,000 views, unique visitors, and the tickets sold through the campaign with their revenue. <strong class="text-gray-900 dark:text-white">Daily delivery</strong> charts views against clicks once there is more than one day of data.
        </p>
        <p class="text-gray-600 dark:text-gray-300 mb-6">
            Two more cards break the results down: <strong class="text-gray-900 dark:text-white">Where your viewers are</strong>, by country, with views and clicks for each, and <strong class="text-gray-900 dark:text-white">Where it ran</strong>, by the kind of schedule your promotion appeared on. Individual host schedules are never named: placement is reported by type and by count, not by page.
        </p>

        <h3 id="on-network-pauses" class="doc-subheading">When a campaign pauses itself</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-6">
            Two housekeeping rules can pause a live promotion. If the event stops being publicly visible, for example it is switched to draft or deleted, the campaign is paused rather than left looking live while it silently cannot serve. And a per-click campaign whose click-through rate stays extremely low after several thousand impressions is paused too, so weak creative does not consume host pages indefinitely without ever billing. In both cases the budget is still yours, and is settled and refunded if the campaign stays paused.
        </p>

        <h3 id="on-network-cancelling" class="doc-subheading">Cancelling</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-6">
            You can cancel at any time, including while a campaign is awaiting review. You keep what has already been delivered and the unspent remainder of your budget is returned, to your card if you paid by card, or to your account balance if you paid from credit. The same applies when a campaign ends on its own, whether it ran out of budget, reached its end date, or its event finished.
        </p>

        <h3 id="on-network-hosting" class="doc-subheading">Hosting other schedules' promotions</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The network works both ways: if promotions can appear on other schedules' pages, they can appear on yours. If you would rather they did not, turn on <strong class="text-gray-900 dark:text-white">Do not show other schedules' promotions</strong> in the <a href="{{ route('marketing.docs.creating_schedules') }}#settings-advanced" class="doc-link">Advanced</a> row of the schedule's Settings tab. It is free on every plan, including Free, and it does not stop you buying promotions of your own.
        </p>
        <p class="text-gray-600 dark:text-gray-300">
            The one toggle covers everything a site might place on your pages, so it also turns off <a href="{{ route('marketing.docs.managing_schedules') }}#plan" class="doc-link">ads</a> if the site you are on runs those as well. Paid schedules never carry either, so the toggle only changes anything while you are on the Free plan.
        </p>
    </section>
    @endif

    <!-- Quick Mode -->
    <section id="quick-mode" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 13.5l10.5-11.25L12 10.5h8.25L9.75 21.75 12 13.5H3.75z" />
            </svg>
            Quick Mode
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Quick Mode is the fastest way to launch a Facebook and Instagram campaign. It is what you get by default when you choose that channel.
        </p>

        <ol class="doc-steps doc-steps--compact">
            <li class="doc-step">
                <h4 class="doc-step-title">Select an event</h4>
                <p class="text-gray-600 dark:text-gray-300">Press <strong class="text-gray-900 dark:text-white">Boost Event</strong> on the Boost page and pick an upcoming event, or press <strong class="text-gray-900 dark:text-white">Boost Event</strong> on the event's own edit page. Boost pulls in the name, date, venue and image automatically.</p>
            </li>
            <li class="doc-step">
                <h4 class="doc-step-title">Read the warnings</h4>
                <p class="text-gray-600 dark:text-gray-300">If the event has no image, no description, no location, starts within 24 hours or is more than 90 days away, Boost says so before you spend anything.</p>
            </li>
            <li class="doc-step">
                <h4 class="doc-step-title">Set your budget</h4>
                <p class="text-gray-600 dark:text-gray-300">Drag the slider under <strong class="text-gray-900 dark:text-white">Ad Budget</strong>. It runs from the site minimum, $10 by default, in steps of 5, up to whichever is lower, your current spending limit or $500, and opens on the budget Boost suggests. The cost breakdown and the amount on the button update as you drag. While your limit is no higher than the minimum, as it is for a new schedule, there is nothing to choose and the budget is shown as a figure with no slider.</p>
            </li>
            <li class="doc-step">
                <h4 class="doc-step-title">Check the run dates</h4>
                <p class="text-gray-600 dark:text-gray-300">A line under the slider tells you how many days the ad will run and the date it ends. Boost picks that window from the event date; use Advanced Mode to change it.</p>
            </li>
            <li class="doc-step">
                <h4 class="doc-step-title">Preview the ad</h4>
                <p class="text-gray-600 dark:text-gray-300">The <strong class="text-gray-900 dark:text-white">Ad Preview</strong> card, beside the form on a wide screen and under the budget on a phone, shows the headline, text, image and call to action exactly as Meta will render them.</p>
            </li>
            <li class="doc-step">
                <h4 class="doc-step-title">Pay and launch</h4>
                <p class="text-gray-600 dark:text-gray-300">Pay by card, or straight from your boost credit if the balance covers the whole total, and press <strong class="text-gray-900 dark:text-white">Boost for</strong> with the amount. You land on the campaign's own page while the campaign is created on Meta in the background, and it is listed on your Boost page from then on.</p>
            </li>
        </ol>

        <div class="doc-callout doc-callout-tip">
            <div class="doc-callout-title">Tip</div>
            <p>Quick Mode uses <a href="#smart-defaults" class="doc-link">smart defaults</a> based on your event's details. For most events this is all you need. If you want to change the audience or the wording, use the <strong>Customize targeting &amp; creative</strong> link at the bottom of the form to switch to Advanced Mode.</p>
        </div>

        <h3 id="boost-from-event" class="doc-subheading">The Boost Event Button on an Event</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Once an event has been saved, its edit page carries a <strong class="text-gray-900 dark:text-white">Boost Event</strong> button: beside <strong class="text-gray-900 dark:text-white">Actions</strong> at the top on a wide screen, and as the first entry of the Actions menu on a smaller one. A new event has no Boost button until it is saved. The button always opens the Facebook and Instagram form above{{ $guidePromotions ? '; on-network promotions are started from the Boost page' : '' }}.
        </p>
        <ul class="doc-list mb-6">
            <li>If the event has no name or start date yet, or has already started, the button says so and goes no further.</li>
            <li>If the schedule is on the Free plan, the button opens the upgrade prompt.</li>
            <li>If the site has no Facebook and Instagram channel, the button says that Boost requires Meta Ads to be configured.</li>
            <li>While the event has an active or paused campaign, the button reads <strong class="text-gray-900 dark:text-white">Boosted</strong> with the campaign's reach, and opens that campaign.</li>
        </ul>
    </section>

    <!-- Advanced Mode -->
    <section id="advanced-mode" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-9.75 0h9.75" />
            </svg>
            Advanced Mode
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Advanced Mode gives you control over the Facebook and Instagram campaign. Open it with the <strong class="text-gray-900 dark:text-white">Customize targeting &amp; creative</strong> link at the bottom of the Quick Mode form; <strong class="text-gray-900 dark:text-white">Use simple boost</strong>, in the same place on the page that opens, takes you back. The page is titled <strong class="text-gray-900 dark:text-white">Advanced Boost</strong> and runs down four numbered cards: Budget &amp; Duration, Targeting, Creative, then Review &amp; Pay, which ends in <strong class="text-gray-900 dark:text-white">Launch Boost</strong>.
        </p>

        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Setting</th>
                        <th>Step</th>
                        <th>Description</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Ad Budget</span></td>
                        <td>1</td>
                        <td>Typed rather than dragged, so the full range up to your spending limit is available</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Budget Type</span></td>
                        <td>1</td>
                        <td>Lifetime budget (total spend over the campaign) or daily budget (spend per day). Lifetime is the default</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Start Date and End Date</span></td>
                        <td>1</td>
                        <td>Replace the dates Boost worked out from the event</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Objective</span></td>
                        <td>1</td>
                        <td>Awareness, Traffic or Engagement. Awareness is the default</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Min Age and Max Age</span></td>
                        <td>2</td>
                        <td>Narrow the audience within Meta's 18 to 65 range</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Interests</span></td>
                        <td>2</td>
                        <td>Search Meta's interest catalogue and add or remove categories. Boost pre-fills one based on the event category</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Placements</span></td>
                        <td>2</td>
                        <td>Facebook Feed and Instagram, either or both. Meta chooses the exact positions within each platform</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Translate ad copy to English</span></td>
                        <td>3</td>
                        <td>Offered when the schedule is not in English. Regenerates the three text fields in English; unticking restores what you had</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Headline</span></td>
                        <td>3</td>
                        <td>Up to 40 characters, replacing the generated headline</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Primary Text</span></td>
                        <td>3</td>
                        <td>Up to 125 characters, the main body of the ad</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Description</span></td>
                        <td>3</td>
                        <td>Up to 30 characters, the link description shown below the headline</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Call to Action</span></td>
                        <td>3</td>
                        <td>Learn More, Get Tickets, Sign Up or Book Now</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">The location is not editable</div>
            <p>The Targeting card opens with the <strong>Location</strong> Boost derived from the event, but it is read-only. To change where the ad runs, change the event's venue or its online URL and start a new boost.</p>
        </div>
    </section>

    <!-- Smart Defaults -->
    <section id="smart-defaults" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 18v-5.25m0 0a6.01 6.01 0 001.5-.189m-1.5.189a6.01 6.01 0 01-1.5-.189m3.75 7.478a12.06 12.06 0 01-4.5 0m3.75 2.383a14.406 14.406 0 01-3 0M14.25 18v-.192c0-.983.658-1.823 1.508-2.316a7.5 7.5 0 10-7.517 0c.85.493 1.509 1.333 1.509 2.316V18" />
            </svg>
            Smart Defaults
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Boost classifies every event before it proposes anything. An event with a venue and no online URL is <strong class="text-gray-900 dark:text-white">in person</strong>; one with an online URL and no venue is <strong class="text-gray-900 dark:text-white">online</strong>; one with both is <strong class="text-gray-900 dark:text-white">hybrid</strong>. The classification decides the targeting and the wording:
        </p>

        <div class="doc-fields">
            <div class="doc-field">
                <h3 class="font-semibold text-gray-900 dark:text-white mb-2">In-person events</h3>
                <p class="text-sm text-gray-500 dark:text-gray-400">Targeting is a 25 mile radius around the venue's coordinates. If the venue has no coordinates, its country is used instead. The copy names the event, venue and city.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Online events</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Targeting is your schedule's country, or the United States, United Kingdom, Canada and Australia if the schedule is in English and has no country set. The copy leads on watching or streaming from anywhere, and names YouTube or Zoom when the link points there.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Hybrid events</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Targeting is the same venue radius as an in-person event, because that is where the room has to be filled. Only the copy changes: it offers both attending in person and watching online.</p>
            </div>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">
            On top of the location, Boost fills in:
        </p>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Setting</th>
                        <th>How Boost picks it</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Age range</span></td>
                        <td>18 to 65, the full range Meta allows</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Interests</span></td>
                        <td>One interest matched to the event's category, for example Music, Comedy, Theater or Nightlife</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Budget</span></td>
                        <td>Suggested from the cheapest ticket price where the event is ticketed, then capped by your spending limit</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Run dates</span></td>
                        <td>Starts now and ends with the event, clamped to between 3 and 14 days. Events with no date get 7 days</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Call to action</span></td>
                        <td>Get Tickets for a ticketed event with a venue, Sign Up for a ticketed online-only event, and Learn More when the event has no tickets set up</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Destination</span></td>
                        <td>The event's own page on your schedule, which is where every click on the ad lands</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Anything Boost cannot work out well becomes a warning at the top of the form rather than a silent guess. You will be told when the event has no location, no image or no description, when it starts within 24 hours or is more than 90 days away, and when an online event has no tickets so there is nothing to track as a conversion.
        </p>
        <p class="text-gray-600 dark:text-gray-300">
            Every default can be overridden in Advanced Mode, except the location and the destination, which come from the event itself.
        </p>
    </section>

    <!-- Managing Campaigns -->
    <section id="managing-campaigns" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6.429 9.75L2.25 12l4.179 2.25m0-4.5l5.571 3 5.571-3m-11.142 0L2.25 7.5 12 2.25l9.75 5.25-4.179 2.25m0 0L21.75 12l-4.179 2.25m0 0l4.179 2.25L12 21.75 2.25 16.5l4.179-2.25m11.142 0l-5.571 3-5.571-3" />
            </svg>
            Managing Campaigns
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The <strong class="text-gray-900 dark:text-white">Boost</strong> page lists the campaigns you started{{ $guidePromotions ? ' on both channels' : '' }}, active and past, newest first and 20 to a page. A campaign a teammate started is in their list, not yours. If you run more than one schedule, the picker at the end of the title row narrows the list to one.
        </p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Each row gives the event, with its schedule, its channel and the day the campaign was bought, then the status, impressions, clicks, spend and budget. While a campaign is active or paused a bar under the spend shows how much of the budget has gone. The event's name opens the campaign's own page, where <strong class="text-gray-900 dark:text-white">Pause</strong> or <strong class="text-gray-900 dark:text-white">Resume</strong> and <strong class="text-gray-900 dark:text-white">Cancel Campaign</strong> sit at the end of the title row and a link above the title leads back to Boost. Cancelling asks first.
        </p>

        <h3 class="doc-subheading">Campaign Statuses</h3>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Status</th>
                        <th>Description</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Pending Payment</span></td>
                        <td>The campaign was created but payment has not been confirmed yet. It resolves itself within about half an hour, either activating or failing</td>
                    </tr>
                    @if ($guidePromotions)
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Awaiting review</span></td>
                        <td>On-network only. Paid for and waiting on the site operator to approve it</td>
                    </tr>
                    @endif
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Active</span></td>
                        <td>The campaign is running and being delivered</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Paused</span></td>
                        <td>Delivery is temporarily stopped. Resume at any time{{ $guidePromotions ? '. On-network campaigns can also be paused automatically, see above' : '' }}</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Completed</span></td>
                        <td>The campaign has finished: the budget was spent, the end date was reached, or the event is over</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Cancelled</span></td>
                        <td>You cancelled the campaign. Undelivered budget is refunded</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Rejected</span></td>
                        <td>{{ $guidePromotions ? 'Meta disapproved the ad, or the site operator rejected the on-network promotion. Either way a' : 'Meta disapproved the ad. A' }} full refund is issued automatically and the reason is shown on the campaign page</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Failed</span></td>
                        <td>A technical or payment error prevented the campaign from running. Any payment that was taken is released or refunded</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">How many campaigns can run at once</div>
            <p>On hosted sites, the number of concurrent Facebook and Instagram campaigns per schedule depends on your history: new schedules start with 1, rising to 2 after 3 completed campaigns and 3 after 10.{{ $guidePromotions ? ' On-network promotions are capped separately, at 2 by default, so one channel never uses up the other\'s slots.' : '' }} Selfhosted installations use a single fixed limit instead. While a schedule is at its Facebook and Instagram limit, the Quick Mode form is replaced by a notice saying so.</p>
        </div>
    </section>

    <!-- Spending Limits -->
    <section id="spending-limits" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0zm3 0h.008v.008H18V10.5zm-12 0h.008v.008H6V10.5z" />
            </svg>
            Spending Limits
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            To build trust on both sides, hosted sites cap how much you can put into a single campaign. The cap starts low and grows automatically as you complete campaigns:
        </p>

        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Completed Campaigns</th>
                        <th>Max Budget per Campaign</th>
                        <th>Max Concurrent</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">0 (new)</span></td>
                        <td>$10</td>
                        <td>1</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">1</span></td>
                        <td>$25</td>
                        <td>1</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">3</span></td>
                        <td>$50</td>
                        <td>2</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">5</span></td>
                        <td>$100</td>
                        <td>2</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">10</span></td>
                        <td>$250</td>
                        <td>3</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">20</span></td>
                        <td>$500</td>
                        <td>3</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">50+</span></td>
                        <td>$1,000</td>
                        <td>3</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The limit is per schedule, and your current one is shown under the budget heading of both Facebook and Instagram forms. Only completed <strong class="text-gray-900 dark:text-white">Facebook and Instagram</strong> campaigns count towards it, and the increase lands when the campaign is settled, about a day after it finishes.{{ $guidePromotions ? ' On-network promotions are capped by the same ceiling but never raise it.' : '' }} The ladder only ever raises it, and one completed campaign is enough to move it from $10 to $25, so a small first campaign is the way to build a history.
        </p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The top of the ladder is also the most the form accepts: a budget above the site's maximum, $1,000 by default, is refused{{ $guidePromotions ? ' on both channels' : '' }} however long your history is. A site administrator can also set a schedule's limit by hand, higher or lower, and that too stops at the same maximum.
        </p>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Selfhosted installations</div>
            <p>There is no trust ladder when you run your own instance. The per-campaign maximum and the number of concurrent campaigns are fixed values in your configuration, and every schedule gets them from the start.</p>
        </div>
    </section>

    <!-- Analytics -->
    <section id="analytics" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z" />
            </svg>
            Analytics
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            A Facebook and Instagram campaign's own page reports the following, in this order. Figures come from Meta and are pulled in every 15 minutes; the <strong class="text-gray-900 dark:text-white">Campaign Details</strong> card says when they were last updated, beside the campaign's dates and, on hosted sites, the total charged.
        </p>

        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Metric</th>
                        <th>Description</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Impressions</span></td>
                        <td>Total number of times your ad was shown</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Reach</span></td>
                        <td>Number of unique people who saw your ad</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Clicks</span></td>
                        <td>Number of clicks on your ad</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Conversions</span></td>
                        <td>Actions Meta attributed to the ad, which requires a Meta Pixel to be configured for the site</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Budget Utilization</span></td>
                        <td>How much of your budget has been delivered so far, as a bar and as an amount</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">CTR</span></td>
                        <td>Click-through rate (clicks divided by impressions)</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">CPC</span></td>
                        <td>Cost per click</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">CPM</span></td>
                        <td>Cost per 1,000 impressions</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Once the campaign has run for more than a day, a <strong class="text-gray-900 dark:text-white">Daily Performance</strong> chart plots impressions against clicks, and <strong class="text-gray-900 dark:text-white">Ad Creative</strong> at the foot of the page shows the ad as it runs, with the state Meta gives it. 
            @if ($guidePromotions)
            On-network promotions report a different set of numbers, described under <a href="#on-network" class="doc-link">On-Network Promotions</a>.
            @endif

        </p>
        <p class="text-gray-600 dark:text-gray-300">
            Every link in a boosted ad{{ $guidePromotions ? ' or promoted card' : '' }} is tagged, so traffic and ticket sales from a campaign are also visible in your own <a href="{{ route('marketing.docs.analytics') }}#revenue" class="doc-link">Analytics</a>, where boost views, attributed sales, cost per view and cost per sale are reported alongside the rest of your traffic.
        </p>
    </section>

    <!-- Billing & Refunds -->
    <section id="billing" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5z" />
            </svg>
            Billing &amp; Refunds
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Facebook and Instagram campaigns are billed as your ad budget plus a service fee, 20% on eventschedule.com. The fee covers running the campaign on your behalf; the rest is real ad spend on Meta. The full total is shown before you commit.
        </p>

        <h3 class="doc-subheading">How Pricing Works</h3>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Line on the form</th>
                        <th>Example</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Ad Budget (you choose)</td>
                        <td><span class="font-semibold text-gray-900 dark:text-white">$75.00</span></td>
                    </tr>
                    <tr>
                        <td>Service fee (20%)</td>
                        <td><span class="font-semibold text-gray-900 dark:text-white">$15.00</span></td>
                    </tr>
                    <tr>
                        <td>Total</td>
                        <td><span class="font-semibold text-gray-900 dark:text-white">$90.00</span></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">
            @if ($guidePromotions)
            On-network promotions carry <strong class="text-gray-900 dark:text-white">no service fee</strong>: there is no outside ad platform to buy from, so your whole budget is the price. Selfhosted installations add no fee to either channel, and
            @else
            Selfhosted installations add no fee, and
            @endif
            their Facebook and Instagram form has no payment step: Meta bills the site's own ad account.
        </p>

        <h3 class="doc-subheading">How you pay</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            {{ $guidePromotions ? 'Both channels are paid the same way:' : 'A boost is paid one of two ways:' }}
        </p>
        <ul class="doc-list mb-6">
            <li><strong>Card</strong> - paid through Stripe on the boost form. A card already saved on the schedule is offered so you do not have to re-enter it.</li>
            <li><strong>Boost credit</strong> - if the schedule's credit balance covers the entire total, the campaign is paid from it and no card step appears. A partial balance is not used; the whole purchase goes on the card instead.</li>
        </ul>

        <h3 class="doc-subheading">Refund Policy</h3>
        <div class="doc-fields">
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Rejected</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ $guidePromotions ? 'Whether Meta disapproved the ad or the site operator rejected an on-network promotion, the' : 'When Meta disapproves the ad, the' }} entire amount is refunded, ad budget and service fee alike.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Cancelled before any spend</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Full refund of the entire amount.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Cancelled part way through</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">You keep what was delivered. The undelivered budget, plus its share of the service fee, is refunded.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Completed with unspent budget</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Settled automatically about a day after the campaign ends, so late-arriving delivery is counted first. The remaining budget and the proportional service fee are refunded.</p>
            </div>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-6">
            Refunds go back the way you paid: to the card that was charged, or to the schedule's boost credit balance if the campaign was paid from credit.
        </p>

        <h3 class="doc-subheading">Email Notifications</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            You are emailed at each stage of a campaign{{ $guidePush ? ', and get a matching web push notification if you have those switched on' : '' }}:
        </p>
        <ul class="doc-list mb-6">
            <li><strong>Campaign created</strong> - confirmation that the ad is live on Meta</li>
            @if ($guidePromotions)
            <li><strong>Promotion reviewed</strong> - for on-network promotions, when the operator approves or rejects it</li>
            @endif
            <li><strong>75% budget alert</strong> - a heads-up that most of your budget has been spent</li>
            <li><strong>Ad rejected</strong> - sent with the rejection reason and confirmation of the refund</li>
            <li><strong>Campaign completed</strong> - final stats summary with impressions, reach, clicks, and any refund details</li>
        </ul>
    </section>

    <!-- Boosting under a network's own Page -->
    <section id="partners" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0zm6 3a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zm-13.5 0a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z" />
            </svg>
            Boosting Under Your Own Page
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            A network that runs many businesses' schedules from one account can run every boost on those schedules under <strong class="text-gray-900 dark:text-white">its own Facebook Page and Meta ad account</strong>, approving each ad before it goes out. It is switched on per account on eventschedule.com; contact support to have it set up. From then on, a boost on any schedule the account owns runs only under that Page and ad account, never under eventschedule.com's.
        </p>

        <h3 class="doc-subheading" id="partners-setup">Setting up</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The connection is made on the <strong class="text-gray-900 dark:text-white">Boosts</strong> tab of Settings, with the account that owns the schedules: share your ad account and Page with our Meta Business (or sign in with Facebook where that is offered), say how your businesses pay you, and add the card our fee is charged to. The steps are in <a href="{{ route('marketing.docs.account_settings') }}#boosts" class="doc-link">Account Settings, Boosts</a>.
        </p>

        <h3 class="doc-subheading" id="partners-requests">Every boost is a request</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            A business opens an event on its schedule and presses Boost. It builds the ad (headline, text, picture, button, budget, end date and ages) and sends it for approval. Nothing goes to Facebook yet. The network reviews it on <strong class="text-gray-900 dark:text-white">Boost &gt; Requests</strong>, which shows the exact ad, and either approves it or sends it back with a note. Payment is between the network and the business, at the network's own price: when it is in, press <strong class="text-gray-900 dark:text-white">Payment received</strong> and enter your payment reference and the amount. The ad is sent to Facebook as soon as it is both approved and paid, in either order. Facebook then reviews it, as it does every ad, and charges your ad account for what it spends.
        </p>
        <ul class="doc-list mb-4">
            <li><strong>Changing an ad.</strong> A change to the headline, text, description, button, picture or link pauses a running ad and sends it back for approval. A new budget needs paying again. A new end date or audience is applied at once.</li>
            <li><strong>Stopping.</strong> The network or the business can stop a boost at any time. The ad is paused at Facebook and the boost ends; to run again, the business sends a new request. Before it starts, the business can withdraw it instead.</li>
            <li><strong>One request per event.</strong> Pressing Boost on an event that already has an open request opens that request.</li>
        </ul>

        <h3 class="doc-subheading" id="partners-campaigns">Campaigns and statements</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            <strong class="text-gray-900 dark:text-white">Boost &gt; Campaigns</strong> lists every boost that went out, with its schedule, budget, what was paid and under which reference, what it actually spent, and whether that figure is final (it settles a few days after a boost ends). Export it as a spreadsheet to reconcile with your businesses under your own terms.
        </p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Our fee is 20% of the previous month's actual ad spend, as Facebook reports it in your ad account's timezone. Early in each month we charge your card and email an itemized statement: each campaign's spend, the fee, and any correction Facebook made to an earlier month. A boost that stops early simply shows less spend. Statements are on <strong class="text-gray-900 dark:text-white">Boost &gt; Statements</strong>, where a payment your bank asks you to confirm can be completed with Pay now.
        </p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            If Facebook stops answering for your Page or ad account (for example, the access was withdrawn), boosts cannot start and you are emailed. If it stays that way for three days, running boosts are stopped here. Ads already running in your own ad account can keep running at Facebook, so check them there too.
        </p>
        <p class="text-gray-600 dark:text-gray-300 mb-6">
            Every step is also in the <x-link href="{{ route('marketing.docs.developer.api') }}#boosts">API</x-link>, with the account's own key, so your checkout can confirm payments automatically.
        </p>
    </section>

    <!-- Tips -->
    <section id="tips" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 18v-5.25m0 0a6.01 6.01 0 001.5-.189m-1.5.189a6.01 6.01 0 01-1.5-.189m3.75 7.478a12.06 12.06 0 01-4.5 0m3.75 2.383a14.406 14.406 0 01-3 0M14.25 18v-.192c0-.983.658-1.823 1.508-2.316a7.5 7.5 0 10-7.517 0c.85.493 1.509 1.333 1.509 2.316V18" />
            </svg>
            Tips
        </h2>
        <ul class="doc-list mb-6">
            <li><strong>Add an image to the event</strong> - the event image becomes the ad image{{ $guidePromotions ? ' and the promoted card\'s picture' : '' }}. Without one Boost warns you, and the ad has nothing to show.</li>
            <li><strong>Fill in the venue</strong> - the venue's coordinates are what produce a tight local audience. An event with neither a venue nor an online URL falls back to a very broad default.</li>
            <li><strong>Write your own headline for anything unusual</strong> - the generated copy is built from the event name, venue and city. If the appeal of your event is not in its name, say so yourself in Advanced Mode.</li>
            <li><strong>Boost 3 or more days before the event</strong> - campaigns run for between 3 and 14 days, and one that starts within 24 hours of the doors opening may not have time to deliver.</li>
            <li><strong>Boosting before tickets are on sale</strong> - an event with no tickets set up can still be boosted, and its ad carries a Learn More button. Clicks land on the event page. If you have switched on the <a href="{{ route('marketing.docs.creating_schedules') }}#engagement-mailing-list" class="doc-link">&ldquo;Notify me&rdquo; card</a>, visitors can pick <strong class="text-gray-900 dark:text-white">Tell me when tickets go on sale</strong> from the Add to Calendar menu and leave an email address. They join the event's <a href="{{ route('marketing.docs.tickets') }}#interest-list" class="doc-link">interest list</a> and are emailed when tickets go on sale.</li>
            <li><strong>Start with a smaller budget</strong> - a new schedule is capped at $10 anyway, and completing that first campaign is what unlocks the next tier.</li>
            @if ($guidePromotions)
            <li><strong>Pick the pricing model that matches your goal</strong> - for on-network promotions, per-click costs nothing until someone actually visits, while per-1,000-views buys reach whether or not anyone clicks.</li>
            @endif
        </ul>
    </section>

    <!-- See Also -->
    <section id="see-also" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 003 8.25v10.5A2.25 2.25 0 005.25 21h10.5A2.25 2.25 0 0018 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" />
            </svg>
            See Also
        </h2>
        <ul class="doc-list">
            <li><a href="{{ route('marketing.docs.analytics') }}#revenue" class="doc-link">Analytics</a> - see boost views, attributed sales and cost per sale alongside the rest of your traffic</li>
            <li><a href="{{ route('marketing.docs.tickets') }}" class="doc-link">Selling Tickets</a> - set up ticketing so a boosted event has something to convert</li>
            <li><a href="{{ route('marketing.docs.newsletters') }}" class="doc-link">Newsletters</a> - reach the audience you already have, for free</li>
            <li><a href="{{ route('marketing.docs.sharing') }}" class="doc-link">Sharing Your Schedule</a> - more ways to grow your audience</li>
            @if ($guidePromotions)
            <li><a href="{{ route('marketing.docs.creating_schedules') }}#settings-advanced" class="doc-link">Schedule Settings</a> - decline other schedules' promotions on your own pages</li>
            @endif
        </ul>
    </section>


    <x-slot:schema>
        <script type="application/ld+json" {!! nonce_attr() !!}>
        {
            "@context": "https://schema.org",
            "@type": "HowTo",
            "name": "How to Boost Events with Event Schedule",
            "description": "Promote your events with Facebook and Instagram ad campaigns{{ $guidePromotions ? ', or promoted cards on other schedules,' : '' }} using Event Schedule's Boost feature.",
            "totalTime": "PT5M",
            "step": [
                {
                    "@type": "HowToStep",
                    "name": "Select an Event",
                    "text": "Open Boost, press Boost Event and choose an upcoming event, then pick a channel. Boost pulls in the name, date, venue and image automatically.",
                    "url": "{{ url(route('marketing.docs.boost')) }}#quick-mode"
                },
                {
                    "@type": "HowToStep",
                    "name": "Set Your Budget",
                    "text": "Drag the budget slider between the site minimum and your current spending limit. The cost breakdown updates as you drag.",
                    "url": "{{ url(route('marketing.docs.boost')) }}#quick-mode"
                },
                {
                    "@type": "HowToStep",
                    "name": "Launch Your Campaign",
                    "text": "Pay by card or from boost credit and the campaign goes live. Track impressions, reach, clicks and conversions from the campaign page.",
                    "url": "{{ url(route('marketing.docs.boost')) }}#analytics"
                }
            ]
        }
        </script>
    </x-slot:schema>
</x-docs-page>
