<x-docs-page
    key="sharing"
    title="Sharing Your Schedule: Links, Embeds, Feeds - Event Schedule"
    description="Share your schedule: embed it on your site, post it on social media, print a QR code, and let people follow, sign up by email or subscribe to its calendar."
    lede="Reach your audience wherever they are. Embed your schedule on your website, share it on social media, and let people follow you, sign up by email, or subscribe to your calendar."
>
    <x-slot:toc>
        <x-doc-nav-link href="#schedule-url">Your Schedule URL</x-doc-nav-link>
        <x-doc-nav-link href="#embed">Embedding on Your Website</x-doc-nav-link>
        <x-doc-nav-link href="#embed-events" sub>When Someone Opens an Event</x-doc-nav-link>
        <x-doc-nav-link href="#embed-parameters" sub>URL Parameters</x-doc-nav-link>
        <x-doc-nav-link href="#embed-multilingual" sub>One Calendar per Language</x-doc-nav-link>
        <x-doc-nav-link href="#embed-subscribe-form" sub>Embedding a Signup Form</x-doc-nav-link>
        <x-doc-nav-link href="#social">Social Media Sharing</x-doc-nav-link>
        <x-doc-nav-link href="#followers">Building Followers</x-doc-nav-link>
        <x-doc-nav-link href="#managing-followers" sub>Managing Followers</x-doc-nav-link>
        <x-doc-nav-link href="#calendar-feeds">Calendar Subscriptions</x-doc-nav-link>
        <x-doc-nav-link href="#qr-code">QR Codes</x-doc-nav-link>
        <x-doc-nav-link href="#troubleshooting">Embed Troubleshooting</x-doc-nav-link>
        <x-doc-nav-link href="#see-also">See Also</x-doc-nav-link>
    </x-slot:toc>

    <!-- Schedule URL -->
    <section id="schedule-url" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.688a4.5 4.5 0 011.242 7.244l-4.5 4.5a4.5 4.5 0 01-6.364-6.364l1.757-1.757m13.35-.622l1.757-1.757a4.5 4.5 0 00-6.364-6.364l-4.5 4.5a4.5 4.5 0 001.242 7.244" />
            </svg>
            Your Schedule URL
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Every schedule has a public page with its own address. It is how people find and view your events, and everything else on this page (embeds, followers, feeds, the QR code) starts from it.</p>

        <x-doc-screenshot id="sharing--guest-portal" alt="A public schedule page, as a visitor sees it" loading="eager" />

        <p class="text-gray-600 dark:text-gray-300 mb-4">The address has the form <code class="doc-inline-code">{{ route('role.view_guest', ['subdomain' => 'your-schedule-name']) }}</code>. On eventschedule.com the schedule's name comes in front of the site's address; on a selfhosted install it follows it.</p>

        <p class="text-gray-600 dark:text-gray-300 mb-4">You do not have to work it out. In the admin panel the address is shown under the schedule's name, at the top of every tab of that schedule, with two links beside it: <strong class="text-gray-900 dark:text-white">Copy</strong> puts the full address on your clipboard, and <strong class="text-gray-900 dark:text-white">View</strong> opens the page in a new tab once the schedule's email address has been confirmed. Paste it into your website or bio, your social profiles, an email signature, or printed material.</p>

        <p class="text-gray-600 dark:text-gray-300 mb-6">Every event also has its own permanent URL underneath the schedule URL, and every sub-schedule has one too, so you can point people at one strand of your programme instead of the whole calendar.</p>

        <div class="doc-callout doc-callout-plan">
            <div class="doc-callout-title">Your own domain <x-doc-badge plan="enterprise" /></div>
            <p>With an Enterprise plan the schedule can live on your own domain, such as <code class="doc-inline-code">events.yourdomain.com</code>. Set it up under <a href="{{ route('marketing.docs.creating_schedules') }}#custom-domain" class="doc-link">Edit Schedule &rarr; Settings</a>. Once the domain is live it is the address shown under the schedule's name, and the one your <a href="#qr-code" class="doc-link">QR code</a>, follow link, emails and shared links use, unless you chose to keep your subdomain as the <strong class="text-gray-900 dark:text-white">Main address</strong>. Then the subdomain is the address you hand out, and the domain keeps working beside it.</p>
        </div>
    </section>

    <!-- Embedding -->
    <section id="embed" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M17.25 6.75L22.5 12l-5.25 5.25m-10.5 0L1.5 12l5.25-5.25m7.5-3l-4.5 16.5" />
            </svg>
            Embedding on Your Website
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-6">Add your schedule directly to your website with an iframe. It loads live from Event Schedule, so your events update on your site without any extra work. Embedding the calendar is available on every plan, including Free.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-6">See our <a href="{{ marketing_url('/features/embed-calendar') }}" class="doc-link">embed calendar feature page</a> for a full overview and demo.</p>

        <h3 class="doc-subheading" id="embed-code">Getting the Embed Code</h3>
        <ol class="doc-list doc-list-numbered mb-6">
            <li>Open your schedule in the admin portal. Any of its tabs will do</li>
            <li>Open the <strong class="text-gray-900 dark:text-white">Actions</strong> menu beside the schedule's name and choose <strong class="text-gray-900 dark:text-white">Embed Schedule</strong>. A dialog opens over the page</li>
            <li>Leave <strong class="text-gray-900 dark:text-white">Widget</strong> on <strong class="text-gray-900 dark:text-white">Calendar</strong>. The other option, <strong class="text-gray-900 dark:text-white">Signup form</strong>, is covered in <a href="#embed-subscribe-form" class="doc-link">Embedding a Signup Form</a> below</li>
            <li>Pick a <strong class="text-gray-900 dark:text-white">Theme</strong>. <strong class="text-gray-900 dark:text-white">Match the visitor's device</strong> follows each visitor's light or dark setting; choose Light or Dark to match your website instead</li>
            <li>Choose what happens <strong class="text-gray-900 dark:text-white">When someone opens an event</strong>: <strong class="text-gray-900 dark:text-white">Show it on your website</strong> (the default), or <strong class="text-gray-900 dark:text-white">Open the event's page in a new tab</strong>. See <a href="#embed-events" class="doc-link">When someone opens an event</a></li>
            <li>Pick a <strong class="text-gray-900 dark:text-white">Layout</strong>. Leave it on <strong class="text-gray-900 dark:text-white">Schedule default</strong> to follow your schedule's own Default Layout, or choose Calendar or List to pin this one frame</li>
            <li>If your schedule <a href="{{ route('marketing.docs.creating_schedules') }}#details-localization" class="doc-link">offers a second language</a>, pick the <strong class="text-gray-900 dark:text-white">Language</strong> the frame shows: your own, or the translation, which adds <code class="doc-inline-code">lang=</code> to the code. See <a href="#embed-multilingual" class="doc-link">a calendar for each language</a></li>
            <li>Check the <strong class="text-gray-900 dark:text-white">Preview</strong>, which reloads each time you change the widget, theme or layout</li>
            <li>Copy the <strong class="text-gray-900 dark:text-white">Iframe Code</strong> with the button beside the field, or copy the <strong class="text-gray-900 dark:text-white">Embed URL</strong> if you would rather write the tag yourself</li>
            <li>Paste it into your website where you want the schedule to appear</li>
        </ol>

        <x-doc-screenshot id="sharing--embed-dialog" alt="The Embed Schedule dialog: the Widget, Theme and Layout pickers, the Embed URL, the Iframe Code and a preview" />

        <p class="text-gray-600 dark:text-gray-300 mb-4">The theme and layout pickers only rewrite the code you copy. They never change your schedule's own Default Layout setting.</p>

        <p class="text-gray-600 dark:text-gray-300 mb-6">A single event can be embedded too, as a purchase or RSVP form. The RSVP form embed is free on every plan; the ticket purchase widget is a Pro feature. See the <a href="{{ route('marketing.docs.tickets') }}#embed-widget" class="doc-link">Embed Widget</a> section in the Selling Tickets guide.</p>

        <div class="doc-callout doc-callout-plan">
            <div class="doc-callout-title">Free plans get a credit line <x-doc-badge plan="free" /></div>
            <p>On a Free hosted plan the copied snippet includes a small "Powered by Event Schedule" line underneath the iframe. It sits outside the frame, so you can see exactly what you are pasting. <a href="{{ route('marketing.docs.schedule_styling') }}#remove-branding" class="doc-link">Removing branding</a> is a Pro feature. Selfhosted installs never add the line.</p>
        </div>

        <h3 class="doc-subheading" id="embed-events">When Someone Opens an Event</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">The Embed dialog asks what a click on an event does. Both choices are free on every plan.</p>
        <ul class="doc-list mb-4">
            <li><strong class="text-gray-900 dark:text-white">Show it on your website.</strong> The event opens over your own page, in a window with a close button at its corner, or as a full-screen sheet on a phone, so visitors stay on your site. It shows what the event's page shows about the event: the flyer, the date and time, the venue and its map, the description, the performers, the agenda, videos, sponsors, Add to Calendar, and the ticket types with their prices. The copied code is the iframe plus one small script, which opens the window and also fits the frame to the calendar's height.</li>
            <li><strong class="text-gray-900 dark:text-white">Open the event's page in a new tab.</strong> A click opens the event's own page in a new tab, and your page stays open behind it. Code copied before this choice existed works this way, and keeps working this way.</li>
        </ul>
        <p class="text-gray-600 dark:text-gray-300 mb-4"><strong class="text-gray-900 dark:text-white">Tickets and registration always open in a new tab.</strong> The <strong class="text-gray-900 dark:text-white">Buy Tickets</strong> or <strong class="text-gray-900 dark:text-white">Register</strong> button opens the event's page with the form already open, on a secure page. A frame on another website gets no session from the browser, so a purchase cannot be completed inside it, and payment pages refuse to be framed. <strong class="text-gray-900 dark:text-white">View full page</strong> opens the event's page too, with the rest: following, comments and photos, the calendar feed and the "Notify me" box.</p>
        <ul class="doc-list mb-4">
            <li><strong class="text-gray-900 dark:text-white">Back and close.</strong> Escape, the close button, a click beside the window or the browser's Back button closes it and returns to the event that was clicked.</li>
            <li><strong class="text-gray-900 dark:text-white">A link to the open event.</strong> While an event is open, your page's address ends in <code class="doc-inline-code">#es-event=</code>, and Share copies that address. Opened again, it opens your page with the event showing.</li>
            <li><strong class="text-gray-900 dark:text-white">It is counted.</strong> An event opened this way counts as a view of that event on your <a href="{{ route('marketing.docs.analytics') }}" class="doc-link">Analytics</a> page, under <strong class="text-gray-900 dark:text-white">Your website</strong> as where it came from. Loads of the calendar itself are still not counted.</li>
            <li><strong class="text-gray-900 dark:text-white">Password-protected events</strong> are not shown in the frame: it says the event has a password and links to its page, where the password is asked. An event that has been removed says it is no longer available, with the way back to the calendar.</li>
            <li><strong class="text-gray-900 dark:text-white">Your own analytics.</strong> The script raises <code class="doc-inline-code">eventschedule:event-opened</code> when an event opens and <code class="doc-inline-code">eventschedule:checkout</code> when Buy Tickets or Register is pressed, on your page's <code class="doc-inline-code">window</code>, with the event's address in <code class="doc-inline-code">event.detail.url</code>.</li>
        </ul>

        <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Website Builders</h4>
        <ul class="doc-list mb-6">
            <li><strong class="text-gray-900 dark:text-white">A builder that removes scripts.</strong> The calendar still works: events open inside the calendar's own frame, with <strong class="text-gray-900 dark:text-white">Back to the calendar</strong> at the top, which returns to the same month and the same place in the list. The frame keeps the height in the code, so give it room.</li>
            <li><strong class="text-gray-900 dark:text-white">A builder that puts pasted code in a box of its own</strong> (Wix's Embed HTML, Hostinger's Embed code, and some others). Where the box belongs to your own site, the script reaches the page around it and events open over your page as usual. Where it does not, events open inside the calendar's frame, as above, at the width of the box. To have them open over the whole page there, also add the script line from the code (<code class="doc-inline-code">&lt;script src="&hellip;/embed.js" async&gt;&lt;/script&gt;</code>) to your site's header code, the builder's site-wide custom code setting (in Hostinger: Website settings, Integrations, Custom code). Make the builder's box tall enough for the calendar: its height setting, not the code's, is the one that counts there.</li>
            <li><strong class="text-gray-900 dark:text-white">WordPress, Squarespace and plain HTML</strong> keep the script, so events open over your page.</li>
        </ul>

        <h3 class="doc-subheading" id="embed-parameters">URL Parameters</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Add these to the embed URL to change how the frame renders. They go after <code class="doc-inline-code">?embed=true</code>, separated by <code class="doc-inline-code">&amp;</code>.</p>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Parameter</th>
                        <th>Description</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><code class="doc-inline-code">embed=true</code></td>
                        <td>Required. Renders the schedule on its own, with no header, footer or banner, and is the only URL another site is allowed to frame. <code class="doc-inline-code">embed=1</code> works too</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">layout=calendar</code><br><code class="doc-inline-code">layout=list</code></td>
                        <td>Force the month calendar or the list, whatever your schedule's Default Layout is set to. Leave it off and the embed follows that setting</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">schedule=slug</code></td>
                        <td>Show a single sub-schedule instead of everything. The sub-schedule's own page URL (your schedule URL followed by the slug) does the same thing and can be embedded directly</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">category=id</code></td>
                        <td>Show a single event category. The value is the category's numeric id: filter your schedule page by the category and it appears in the address bar, ready to copy</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">custom_N=value</code></td>
                        <td>Show only the events with one value in a <a href="{{ route('marketing.docs.creating_schedules') }}#customize-custom-fields" class="doc-link">custom field</a> set to Show as Filter, for example <code class="doc-inline-code">custom_1=room+a</code>. N is the number shown next to the field in your settings, and matching ignores capital letters and extra spaces. Custom fields are a Pro feature</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">events=onsite</code></td>
                        <td>Show an event on your website when it is clicked, over your page with the script beside the frame, or inside the frame without it. Left off, an event opens its page in a new tab. See <a href="#embed-events" class="doc-link">When someone opens an event</a></td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">form=subscribe</code></td>
                        <td>Show the email signup form instead of the calendar. See <a href="#embed-subscribe-form" class="doc-link">Embedding a Signup Form</a></td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">dark=true</code><br><code class="doc-inline-code">dark=false</code></td>
                        <td>Force dark or light mode. Left off, the frame uses the theme the visitor last chose on Event Schedule, and their system setting if they have never chosen one</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">lang=xx</code></td>
                        <td>Show the frame in one of your schedule's two languages, by its code: <code class="doc-inline-code">lang=en</code> for English, <code class="doc-inline-code">lang=pt-PT</code> for European Portuguese (<code class="doc-inline-code">lang=pt</code> is Brazilian Portuguese), and so on. The second language is the one set by <strong class="text-gray-900 dark:text-white">Offer a second language to visitors</strong> under <a href="{{ route('marketing.docs.creating_schedules') }}#details-localization" class="doc-link">Details &rarr; Language and time</a>. Any other language code is dropped and the frame falls back to your schedule's own language. See <a href="#embed-multilingual" class="doc-link">a calendar for each language of your website</a> and its list of codes</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">month=3</code> &amp; <code class="doc-inline-code">year=2027</code></td>
                        <td>Open the frame on a specific month instead of the current one. This moves the month calendar; the list always starts from today</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mt-4">The frame's width and height are plain iframe attributes, not parameters: <code class="doc-inline-code">width="100%"</code> lets it fill whatever column you drop it into, and the height is where it starts. With the script that comes with <strong class="text-gray-900 dark:text-white">Show it on your website</strong>, the frame then fits itself to the calendar; without it, the frame keeps the height you chose. The signup form sizes itself too, below.</p>

        <div class="doc-callout doc-callout-tip">
            <div class="doc-callout-title">Link to One Room</div>
            <p>A filtered schedule page is a link you can share. Filter your schedule by a custom field value, such as a room, and the address bar holds the whole view, for example <code class="doc-inline-code">{{ route('role.view_guest', ['subdomain' => 'your-schedule-name']) }}?custom_1=room+a</code>. The <strong>Copy link</strong> button in the filters panel copies it for you. Turn it into a QR code for the door of the room and anyone passing can see what is on there next. Add <code class="doc-inline-code">&amp;embed=true</code> to show the same view in a frame.</p>
        </div>

        <h3 class="doc-subheading">Two Layouts on One Page</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Because the layout is set per URL, you can embed the same schedule twice on the same page and give each frame its own layout:</p>
        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>One calendar, one list</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>&lt;iframe src="{{ route('role.view_guest', ['subdomain' => 'your-schedule-name']) }}?embed=true&#38;layout=calendar"
        width="100%" height="800" frameborder="0" style="border: none;"&gt;&lt;/iframe&gt;

&lt;iframe src="{{ route('role.view_guest', ['subdomain' => 'your-schedule-name']) }}?embed=true&#38;layout=list"
        width="100%" height="800" frameborder="0" style="border: none;"&gt;&lt;/iframe&gt;</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-6">Give the calendar room. The month calendar needs about 768px of frame width to render as a grid. Below that it falls back to a day-by-day agenda, which looks much like the list. If you are putting two frames side by side in narrow columns, expect both to show the agenda.</p>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Which Layout Wins</div>
            <p><code class="doc-inline-code">?layout=</code> always wins. Without it, an embed uses your schedule's <a href="{{ route('marketing.docs.schedule_styling') }}#event-layout" class="doc-link">Default Layout</a>. A visitor who switches between calendar and list on your own schedule page only changes it for themselves there, and never affects your embeds.</p>
        </div>

        <h3 class="doc-subheading" id="embed-multilingual">A Calendar for Each Language of Your Website</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">A website in two languages can show the same schedule on both: each language's page gets its own frame, and <code class="doc-inline-code">lang=</code> in the frame's address says which language it shows. It is still one schedule, so you add an event once, in your own language, and it appears on both pages, translated on the other. Free on every plan.</p>
        <ol class="doc-list doc-list-numbered mb-6">
            <li>Open <strong class="text-gray-900 dark:text-white">Edit Schedule &rarr; Details &rarr; Language and time</strong>. Set <strong class="text-gray-900 dark:text-white">Language</strong> to the one you write in, turn on <strong class="text-gray-900 dark:text-white">Offer a second language to visitors</strong>, and choose your website's other language under <strong class="text-gray-900 dark:text-white">Translate into</strong>. See <a href="{{ route('marketing.docs.creating_schedules') }}#details-localization" class="doc-link">Language and time</a></li>
            <li>Optionally add the names of your organization, venues and programs to the <a href="{{ route('marketing.docs.creating_schedules') }}#details-glossary" class="doc-link">translation glossary</a>, so the translation keeps them as you wrote them</li>
            <li>Open <strong class="text-gray-900 dark:text-white">Actions &rarr; Embed Schedule</strong> (<a href="#embed-code" class="doc-link">above</a>), choose your own language under <strong class="text-gray-900 dark:text-white">Language</strong>, and paste the <strong class="text-gray-900 dark:text-white">Iframe Code</strong> on your website's page in that language</li>
            <li>Choose the other language, copy the code again, and paste it on the page in that language. Or write the address yourself: <code class="doc-inline-code">&amp;lang=</code> with the page's language code after <code class="doc-inline-code">embed=true</code></li>
        </ol>
        <p class="text-gray-600 dark:text-gray-300 mb-4">For a schedule written in European Portuguese and translated into English:</p>
        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>The Portuguese page, then the English page</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>&lt;iframe src="{{ route('role.view_guest', ['subdomain' => 'your-schedule-name']) }}?embed=true&#38;lang=pt-PT"
        width="100%" height="800" frameborder="0" style="border: none;"&gt;&lt;/iframe&gt;

&lt;iframe src="{{ route('role.view_guest', ['subdomain' => 'your-schedule-name']) }}?embed=true&#38;lang=en"
        width="100%" height="800" frameborder="0" style="border: none;"&gt;&lt;/iframe&gt;</code></pre>
        </div>
        <ul class="doc-list mb-6">
            <li><strong class="text-gray-900 dark:text-white">Name both languages.</strong> <code class="doc-inline-code">lang=</code> takes either of your schedule's two languages. The dialog leaves it off for the language you write in, which a frame shows anyway; adding it there too, as in the example, keeps each frame in its own language whatever a visitor chose on your schedule page. Any other code is ignored, and the frame shows the language you write in.</li>
            <li><strong class="text-gray-900 dark:text-white">One snippet per page, not a site translator.</strong> The frame has no language switcher of its own, and a translator that rewrites your website's pages, such as Weglot, does not reach inside it. So each language version of your page carries its own snippet, with its own <code class="doc-inline-code">lang=</code>, and the translation inside comes from your schedule.</li>
            <li><strong class="text-gray-900 dark:text-white">It stays in its language.</strong> The language travels in the frame's own requests, not in a cookie, so it holds as visitors move between months, filter, or load past events, including in browsers that block cookies inside a frame on another site.</li>
            <li><strong class="text-gray-900 dark:text-white">New events catch up.</strong> An event you add is translated in the background, usually within a few minutes. Until then the translated frame shows it as you wrote it. A translation you want worded differently can be <a href="{{ route('marketing.docs.creating_events') }}#translation" class="doc-link">corrected by hand</a>.</li>
            <li><strong class="text-gray-900 dark:text-white">It combines with the rest.</strong> Add <code class="doc-inline-code">&amp;layout=</code>, <code class="doc-inline-code">&amp;schedule=</code> or any other <a href="#embed-parameters" class="doc-link">parameter</a> beside <code class="doc-inline-code">lang=</code>, and the <a href="#embed-subscribe-form" class="doc-link">signup form</a> takes it too. Without <code class="doc-inline-code">embed=true</code>, the same <code class="doc-inline-code">?lang=</code> makes a link that opens your schedule page in that language.</li>
        </ul>
        <p class="text-gray-600 dark:text-gray-300 mb-4">The language codes, written as here (<code class="doc-inline-code">pt-pt</code> and <code class="doc-inline-code">pt_PT</code> are understood too):</p>
        <div class="doc-table-wrap mb-6">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Language</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach (config('app.supported_languages') as $languageCode => $languageKey)
                    <tr>
                        <td><code class="doc-inline-code">{{ $languageCode }}</code></td>
                        <td>{{ __('messages.'.$languageKey, [], 'en') }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <h3 class="doc-subheading">What Travels Into the Frame</h3>
        <ul class="doc-list">
            <li><strong class="text-gray-900 dark:text-white">Your events, live.</strong> The frame loads from your schedule on every page view, so a date you move this afternoon is already right on your site. You never re-paste the tag.</li>
            <li><strong class="text-gray-900 dark:text-white">Your look.</strong> Background, colour scheme and font come from your <a href="{{ route('marketing.docs.schedule_styling') }}" class="doc-link">Style</a> settings. Custom CSS, on Pro, applies inside the frame too.</li>
            <li><strong class="text-gray-900 dark:text-white">Nothing else.</strong> No header, no footer, no banner, no language switcher, which is why the language is <a href="#embed-multilingual" class="doc-link">set in the URL</a> instead.</li>
            @if (config('ads.enabled') || ! config('app.hosted'))
            <li><strong class="text-gray-900 dark:text-white">No ads, ever.</strong> A Free schedule's own public pages can carry ads. An embed never does.</li>
            @endif
            <li><strong class="text-gray-900 dark:text-white">No search-engine competition.</strong> The embed URL is served <code class="doc-inline-code">noindex, nofollow</code>, so the page that ranks is yours, not the frame inside it.</li>
        </ul>

        <h3 class="doc-subheading" id="embed-subscribe-form">Embedding a Signup Form</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">You can also put your <a href="#followers" class="doc-link">email sign-up</a> form on your own website, so visitors can ask to hear about your new events without leaving it. People who sign up there join the same list as those who sign up on your schedule page. Like the calendar embed, it is free on every plan.</p>
        <ol class="doc-list doc-list-numbered mb-6">
            <li>Open the <strong class="text-gray-900 dark:text-white">Followers</strong> tab and click <strong class="text-gray-900 dark:text-white">Embed Signup Form</strong>, beside the QR Code button at the top, or open <strong class="text-gray-900 dark:text-white">Actions &rarr; Embed Schedule</strong> from any tab and set <strong class="text-gray-900 dark:text-white">Widget</strong> to <strong class="text-gray-900 dark:text-white">Signup form</strong>. Both open the same dialog. The second way is the one to use on a selfhosted install that has no subscribers yet, where the Followers tab is not shown</li>
            <li>Pick a <strong class="text-gray-900 dark:text-white">Theme</strong> that suits your website, and check the preview</li>
            <li>Copy the code and paste it into your website where you want the form to appear</li>
        </ol>
        <ul class="doc-list mb-6">
            <li><strong class="text-gray-900 dark:text-white">It sizes itself.</strong> The code is an iframe plus one short script that lets the frame fit the form, the error message and the "check your email" note. If your website builder removes scripts, the frame keeps a fixed height of 520 pixels, which fits the form even on a phone</li>
            <li><strong class="text-gray-900 dark:text-white">It sits on your page.</strong> The form is a card on a clear background, in your schedule's accent colour, rather than on your schedule's background image</li>
            <li><strong class="text-gray-900 dark:text-white">It asks for confirmation.</strong> Everyone who signs up gets an email with a confirmation link, exactly as on your schedule page, and is emailed nothing else until they open it</li>
            <li><strong class="text-gray-900 dark:text-white">You can see it working.</strong> People who signed up through the embedded form carry a <strong class="text-gray-900 dark:text-white">Website</strong> chip beside their name on the Followers tab</li>
            <li><strong class="text-gray-900 dark:text-white">It shows even with the panel off.</strong> Turning off <strong class="text-gray-900 dark:text-white">Show Sign-Up Panel</strong> hides the panel on your schedule page, not the form you embedded</li>
            <li><code class="doc-inline-code">lang=</code> and <code class="doc-inline-code">dark=</code> work here too, as in the <a href="#embed-parameters" class="doc-link">table above</a></li>
        </ul>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Keep New-Event Emails On</div>
            <p>What subscribers get automatically is the digest of your new public events, sent at most once every few days. It is controlled by <strong class="text-gray-900 dark:text-white">Email subscribers about new events</strong> under <a href="{{ route('marketing.docs.creating_schedules') }}#settings-notifications" class="doc-link">Edit Schedule &rarr; Settings &rarr; Notifications</a>. With it off, people can still sign up but will only hear from you when you send a <a href="{{ route('marketing.docs.newsletters') }}" class="doc-link">newsletter</a>, so the embed dialog says so in an amber notice with a link to the setting. On eventschedule.com, digests to more than 50 subscribers also need a verified phone number or your own SMTP settings, and the dialog warns about that too.</p>
        </div>
    </section>

    <!-- Social Media -->
    <section id="social" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M7.217 10.907a2.25 2.25 0 100 2.186m0-2.186c.18.324.283.696.283 1.093s-.103.77-.283 1.093m0-2.186l9.566-5.314m-9.566 7.5l9.566 5.314m0 0a2.25 2.25 0 103.935 2.186 2.25 2.25 0 00-3.935-2.186zm0-12.814a2.25 2.25 0 103.933-2.185 2.25 2.25 0 00-3.933 2.185z" />
            </svg>
            Social Media Sharing
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-6">Share your schedule and individual events on social media to reach more people.</p>

        <h3 class="doc-subheading">Sharing Your Schedule</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Share your schedule URL on any platform. Event Schedule builds the preview card for you from what is already on the schedule:</p>
        <ul class="doc-list">
            <li><strong class="text-gray-900 dark:text-white">Title</strong> is your schedule name</li>
            <li><strong class="text-gray-900 dark:text-white">Description</strong> is your short description, joined to your full description when the short one is under 50 characters, and shortened at a sentence or a word to about 155 characters. A venue adds its street and town when the text does not already give them, and while there is room it names your next three events. A schedule with nothing written starts with "View the event schedule for" and its name, followed by the street, town and upcoming events where it has them</li>
            <li><strong class="text-gray-900 dark:text-white">Image</strong> is the header image you uploaded while your schedule uses the banner header, or else the first photo of your <a href="{{ route('marketing.docs.creating_schedules') }}#gallery" class="doc-link">gallery</a> while your page shows it, or else your profile image, or else the background image you uploaded. A picture under 200 pixels on either side is passed over for the next one, because Facebook and WhatsApp will not show it, and is used only when there is nothing else. The built-in headers and backgrounds are never used. With none of these the page offers no image, so most apps show the link without a picture (Facebook may pick one from the page itself); it is never an Event Schedule image</li>
        </ul>
        <p class="text-gray-600 dark:text-gray-300 mb-4">In search results and browser tabs, the page title also says "Upcoming Events" while you have some, and a venue's adds its town, as long as they fit.</p>

        <h3 class="doc-subheading">Sharing Individual Events</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Each event has its own URL. Its preview card uses the event name as the title. The image is the event flyer. Without one it is a profile image the event page itself shows: the first performer's that has one, else the venue's, else that of the schedule whose page it is, whichever schedule created the event. A deleted schedule, or one that declined the event, is passed over, and if that leaves none of those photos the card has no image. The description is the event's short description, joined to its full description when the short one is under 50 characters, or else the event name, followed by the date and the venue while there is room. A recurring event's own link stands for every date, so it leaves the date out. In search results and browser tabs, the page title adds the venue or town to the event name while they fit, and the date too on a one-off event.</p>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Cards Are Cached by the Platform</div>
            <p>Social networks cache preview cards the first time a link is posted. If you change a flyer or a description after sharing, use that platform's own debugging or card-refresh tool to make it re-read the page.</p>
        </div>

        <h3 class="doc-subheading">Event Graphics</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Use the <a href="{{ route('marketing.docs.event_graphics') }}" class="doc-link">Event Graphics</a> feature to generate shareable images showing multiple upcoming events, ready for a weekly social media post. Open it from <strong class="text-gray-900 dark:text-white">Actions &rarr; Events graphic</strong> in the admin portal. Generating graphics is free on every plan; having AI write the text that goes with them, and emailing graphics on a schedule, are Enterprise features.</p>
    </section>

    <!-- Followers -->
    <section id="followers" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0zm6 3a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zm-13.5 0a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z" />
            </svg>
            Building Followers
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-6">Your audience is everyone who asked to hear from you: people who follow your schedule with an account, and people who signed up with their name and email address. Together they are who your newsletters go to, and the list builds up over time.</p>

        <h3 class="doc-subheading" id="followers-two-lists">Subscribers and Followers Are Different Lists</h3>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Who</th>
                        <th>How they join</th>
                        <th>What reaches them</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Email subscriber</span></td>
                        <td>Leaves a name and email address on your page, or in your embedded form, and opens the confirmation link</td>
                        <td>A digest sent automatically when you publish new public events, batched and no more often than once every few days, plus any newsletter you send</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Account follower</span></td>
                        <td>Presses Follow while signed in</td>
                        <td>Only a <a href="{{ route('marketing.docs.newsletters') }}" class="doc-link">newsletter</a> you write and send. Pressing Follow on its own starts nothing automatic</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-6">Confirming a sign-up does both: it starts the digest and sets up an account that follows your schedule, so that person is listed once, under Email subscribers, with an Account chip. If someone wants your events on their own calendar with no email at all, point them at the <a href="#calendar-feeds" class="doc-link">calendar feed</a> instead.</p>

        <h3 class="doc-subheading">How Following Works</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">The <strong class="text-gray-900 dark:text-white">Follow</strong> button on your schedule page, and beside each act on an event page that runs its own schedule, does one of two things:</p>
        <ul class="doc-list mb-6">
            <li><strong class="text-gray-900 dark:text-white">Signed in:</strong> a short dialog tells them the schedule will be able to see their name and email, and they can tick <strong class="text-gray-900 dark:text-white">Don't ask me again when I follow other schedules</strong>. Your schedule then appears on their <strong class="text-gray-900 dark:text-white">Following</strong> page, in the sidebar of their own account, where the <strong class="text-gray-900 dark:text-white">Actions</strong> menu on your row lets them copy your iCal or RSS feed, sync the schedule into their own Google Calendar once they have connected one, or unfollow at any time</li>
            <li><strong class="text-gray-900 dark:text-white">Signed out:</strong> the same dialog asks for their email and name instead, and works exactly like the sign-up panel below. Nobody is sent away to create an account first</li>
        </ul>
        <p class="text-gray-600 dark:text-gray-300 mb-6">The Follow button is part of the hosted version at eventschedule.com. On a selfhosted install, the sign-up panel is how people join.</p>

        <h3 class="doc-subheading">Email Sign-Ups</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Signed-out visitors see a <strong class="text-gray-900 dark:text-white">Stay up to date</strong> panel on your schedule page and near the foot of each event page, though never inside the calendar embed. To put it on your own website, <a href="#embed-subscribe-form" class="doc-link">embed the signup form</a>. It asks for their email and name, and its button reads <strong class="text-gray-900 dark:text-white">Keep me posted</strong> unless you have <a href="{{ route('marketing.docs.creating_schedules') }}#customize-custom-labels" class="doc-link">relabelled it</a>. The panel is on unless you turn off <strong class="text-gray-900 dark:text-white">Show Sign-Up Panel</strong> under <a href="{{ route('marketing.docs.creating_schedules') }}#engagement-mailing-list" class="doc-link">Engagement &rarr; Mailing list</a>. With it off, a link made to open the form, like the <a href="#qr-code" class="doc-link">QR code</a>, still shows it.</p>
        <ul class="doc-list mb-6">
            <li>They are emailed a confirmation link, and join your list only once they open it. Until then the Followers tab shows them as <strong class="text-gray-900 dark:text-white">Awaiting confirmation</strong></li>
            <li>Confirming also sets up an account for them that follows your schedule. The page they land on offers <strong class="text-gray-900 dark:text-white">Set password and sign in</strong>, and they are on the list whether or not they finish it</li>
            <li>The panel tells them to expect at most one email every few days, only when there is something new. That is the automatic digest of the new public events you publish</li>
            <li>A tick box on the ticket and RSVP forms adds a buyer to your subscribers without a confirmation email, and does not set up an account for them by itself</li>
            <li>Under the form, <strong class="text-gray-900 dark:text-white">Subscribe to all events from</strong> your schedule offers the <a href="#calendar-feeds" class="doc-link">calendar feed</a> to anyone who would rather not give an address</li>
        </ul>
        <p class="text-gray-600 dark:text-gray-300 mb-6">For the details of the checkout opt-in and the digest, see <a href="{{ route('marketing.docs.newsletters') }}#email-subscribers" class="doc-link">Email Subscribers</a>.</p>

        <h3 class="doc-subheading" id="managing-followers">Managing Followers</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Open the <strong class="text-gray-900 dark:text-white">Followers</strong> tab of your schedule in the admin portal. It is there for the schedule's owner and admins, not for a viewer. The tab label carries the running total, so you can see how big your audience is without opening it. On a selfhosted install the tab appears once you have your first email subscriber. From top to bottom it holds:</p>
        <div class="doc-fields">
            <div class="doc-field">
                <h4>Three figures and two buttons</h4>
                <p><strong class="text-gray-900 dark:text-white">Can be emailed</strong>, <strong class="text-gray-900 dark:text-white">Get new-event emails</strong> and <strong class="text-gray-900 dark:text-white">Newsletter only</strong> count your audience in one strip. Beside it are <strong class="text-gray-900 dark:text-white">Embed Signup Form</strong>, covered in <a href="#embed-subscribe-form" class="doc-link">Embedding a Signup Form</a>, and <strong class="text-gray-900 dark:text-white">QR Code</strong>, covered in <a href="#qr-code" class="doc-link">QR Codes</a> below.</p>
            </div>
            <div class="doc-field">
                <h4>Email subscribers</h4>
                <p>One row per address, with the total and a line breaking it down into confirmed, awaiting confirmation and unsubscribed. Each row gives the name and email, a status (<strong class="text-gray-900 dark:text-white">Confirmed</strong>, <strong class="text-gray-900 dark:text-white">Awaiting confirmation</strong> or <strong class="text-gray-900 dark:text-white">Unsubscribed</strong>), the date, and <strong class="text-gray-900 dark:text-white">Delete</strong> for the owner and admins. An <strong class="text-gray-900 dark:text-white">Account</strong> chip marks those who have an account, and a <strong class="text-gray-900 dark:text-white">Website</strong> chip those who signed up through your <a href="#embed-subscribe-form" class="doc-link">embedded signup form</a>.</p>
            </div>
            <div class="doc-field">
                <h4>Followers</h4>
                <p>The account followers: name and email, their own schedule if they run one, and the date they followed you. Click <strong class="text-gray-900 dark:text-white">Name</strong> or <strong class="text-gray-900 dark:text-white">Date</strong> to sort; the list starts newest first.</p>
            </div>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-4">A list that is empty is left out, and each one pages once it grows. Before anyone has joined, the tab shows the two buttons and <strong class="text-gray-900 dark:text-white">Your follow link</strong> instead. Everything on the tab is covered in <a href="{{ route('marketing.docs.managing_schedules') }}#followers" class="doc-link">Managing Schedules: Followers</a>.</p>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Send <a href="{{ route('marketing.docs.newsletters') }}" class="doc-link">newsletters</a> to your followers to keep them engaged and promote upcoming events. Newsletters are available on every plan, and the monthly allowance counts recipients rather than sends: a newsletter to 100 followers uses 100 of the allowance.</p>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Privacy</div>
            <p>Followers and subscribers are both told, before they join, that the schedule will see the name and email they give, and whether they open its newsletters and click the links in them. You and your team see them on the Followers tab, on the newsletter pages and in the recent activity on your dashboard; they never appear on your public pages, your embeds or your public stats. Their details are shared with your schedule only, and Event Schedule never sells them.</p>
        </div>
    </section>

    <!-- Calendar Subscriptions -->
    <section id="calendar-feeds" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12.75 19.5v-.75a7.5 7.5 0 00-7.5-7.5H4.5m0-6.75h.75c7.87 0 14.25 6.38 14.25 14.25v.75M6 18.75a.75.75 0 11-1.5 0 .75.75 0 011.5 0z" />
            </svg>
            Calendar Subscriptions
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-6">Let your audience subscribe to your events in their calendar app or feed reader. A subscribed calendar re-reads the feed on its own, so a date you move reaches it with nobody doing anything, unlike the one-off file Add to Calendar hands over. Both feeds are public, need no account or email address, and are available on every plan.</p>

        <h3 class="doc-subheading">Finding Your Feed URLs</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Your guests are offered the iCal feed on your own pages, with nothing for you to set up:</p>
        <ul class="doc-list mb-4">
            <li>On an event page, the <strong class="text-gray-900 dark:text-white">Add to Calendar</strong> menu ends with <strong class="text-gray-900 dark:text-white">Subscribe to all events from</strong> your schedule. The menu is there, on a phone as well as a computer, whenever the event is not selling tickets, taking registrations or sending buyers to an outside ticket link</li>
            <li>The <strong class="text-gray-900 dark:text-white">Stay up to date</strong> sign-up panel, shown to signed-out visitors on your schedule page and your event pages, ends with the same link and the line "Adds a live calendar that updates itself when dates change."</li>
            <li>Your followers can use <strong class="text-gray-900 dark:text-white">Copy iCal Feed</strong> and <strong class="text-gray-900 dark:text-white">Copy RSS Feed</strong> in the Actions menu of your row on their own <strong class="text-gray-900 dark:text-white">Following</strong> page</li>
        </ul>
        <p class="text-gray-600 dark:text-gray-300 mb-4">To copy the addresses yourself, choose <strong class="text-gray-900 dark:text-white">Edit Schedule</strong>, open the <strong class="text-gray-900 dark:text-white">Integrations</strong> tab and then its last row, <a href="{{ route('marketing.docs.creating_schedules') }}#integrations-advanced" class="doc-link">Calendar text and feeds</a>. The <strong class="text-gray-900 dark:text-white">iCal Feed</strong> and <strong class="text-gray-900 dark:text-white">RSS Feed</strong> fields each have a copy button.</p>

        <div class="doc-fields">
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">iCal Feed</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400 mb-2">Works with Google Calendar, Apple Calendar, Outlook, and any calendar app that supports subscribing to a URL.</p>
                <p class="text-sm"><code class="doc-inline-code">{{ route('feed.ical', ['subdomain' => 'your-schedule-name']) }}</code></p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">RSS Feed</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400 mb-2">For readers and aggregators that support RSS. Capped at 50 items, and a repeating event contributes only its next occurrence.</p>
                <p class="text-sm"><code class="doc-inline-code">{{ route('feed.rss', ['subdomain' => 'your-schedule-name']) }}</code></p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Add to Calendar Buttons</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Each event page has an <strong class="text-gray-900 dark:text-white">Add to Calendar</strong> button offering Google Calendar, Apple Calendar (which downloads an .ics file) and Microsoft Outlook. Each of those copies one event across once and never updates. The rows below them are the ones that keep someone up to date: <strong class="text-gray-900 dark:text-white">Subscribe to all events from</strong> your schedule is the iCal feed above, and once you switch on the <a href="{{ route('marketing.docs.creating_schedules') }}#engagement-mailing-list" class="doc-link">&ldquo;Notify me&rdquo; card</a>, <strong class="text-gray-900 dark:text-white">Tell me when tickets go on sale</strong> puts an email address on the <a href="{{ route('marketing.docs.tickets') }}#interest-list" class="doc-link">interest list</a> of a public event that has not happened yet.</p>
            </div>
        </div>

        <h3 class="doc-subheading">What the Feeds Contain</h3>
        <ul class="doc-list">
            <li>Upcoming events only. An event that runs 24 hours or longer stays in the feed until it has actually ended</li>
            <li>Repeating events are expanded into individual dated entries for the next 90 days, so a weekly night shows up as a run of entries rather than one</li>
            <li>Only events accepted onto your schedule appear. Drafts, internal and unlisted events, cancelled events and password-protected events are all left out, so an event you cancel drops out of the feed</li>
            <li>Each entry carries the event title, description, venue address and a link back to the event page</li>
            <li>In the iCal feed, each entry also carries the event's picture: its flyer, or else a performer's photo, for the calendar apps that show one. Google Calendar does not</li>
            <li>Start and end times are exported as absolute instants, so every subscriber's calendar app shows them in that subscriber's own local time</li>
        </ul>

        <div class="doc-callout doc-callout-tip">
            <div class="doc-callout-title">Refresh Timing</div>
            <p>Subscribed calendars pick up your changes on their own, with no action from your subscribers. The feed itself is cached for an hour, and calendar apps then refresh on their own schedule, which for Google Calendar can be several hours. Do not expect an edit to reach a subscriber's calendar within a minute or two.</p>
        </div>
    </section>

    <!-- QR Codes -->
    <section id="qr-code" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 013.75 9.375v-4.5zM3.75 14.625c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5a1.125 1.125 0 01-1.125-1.125v-4.5zM13.5 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0113.5 9.375v-4.5z" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 6.75h.75v.75h-.75v-.75zM6.75 16.5h.75v.75h-.75v-.75zM16.5 6.75h.75v.75h-.75v-.75zM13.5 13.5h.75v.75h-.75v-.75zM13.5 19.5h.75v.75h-.75v-.75zM19.5 13.5h.75v.75h-.75v-.75zM19.5 19.5h.75v.75h-.75v-.75zM16.5 16.5h.75v.75h-.75v-.75z" />
            </svg>
            QR Codes
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-6">Generate a QR code for your schedule to use in printed materials, posters, or at your venue. It is available on every plan, including Free.</p>

        <ol class="doc-list doc-list-numbered mb-6">
            <li>Open the <strong class="text-gray-900 dark:text-white">Followers</strong> tab of your schedule in the admin portal</li>
            <li>Click <strong class="text-gray-900 dark:text-white">QR Code</strong>, at the top of the tab beside Embed Signup Form. The image downloads straight away as <code class="doc-inline-code">qr-code.png</code>, a PNG about 300 pixels square with a quiet margin already around it</li>
            <li>Use it on flyers, posters, table tents, or anywhere else</li>
        </ol>

        <p class="text-gray-600 dark:text-gray-300 mb-4">When scanned, the QR code opens your schedule with the sign-up form ready: for anyone not signed in, the page scrolls straight to the <strong class="text-gray-900 dark:text-white">Stay up to date</strong> panel, so they can sign up on the spot. That works even if you have turned the panel off for everyone else. Until your first follower or subscriber arrives, the Followers tab also shows <strong class="text-gray-900 dark:text-white">Your follow link</strong> with a copy button, which opens the same place. If you have an Enterprise custom domain set up, both point at that domain rather than the eventschedule.com address, unless you kept the subdomain as the <a href="{{ route('marketing.docs.creating_schedules') }}#custom-domain" class="doc-link">main address</a>.</p>

        <p class="text-gray-600 dark:text-gray-300 mb-6">On a selfhosted install the Followers tab is shown once the schedule has its first email subscriber, so the button is not there before that. What the QR code holds is the schedule's address with <code class="doc-inline-code">?subscribe=1</code> on the end, so until the tab appears you can share that link, or make a code from it with any QR generator.</p>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">A Different QR Code from Ticket Check-In</div>
            <p>This code points at your schedule and is for the public. Tickets carry their own QR codes on every plan, free registrations included, and the door scanner that admits people is free too. Selling a ticket that carries a price is a Pro feature, and so is the live check-in dashboard with its running count and per-ticket-type breakdown. See <a href="{{ route('marketing.docs.tickets') }}#check-in" class="doc-link">Check-In</a> in the Selling Tickets guide.</p>
        </div>
    </section>

    <!-- Embed Troubleshooting -->
    <section id="troubleshooting" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75a4.5 4.5 0 01-4.884 4.484c-1.076-.091-2.264.071-2.95.904l-7.152 8.684a2.548 2.548 0 11-3.586-3.586l8.684-7.152c.833-.686.995-1.874.904-2.95a4.5 4.5 0 016.336-4.486l-3.276 3.276a3.004 3.004 0 002.25 2.25l3.276-3.276c.256.565.398 1.192.398 1.852z" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M4.867 19.125h.008v.008h-.008v-.008z" />
            </svg>
            Embed Troubleshooting
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-6">Common issues when embedding your schedule and how to fix them.</p>

        <div class="doc-fields doc-fields--grouped">
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">The frame is empty or the browser refuses to load it</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Almost always a missing <code class="doc-inline-code">?embed=true</code>. Every other Event Schedule URL is served with framing switched off, so a plain schedule link inside an iframe is refused by the browser. Copy the Embed URL out of the Embed Schedule dialog rather than out of your address bar. Privacy extensions that block third-party frames are the other, rarer cause; test in a private window.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">The embed is cut off, scrolls, or does not fit a phone</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">With the script that comes with <strong class="text-gray-900 dark:text-white">Show it on your website</strong>, the frame fits itself to the calendar; if your builder removed the script, or puts the code in a box of its own, the frame keeps its height, so give it the room (in the builder's own height setting, where it has one). Set a height of at least 600 pixels, for example <code class="doc-inline-code">height="800"</code>, and raise it (<code class="doc-inline-code">height="1000"</code> or more) when a long list scrolls inside the frame. Set <code class="doc-inline-code">width="100%"</code> so it fits whatever column it is in, phones included, or use the <a href="#responsive-embed" class="doc-link">responsive code</a> below to keep its shape.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Embed shows the wrong layout</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Add <code class="doc-inline-code">&amp;layout=calendar</code> or <code class="doc-inline-code">&amp;layout=list</code> to the embed URL to pin it, instead of relying on your schedule's Default Layout. Remember that a frame narrower than about 768px shows the agenda even when the calendar is pinned.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Embed shows the wrong theme</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Pick <strong class="text-gray-900 dark:text-white">Light</strong> or <strong class="text-gray-900 dark:text-white">Dark</strong> under Theme in the Embed Schedule dialog and copy the code again, or add <code class="doc-inline-code">&amp;dark=true</code> or <code class="doc-inline-code">&amp;dark=false</code> to the embed URL yourself. See <a href="#embed-parameters" class="doc-link">URL Parameters</a>.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Embed shows the wrong language</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400"><code class="doc-inline-code">&amp;lang=</code> only accepts your schedule's two languages, by their <a href="#embed-multilingual" class="doc-link">codes</a> (European Portuguese is <code class="doc-inline-code">pt-PT</code>, Brazilian Portuguese <code class="doc-inline-code">pt</code>). Any other code is dropped and the frame falls back to your schedule's own language. Turn on <strong class="text-gray-900 dark:text-white">Offer a second language to visitors</strong> under Edit Schedule &rarr; Details &rarr; Language and time first. If the frame shows the right language but some events are still as you wrote them, they have not been translated yet: allow up to an hour after adding them.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">An event is missing from the embed</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">The frame shows the same events as your public schedule page, so a draft, an unlisted event, or one still awaiting your acceptance will not appear. Check the event on your schedule page first; if it is missing there too, the problem is the event, not the embed.</p>
            </div>
        </div>

        <h3 class="doc-subheading" id="responsive-embed">Responsive Embed Code</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">To keep the frame in proportion to the column it sits in, wrap it in a container that sets the height from the width:</p>
        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>A frame that keeps a 4:3 shape</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>&lt;div style="position: relative; padding-bottom: 75%; height: 0; overflow: hidden;"&gt;
&lt;iframe src="{{ route('role.view_guest', ['subdomain' => 'your-schedule-name']) }}?embed=true"
style="position: absolute; top: 0; left: 0; width: 100%; height: 100%;"
frameborder="0"&gt;&lt;/iframe&gt;
&lt;/div&gt;</code></pre>
        </div>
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
            <li><a href="{{ route('marketing.docs.event_graphics') }}" class="doc-link">Event Graphics</a> - Generate shareable images for social media</li>
            <li><a href="{{ route('marketing.docs.creating_events') }}" class="doc-link">Creating Events</a> - Add events to your schedule</li>
            <li><a href="{{ route('marketing.docs.schedule_styling') }}" class="doc-link">Schedule Styling</a> - Customize your schedule's look before sharing</li>
            <li><a href="{{ route('marketing.docs.analytics') }}" class="doc-link">Analytics</a> - Track how sharing drives views and engagement</li>
            <li><a href="{{ route('marketing.docs.newsletters') }}" class="doc-link">Newsletters</a> - Send newsletters to engage your followers</li>
            <li><a href="{{ route('marketing.docs.tickets') }}" class="doc-link">Selling Tickets</a> - Sell tickets for your events</li>
            <li><a href="{{ route('marketing.docs.tickets') }}#embed-widget" class="doc-link">Embed Widget</a> - Embed a ticket form on your website</li>
        </ul>
    </section>


    <x-slot:schema>
        <script type="application/ld+json" {!! nonce_attr() !!}>
        {
            "@context": "https://schema.org",
            "@type": "HowTo",
            "name": "How to Share Your Event Schedule",
            "description": "Learn how to share your schedule with the world. Embed on your website, share on social media, and grow your audience.",
            "totalTime": "PT5M",
            "step": [
                {
                    "@type": "HowToStep",
                    "name": "Share Your Schedule URL",
                    "text": "Every schedule gets a unique, shareable URL. Share this link on your website, social media profiles, email signatures, or printed materials.",
                    "url": "{{ url(route('marketing.docs.sharing')) }}#schedule-url"
                },
                {
                    "@type": "HowToStep",
                    "name": "Embed on Your Website",
                    "text": "Open your schedule in the admin portal, choose Embed Schedule from the Actions menu, pick a layout, copy the iframe code, and paste it into your website.",
                    "url": "{{ url(route('marketing.docs.sharing')) }}#embed"
                },
                {
                    "@type": "HowToStep",
                    "name": "Share on Social Media",
                    "text": "Share your schedule or individual event URLs on social media. Event Schedule automatically generates preview cards.",
                    "url": "{{ url(route('marketing.docs.sharing')) }}#social"
                },
                {
                    "@type": "HowToStep",
                    "name": "Build Your Followers",
                    "text": "Visitors can press Follow or sign up with their name and email address, and confirming a sign-up also sets up an account that follows your schedule. Everyone who joins is in the audience your newsletters go to, and confirmed subscribers get an automatic digest of your new public events. Manage them from the Followers tab in the admin portal.",
                    "url": "{{ url(route('marketing.docs.sharing')) }}#followers"
                },
                {
                    "@type": "HowToStep",
                    "name": "Offer a Calendar Feed",
                    "text": "Guests can subscribe to all your events as a live calendar feed from the Add to Calendar menu on an event page or from the sign-up panel, and a date you move updates in their calendar on its own. Copy the iCal and RSS feed URLs from the Calendar text and feeds row of the Integrations tab when you edit your schedule.",
                    "url": "{{ url(route('marketing.docs.sharing')) }}#calendar-feeds"
                }
            ]
        }
        </script>
    </x-slot:schema>
</x-docs-page>
