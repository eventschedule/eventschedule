<x-docs-page
    key="schedule-styling"
    title="Schedule Styling: Colors, Fonts and Headers - Event Schedule"
    description="Style your public schedule page: default layout, header style, profile and header images, backgrounds, accent color, fonts, animations, custom CSS and branding."
    lede="Customize your schedule's visual appearance with colors, fonts, backgrounds, and more. Most changes show in a live preview before you save."
>
    <x-slot:toc>
        {{-- The Style section's own order: its first screen, its four rows (Header, Background, Events, Custom CSS), then what surrounds the form. --}}
        <x-doc-nav-link href="#overview">Overview</x-doc-nav-link>
        <x-doc-nav-link href="#page-design">Page design</x-doc-nav-link>
        <x-doc-nav-link href="#profile-image">Profile Image</x-doc-nav-link>
        <x-doc-nav-link href="#color-scheme">Accent Color</x-doc-nav-link>
        <x-doc-nav-link href="#typography">Font Family</x-doc-nav-link>
        <x-doc-nav-link href="#header-style">Header Style</x-doc-nav-link>
        <x-doc-nav-link href="#header-images">Header Image</x-doc-nav-link>
        <x-doc-nav-link href="#backgrounds">Background</x-doc-nav-link>
        <x-doc-nav-link href="#event-layout">Default Layout</x-doc-nav-link>
        <x-doc-nav-link href="#hide-past-events">Hide Past Events</x-doc-nav-link>
        <x-doc-nav-link href="#next-event">Show Next Event</x-doc-nav-link>
        <x-doc-nav-link href="#list-pictures">Event Pictures in the List</x-doc-nav-link>
        <x-doc-nav-link href="#list-animation">Event Animation</x-doc-nav-link>
        <x-doc-nav-link href="#list-wording">Event List Wording</x-doc-nav-link>
        <x-doc-nav-link href="#custom-css">Custom CSS</x-doc-nav-link>
        <x-doc-nav-link href="#hiding-sections">Hiding Sections</x-doc-nav-link>
        <x-doc-nav-link href="#ai-agent">Your AI agent</x-doc-nav-link>
        <x-doc-nav-link href="#live-preview">Live Preview</x-doc-nav-link>
        <x-doc-nav-link href="#ai-style-generator">AI Style Generator</x-doc-nav-link>
        <x-doc-nav-link href="#remove-branding">Remove Branding</x-doc-nav-link>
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
        <p class="text-gray-600 dark:text-gray-300 mb-4">How your public schedule and event pages look is decided in one place, the <strong class="text-gray-900 dark:text-white">Style</strong> section of the <a href="{{ route('marketing.docs.creating_schedules') }}#schedule-form" class="doc-link">schedule form</a>. Everything in it is free on every plan except two things: <a href="#custom-css" class="doc-link">Custom CSS</a>, which needs Pro, and the <a href="#ai-style-generator" class="doc-link">AI Style Generator</a>, which needs Enterprise.</p>
        <ol class="doc-list doc-list-numbered mb-6">
            <li>Choose the schedule in the sidebar and click <strong class="text-gray-900 dark:text-white">Edit Schedule</strong> at the top of its page.</li>
            <li>Choose <strong class="text-gray-900 dark:text-white">Style</strong> in the section list on the left (or from the accordion on mobile).</li>
            <li>Set the branding at the top, then open the rows under it. The <a href="#live-preview" class="doc-link">preview</a> stays on screen while you do.</li>
            <li>Click <strong class="text-gray-900 dark:text-white">Save</strong>, in the bar at the bottom of the page. Nothing is applied to your public page until you do.</li>
        </ol>

        <x-doc-screenshot id="schedule-styling--section-style" alt="The Style section of the schedule form on an Aurora background: Square Profile Image, Accent Color and Font Family, with the Preview of the page beside them" loading="eager" />

        <p class="text-gray-600 dark:text-gray-300 mb-4">The Style section opens on its branding fields, with four rows under them that open in place. Each row says its current choice, so most never need opening. The rows follow your page from top to bottom, and this guide follows the rows:</p>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Where</th>
                        <th>What it holds</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Always shown</span></td>
                        <td><a href="#page-design" class="doc-link">Page design</a>, <a href="#profile-image" class="doc-link">Square Profile Image</a>, <a href="#color-scheme" class="doc-link">Accent Color</a>, <a href="#typography" class="doc-link">Font Family</a></td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Header</span></td>
                        <td><a href="#header-style" class="doc-link">Header Style</a> and <a href="#header-images" class="doc-link">Header Image</a></td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Background</span></td>
                        <td><a href="#backgrounds" class="doc-link">Background Type</a> (Aurora, Gradient, Solid or Image) and the controls for whichever you pick: Aurora's palette and arrangement, gradient colors and rotation, a solid color, or a background image</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Events</span></td>
                        <td><a href="#event-layout" class="doc-link">Default Layout</a>, <a href="#hide-past-events" class="doc-link">Hide Past Events</a>, <a href="#next-event" class="doc-link">Show Next Event</a>, <a href="#list-pictures" class="doc-link">Event Pictures in the List</a>, <a href="#list-animation" class="doc-link">how event cards arrive</a> as visitors scroll your schedule, and <a href="#list-wording" class="doc-link">how each event is worded</a> on your list</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Custom CSS</span></td>
                        <td><a href="#custom-css" class="doc-link">Your own CSS</a>, on Pro</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">New here?</div>
            <p>If you have not created your account and first schedule yet, start with <a href="{{ route('marketing.docs.getting_started') }}" class="doc-link">Getting Started</a>. To set the schedule's name, description, links and other non-visual details, see <a href="{{ route('marketing.docs.creating_schedules') }}" class="doc-link">Creating Schedules</a>.</p>
        </div>
    </section>

    <!-- Page design -->
    <section id="page-design" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386l-1.591 1.591M21 12h-2.25m-.386 6.364l-1.591-1.591M12 18.75V21m-4.773-4.227l-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0z" />
            </svg>
            Page design
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">The first choice under <strong class="text-gray-900 dark:text-white">Edit Schedule &rarr; Style</strong> is the design of your schedule page and of each event's page. Both are free on every plan, and you can change your mind at any time: your events, links and other settings are the same in each.</p>
        <div class="doc-fields">
            <div class="doc-field">
                <h3 class="font-semibold text-gray-900 dark:text-white mb-2">Calm</h3>
                <p class="text-sm text-gray-500 dark:text-gray-400">Your header, then your events in the layout you choose. Every schedule made before this setting existed uses it.</p>
            </div>
            <div class="doc-field">
                <h3 class="font-semibold text-gray-900 dark:text-white mb-2">Bold</h3>
                <p class="text-sm text-gray-500 dark:text-gray-400">Your schedule's name lit up across the top of the page, with your next events under it as posters: each flyer whole, and a poster made from the date and the name for an event with no flyer. With more events than fit there, your list or calendar follows below. An event's page has the event's name in lights, over its details and its flyer.</p>
            </div>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Bold takes its light from your <a href="#aurora" class="doc-link">Aurora</a> colors when that is your background, and from your <a href="#color-scheme" class="doc-link">accent color</a> otherwise. It is dark when <strong class="text-gray-900 dark:text-white">Page style</strong> (in the <a href="#backgrounds" class="doc-link">Background</a> row) is Automatic. Pick a light palette there and it is the same design by day: dark letters on a pale page, with the color shining out from behind them. Bold does not show the <a href="#header-images" class="doc-link">header image</a>, and its posters are always there: the setting that shows or hides the next event is Calm's. Your embedded calendar and event graphics do not change.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Want something else entirely? <a href="#ai-agent" class="doc-link">Have your AI agent design it</a>.</p>
        <div class="doc-callout doc-callout-tip">
            <div class="doc-callout-title">See it first</div>
            <p><strong class="text-gray-900 dark:text-white">Preview: Bold</strong>, beside the choice, opens your real page in the Bold design in a new tab. Nothing changes for your visitors until you choose it and click <strong class="text-gray-900 dark:text-white">Save</strong>.</p>
        </div>
    </section>

    <!-- Profile Image -->
    <section id="profile-image" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M17.982 18.725A7.488 7.488 0 0012 15.75a7.488 7.488 0 00-5.982 2.975m11.963 0a9 9 0 10-11.963 0m11.963 0A8.966 8.966 0 0112 21a8.966 8.966 0 01-5.982-2.275M15 9.75a3 3 0 11-6 0 3 3 0 016 0z" />
            </svg>
            Profile Image
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Upload a logo, photo or avatar that represents your schedule under <strong class="text-gray-900 dark:text-white">Edit Schedule &rarr; Style &rarr; Square Profile Image</strong>. It does three jobs:</p>
        <div class="doc-fields">
            <div class="doc-field">
                <h3 class="font-semibold text-gray-900 dark:text-white mb-2">Your header</h3>
                <p class="text-sm text-gray-500 dark:text-gray-400">A large logo in the Banner header style, or a small square avatar beside your name in the Compact style.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Your social preview</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">It becomes the preview image when your schedule page is shared to a chat app or social network, unless your header image is one you uploaded, which is wider and so goes first. With neither, a background image you uploaded is used, and with none of them the page offers no preview image, so most apps show the link without a picture (Facebook may pick one from the page itself). It is never an Event Schedule image.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Lineup and venue logo walls</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">It is the logo other schedules show for you in their <a href="#header-images" class="doc-link">logo wall header</a>. A connected schedule with no profile image is skipped there.</p>
            </div>
        </div>
        <div class="doc-callout doc-callout-tip mb-6">
            <div class="doc-callout-title">Best practices</div>
            <p>Use a <strong class="text-gray-900 dark:text-white">square image</strong> (1:1 aspect ratio). Recommended minimum size is 400x400 pixels. PNG and JPG are accepted, and uploads must be under 2.5 MB. Click the tile, or <strong class="text-gray-900 dark:text-white">Change</strong> beside it, to pick another image at any time. <strong class="text-gray-900 dark:text-white">Remove</strong> takes away one you have just picked, or deletes a saved one at once after asking.</p>
        </div>

        <h3 class="doc-subheading">It becomes your favicon too <x-doc-badge plan="pro" /></h3>
        <p class="text-gray-600 dark:text-gray-300">On Pro, your profile image also becomes the icon in the browser tab on your public pages, including ticket pages. On every plan it becomes the home-screen icon when a visitor saves your schedule to their phone, and a schedule that has uploaded no image gets a plain calendar glyph there rather than the Event Schedule logo. Nothing to configure: upload a profile image and it is used automatically. This is the same reason a square image matters, since a tab icon is cropped to a square either way.</p>
    </section>

    <!-- Accent Color -->
    <section id="color-scheme" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9.53 16.122a3 3 0 00-5.78 1.128 2.25 2.25 0 01-2.4 2.245 4.5 4.5 0 008.4-2.245c0-.399-.078-.78-.22-1.128zm0 0a15.998 15.998 0 003.388-1.62m-5.043-.025a15.994 15.994 0 011.622-3.395m3.42 3.42a15.995 15.995 0 004.764-4.648l3.876-5.814a1.151 1.151 0 00-1.597-1.597L14.146 6.32a15.996 15.996 0 00-4.649 4.763m3.42 3.42a6.776 6.776 0 00-3.42-3.42" />
            </svg>
            Accent Color
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">One <strong class="text-gray-900 dark:text-white">Accent Color</strong> at the top of the Style section drives every highlighted element on your public pages. Click the square to open your system's color picker, type a hex code into the box beside it (three or six digits, with or without the #), or start from one of the ten colors under it. A new schedule starts on the accent of its <a href="#aurora" class="doc-link">Aurora</a> palette, which is picked at random, so it can be teal, blue, purple, pink, orange, red, yellow, green or near-black.</p>
        <div class="doc-fields">
            <div class="doc-field">
                <h3 class="font-semibold text-gray-900 dark:text-white mb-2">Where it appears</h3>
                <p class="text-sm text-gray-500 dark:text-gray-400">Buttons and calls to action, the follow and submit controls, the calendar and list layout toggles, the filter button, and highlights on your event pages.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Text on top of it is calculated</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Event Schedule measures the brightness of your accent color and puts black text on light accents and white text on dark ones, so a button label stays readable whatever you choose. Two kinds of accent are adjusted on a button, because as they are they would not read as one: a grey becomes near-black on the light page and near-white on the dark one, and a very dark color is lifted on the dark page. The preview shows the color your visitors get. There is nothing to set.</p>
            </div>
        </div>
        <div class="doc-callout doc-callout-tip">
            <div class="doc-callout-title">Accessibility</div>
            <p>The automatic black-or-white text keeps buttons legible, but it cannot rescue an accent that disappears into your background. Check the preview with your chosen background, and pick a saturated color that clearly separates from it.</p>
        </div>
    </section>

    <!-- Font Family -->
    <section id="typography" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 21l5.25-11.25L21 21m-9-3h7.5M3 5.621a48.474 48.474 0 016-.371m0 0c1.12 0 2.233.038 3.334.114M9 5.25V3m3.334 2.364C11.176 10.658 7.69 15.08 3 17.502m9.334-12.138c.896.061 1.785.147 2.666.257m-4.589 8.495a18.023 18.023 0 01-3.827-5.802" />
            </svg>
            Font Family
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">The <strong class="text-gray-900 dark:text-white">Font Family</strong> field at the top of the Style section offers more than 230 Google Fonts. It sets the typeface your schedule's name is written in: in the header of your schedule page, and on the cards that name you on event pages. The rest of the page keeps the standard font.</p>
        <div class="doc-fields">
            <div class="doc-field">
                <h3 class="font-semibold text-gray-900 dark:text-white mb-2">Finding a font</h3>
                <p class="text-sm text-gray-500 dark:text-gray-400">The field shows your schedule's name in the font you have chosen. Click it to open the list, where every row is your schedule's name in that font, so you compare the fonts themselves and not their names. Type in the search box to find one you already know, or press the Up and Down arrow keys to step from one font to the next with the preview following.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Live sample</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">It is your schedule's own name that is drawn, in the field, in the list and in the preview, so you can judge readability on your real text before saving. A schedule in Hebrew, Arabic or Russian is offered only the fonts that have its letters.</p>
            </div>
        </div>
        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Event graphics use their own font</div>
            <p>This setting styles web pages. <a href="{{ route('marketing.docs.event_graphics') }}" class="doc-link">Event graphics</a> are drawn as images on the server with a bundled Noto Sans family (including Hebrew and Arabic variants), so changing your font here will not change them.</p>
        </div>
    </section>

    <!-- Header Style -->
    <section id="header-style" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 8.25V18a2.25 2.25 0 002.25 2.25h13.5A2.25 2.25 0 0021 18V8.25m-18 0V6a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 6v2.25m-18 0h18" />
            </svg>
            Header Style
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Choose how the header appears at the top of your public schedule page under <strong class="text-gray-900 dark:text-white">Edit Schedule &rarr; Style &rarr; Header &rarr; Header Style</strong>. Schedules use <strong class="text-gray-900 dark:text-white">Banner</strong> unless you change it, and the live preview updates as you switch between the two.</p>

        <x-doc-screenshot id="schedule-styling--header-layout" alt="The Header row of the Style section, open: Header Style with Banner chosen, and under it the Header Image choices and a wall of ready-made pictures" />
        <div class="doc-fields">
            <div class="doc-field">
                <h3 class="font-semibold text-gray-900 dark:text-white mb-2">Banner</h3>
                <p class="text-sm text-gray-500 dark:text-gray-400">A large header carrying your header image, a prominent logo, the schedule name, description and social links. The most spacious option, and the only one that can show a header image or a logo wall.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Compact</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">A slim full-width bar at the top of the page with a small logo and the schedule name on one side, and the action cluster on the other: follow, submit and manage buttons, the filter button, and the calendar or list toggle. Your description and social or contact links move to a strip just beneath the bar.</p>
            </div>
        </div>
        <div class="doc-callout doc-callout-tip">
            <div class="doc-callout-title">Header image and Compact</div>
            <p>The header image applies to the <strong class="text-gray-900 dark:text-white">Banner</strong> style only. Compact draws no header image at all, but nothing is lost: the description and social links appear in the strip below the bar, and the picture you chose is kept for when you switch back. If a schedule was set to the old <strong class="text-gray-900 dark:text-white">Minimal</strong> style, it now reads as Compact, which is the same slim row under a clearer name.</p>
        </div>
    </section>

    <!-- Header Image -->
    <section id="header-images" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 001.5-1.5V6a1.5 1.5 0 00-1.5-1.5H3.75A1.5 1.5 0 002.25 6v12a1.5 1.5 0 001.5 1.5zm10.5-11.25h.008v.008h-.008V8.25zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z" />
            </svg>
            Header Image
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">The <strong class="text-gray-900 dark:text-white">Header Image</strong> field, under Header Style in the Header row, sets the picture at the top of your schedule page. Four choices come first, each on a tile of its own, and the ready-made pictures follow as a wall of thumbnails:</p>
        <div class="doc-fields">
            <div class="doc-field">
                <h3 class="font-semibold text-gray-900 dark:text-white mb-2">None</h3>
                <p class="text-sm text-gray-500 dark:text-gray-400">The default. A cleaner look with no header image, so your profile image and name take centre stage.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Accent color gradient</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">No picture, but a soft wash of your <a href="#color-scheme" class="doc-link">accent color</a> across the top of the header, fading out behind your name.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Venue logo wall (or Lineup logo wall)</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">A grid of logos instead of a picture. On an event schedule or curator schedule the option is called <strong class="text-gray-900 dark:text-white">Venue logo wall</strong> and shows the venues hosting your approved events; on a venue schedule it is called <strong class="text-gray-900 dark:text-white">Lineup logo wall</strong> and shows the performers at them. Each logo links to that schedule's page, and you can drag the list under the pictures to set the order. Only connected schedules that have a profile image appear, so the wall stays empty until at least one does, and the edit page warns you when that is the case.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Upload Image</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Your own header. Click the tile to choose a file. Once a picture is there the tile shows it and reads <strong class="text-gray-900 dark:text-white">Custom</strong>, with <strong class="text-gray-900 dark:text-white">Change</strong> and <strong class="text-gray-900 dark:text-white">Remove</strong> under the tiles. Use a wide image, around 1200x400 pixels or a similar aspect ratio. PNG, JPG, WebP or GIF, under 2.5 MB. It is also the picture a shared link to your schedule shows, ahead of your profile image.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">31 preset headers</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Ready-made headers shown as thumbnails, including 5am Club, Arena, Fitness Morning, Music Potential, Networking and Bagels, Ready to Dance, The Stage Awaits and Yoga and Wellness. Click one to choose it: its name appears under the wall and the preview shows it at once. The first two lines are on the page and <strong class="text-gray-900 dark:text-white">Show All</strong> opens the rest, and the arrow keys step from one picture to the next.</p>
            </div>
        </div>
        <div class="doc-callout doc-callout-tip">
            <div class="doc-callout-title">Needs the Banner header style</div>
            <p>Header images and the logo wall are drawn by the <strong class="text-gray-900 dark:text-white">Banner</strong> <a href="#header-style" class="doc-link">header style</a> only, so the pictures are on the form only while Banner is chosen. Switch to Compact and they give way to a line that says so, with your choice kept for when you switch back.</p>
        </div>
    </section>

    <!-- Background -->
    <section id="backgrounds" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4.098 19.902a3.75 3.75 0 005.304 0l6.401-6.402M6.75 21A3.75 3.75 0 013 17.25V4.125C3 3.504 3.504 3 4.125 3h5.25c.621 0 1.125.504 1.125 1.125v4.072M6.75 21a3.75 3.75 0 003.75-3.75V8.197M6.75 21h13.125c.621 0 1.125-.504 1.125-1.125v-5.25c0-.621-.504-1.125-1.125-1.125h-4.072M10.5 8.197l2.88-2.88c.438-.439 1.15-.439 1.59 0l3.712 3.713c.44.44.44 1.152 0 1.59l-2.879 2.88M6.75 17.25h.008v.008H6.75v-.008z" />
            </svg>
            Background
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">The <strong class="text-gray-900 dark:text-white">Background</strong> row starts with a <strong class="text-gray-900 dark:text-white">Background Type</strong> choice of Aurora, Gradient, Solid or Image. Picking one shows its own controls and puts the others away. The row's line names your choice beside a small swatch of it, so you can see it with the row closed.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4"><strong class="text-gray-900 dark:text-white">Page style</strong>, at the top of the Background row, sets whether your public pages are light or dark. <strong class="text-gray-900 dark:text-white">Automatic</strong> picks for you: the light style when your background is a light color or gradient, and the dark style for a dark one, an image or Aurora. Or pick a palette yourself, for example when your background image is bright: <strong class="text-gray-900 dark:text-white">Sand</strong>, <strong class="text-gray-900 dark:text-white">Mist</strong> or <strong class="text-gray-900 dark:text-white">Paper</strong> for a light page, <strong class="text-gray-900 dark:text-white">Espresso</strong>, <strong class="text-gray-900 dark:text-white">Midnight</strong> or <strong class="text-gray-900 dark:text-white">Carbon</strong> for a dark one. A palette also sets the page's own ground and text colors. A palette you pick is always how your pages look. With Automatic, a visitor keeps the light or dark of the first page they open for the rest of their visit, so moving between schedules never flips the page. An embedded calendar keeps following its own light or dark setting.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Whichever you pick, your background is drawn across the top of each page and fades into the page's own ground below, on phones as well as larger screens, so a picture is never stretched to the length of the page.</p>

        <h3 id="aurora" class="doc-subheading">Aurora</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Soft lights in your schedule's colors that drift slowly across the top of your page, with a fine grain. Aurora is drawn by the visitor's browser rather than being a picture, so it is sharp on any screen, from a phone to a large monitor, and adds almost nothing to the page's weight. It follows your page's light or dark style: pale lights on a bright page, glowing color on a deep one. Schedules you create start on Aurora, with a palette picked at random and an accent color to match it.</p>
        <div class="doc-fields">
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Palette</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Each palette is a swatch drawn as your page would look, in light or dark as the preview is. <strong class="text-gray-900 dark:text-white">From accent</strong> builds the lights from your accent color and two colors beside it. <strong class="text-gray-900 dark:text-white">Match header</strong> takes its colors from your header picture, and follows it when you change the picture; it is offered while the Banner header shows a picture. While a palette brought your accent color, picking another palette brings that palette's accent too; an accent you chose yourself is left alone. Ten ready-made palettes follow, from Lagoon to Graphite, and <strong class="text-gray-900 dark:text-white">Custom</strong> takes three colors of your own.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Shuffle</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Arranges the lights differently, and each press looks different from the last. <strong class="text-gray-900 dark:text-white">Back</strong> returns to the last ten arrangements you tried, until you leave the page.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Slow drift</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">The lights drift slowly, each one taking about a minute to cross its path. Turn it off for a still background. Visitors who ask their device for less motion, or use the accessibility widget's reduce motion, always see it still, and so does a schedule embedded on another website or turned into a picture.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Light and dark</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Use the sun and moon above the preview to see both. Text that sits straight on the page, such as the dates in your event list, stays easy to read on every palette.</p>
            </div>
        </div>

        <h3 class="doc-subheading">Gradient</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Every gradient is a swatch under <strong class="text-gray-900 dark:text-white">Colors</strong>: click one and the preview takes it. The first swatch, marked with a plus, is <strong class="text-gray-900 dark:text-white">Custom</strong>, for two colors of your own.</p>
        <div class="doc-fields">
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Preset gradients</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Over 380 gradients from uiGradients, laid out in the order of the rainbow with the greys last, so you look for a color and not for a name such as Omolon or Purple Dream. The dots above the swatches jump to a color, the name of the one under your pointer is shown under them, and the arrow keys step from one to the next so you can watch the preview change.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Custom two-color gradient</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Choosing Custom shows two colors, each with a color picker and a hex box, so you can match your brand colors exactly. The Custom swatch itself shows the result.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Rotation</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">A slider from 0 to 360 degrees sets the gradient angle, so you can make it vertical, horizontal, diagonal or anything between. It applies to preset and custom gradients alike.</p>
            </div>
        </div>

        <h3 class="doc-subheading">Solid</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-6">A single <strong class="text-gray-900 dark:text-white">Background Color</strong>. Click the square for your system's color picker, type a hex code such as <code class="doc-inline-code">#1a1a2e</code> into the box beside it, or start from one of the ten quiet colors under it.</p>

        <h3 class="doc-subheading">Image</h3>
        <div class="doc-fields">
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">37 preset backgrounds</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Ready-made backgrounds shown as thumbnails, including Abstract Sunrise, Bookshelf, Desert Retreat, Flower Field, Greyscale, River of Dreams and Stormy Night. Click one to choose it. The first two lines are on the page and <strong class="text-gray-900 dark:text-white">Show All</strong> opens the rest. They are sized for phones, so on a large screen they can look soft; <a href="#aurora" class="doc-link">Aurora</a> stays sharp at any size. While a ready-made picture is chosen, a note in the row says so, with a <strong class="text-gray-900 dark:text-white">Try Aurora</strong> button that switches the background type.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Custom upload</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Click <strong class="text-gray-900 dark:text-white">Upload Image</strong>, above the thumbnails, to use your own. Once a picture is there the tile shows it, with <strong class="text-gray-900 dark:text-white">Change</strong> and <strong class="text-gray-900 dark:text-white">Remove</strong> under it. PNG, JPG, WebP or GIF, under 2.5 MB. For a sharp background on a large screen, use a picture at least 1920 pixels wide, and wider than it is tall; the form tells you when yours is smaller. Your page sends a phone a smaller copy, and a high-resolution screen a larger one when your picture is wider than 1920 pixels.</p>
            </div>
        </div>
    </section>

    <!-- Default Layout -->
    <section id="event-layout" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25a2.25 2.25 0 01-2.25-2.25V6zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z" />
            </svg>
            Default Layout
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Choose how your events are displayed on your schedule page, under <strong class="text-gray-900 dark:text-white">Edit Schedule &rarr; Style &rarr; Events &rarr; Default Layout</strong>. Two layouts exist:</p>
        <div class="doc-fields">
            <div class="doc-field">
                <h3 class="font-semibold text-gray-900 dark:text-white mb-2">Calendar</h3>
                <p class="text-sm text-gray-500 dark:text-gray-400">Events laid out on a month grid, one cell per day, loaded one month at a time. Best when the shape of the month matters, such as a venue with something on most nights. A day shows its first three events, more where its week has room, and the rest behind <strong class="text-gray-900 dark:text-white">+N more</strong>, which opens the whole day; a day with one event shows its picture. Pointing at an event, or a first tap on a touch screen, opens a card beside the day with its date, time, place and price, the way to its tickets or sign-up, and, on your own page, Add to Calendar and share. The arrow keys move between events and days, and Page Up and Page Down change the month.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">List</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Events in date order as full-width cards, loaded well beyond the current month. Best when each event deserves its own space, or when they are spread thinly across the year.</p>
            </div>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-4">A new schedule starts on <strong class="text-gray-900 dark:text-white">List</strong>. Either way this is only the default: visitors can switch between the two with the layout toggle in the header, and their choice is remembered in their own browser for that schedule. It never changes what anyone else sees, and it does not change your setting. On a phone, the calendar becomes a compact month with that month's events listed under it.</p>
        <div class="doc-callout doc-callout-tip">
            <div class="doc-callout-title">Per-embed override</div>
            <p>Embeds ignore the visitor's saved preference, so the site doing the embedding stays in control. An embed can also override your default with <code class="doc-inline-code">?layout=calendar</code> or <code class="doc-inline-code">?layout=list</code>, so one page can carry the same schedule twice in both layouts. See <a href="{{ route('marketing.docs.sharing') }}#embed-parameters" class="doc-link">Embed URL Parameters</a>.</p>
        </div>
    </section>

    <!-- Hide Past Events -->
    <section id="hide-past-events" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            Hide Past Events
        </h2>
        <p class="text-gray-600 dark:text-gray-300">Under Default Layout in the same <strong class="text-gray-900 dark:text-white">Events</strong> row, <strong class="text-gray-900 dark:text-white">Hide Past Events</strong> keeps past events off your public schedule, so visitors only ever see what is still to come. It is off until you turn it on, it is free on every plan, and while it is on the closed row says so. Your own admin views are unaffected, so nothing is lost: the events are still there when you need them.</p>
        <p class="text-gray-600 dark:text-gray-300 mt-4">With it off, the list still leads with what is coming: past events wait under a <strong class="text-gray-900 dark:text-white">Past events</strong> button at the end of the upcoming ones, and a visitor who presses it sees them in place. When nothing is coming up, past events are shown straight away, so the page never looks empty. A schedule embedded on another site keeps showing them under the upcoming events.</p>
    </section>

    <!-- Show Next Event -->
    <section id="next-event" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" />
            </svg>
            Show Next Event
        </h2>
        <p class="text-gray-600 dark:text-gray-300">In the calendar layout, cards above the month name your next three events, the first one large and the next two beside it (under it on a phone): each with its picture, its name, when and where, and its tickets, with <strong class="text-gray-900 dark:text-white">Today</strong> or <strong class="text-gray-900 dark:text-white">Tomorrow</strong> beside the date when it is that close. They are always the next events to start, each event once (a weekly class is not two of the three), inside the sub-schedule or category the visitor is looking at, and they change by themselves as your events go by; to change what one says, edit that event. The list layout never shows them, because the list opens on your next event itself. To take the cards off your page, turn off <strong class="text-gray-900 dark:text-white">Show Next Event</strong> under Hide Past Events in the same <strong class="text-gray-900 dark:text-white">Events</strong> row. It is on until you turn it off, it is free on every plan, and while it is off the closed row says so.</p>
    </section>

    <!-- Event Pictures in the List -->
    <section id="list-pictures" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909M3.75 21h16.5a1.5 1.5 0 001.5-1.5V6a1.5 1.5 0 00-1.5-1.5H3.75A1.5 1.5 0 002.25 6v13.5a1.5 1.5 0 001.5 1.5z" />
            </svg>
            Event Pictures in the List
        </h2>
        <p class="text-gray-600 dark:text-gray-300">How large each event's flyer is drawn in the list: <strong class="text-gray-900 dark:text-white">Small</strong> (the default), <strong class="text-gray-900 dark:text-white">Medium</strong> or <strong class="text-gray-900 dark:text-white">Large</strong>. A flyer keeps its own shape at every size, so nothing on it is cut off. When your schedule has only one or two coming events, the list shows them as large cards whatever you pick, so the page never looks empty.</p>
    </section>

    <!-- Event Animation -->
    <section id="list-animation" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 00-2.456 2.456z" />
            </svg>
            Event Animation
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">The <strong class="text-gray-900 dark:text-white">Event animation</strong> setting, under Show Next Event in the <strong class="text-gray-900 dark:text-white">Events</strong> row of the Style section, brings your events to life as visitors scroll your schedule: each event card animates into place as it comes into view, then its details follow one after another: the title, the date (which flips down like a tear-off calendar page), the venue, the price and the performers. The first screen plays as an entrance when someone opens your link. It is off (<strong class="text-gray-900 dark:text-white">None</strong>) until you pick a style, and it is available on every plan.</p>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Style</th>
                        <th>Mood</th>
                        <th>What visitors see</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Rise</span></td>
                        <td>Clean</td>
                        <td>Events float gently into place, their details rising in a soft wave while the image settles.</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Focus</span></td>
                        <td>Dreamy</td>
                        <td>The image sharpens first, then each line of text comes into focus in turn.</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Slide</span></td>
                        <td>Energetic</td>
                        <td>Events glide in from the side, each detail following like a ticker, with the text and the image meeting in the middle.</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Deal</span></td>
                        <td>Playful</td>
                        <td>Events land like playing cards being dealt, then the venue and ticket badges are dealt onto the card and the performers pop in.</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Shine</span></td>
                        <td>Glowing</td>
                        <td>A sweep of your accent color lights up each event, and every badge glints as the light passes.</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Curtain</span></td>
                        <td>Theatrical</td>
                        <td>Panels in your accent color pull back to reveal each event's image, and the text is unveiled line by line.</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div class="doc-fields">
            <div class="doc-field">
                <h3 class="font-semibold text-gray-900 dark:text-white mb-2">Preview before you save</h3>
                <p class="text-sm text-gray-500 dark:text-gray-400">The stage above the styles plays your choice on your own events, drawn as your page draws them, with the sweeps of Shine and Curtain in your accent color. Use <strong>Replay</strong> to watch it again, or <strong>See it on your schedule</strong> to open your real page with the style you picked, even before saving.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Phones and computers</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">A phone lists your events in both layouts (in the Calendar layout, under a small month that jumps to a day), so it always shows the animation. On a computer it plays in the list layout; if your <a href="#event-layout" class="doc-link">default layout</a> is Calendar, visitors see it after switching to the list. The setting offers a one-click switch to the list layout.</p>
            </div>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-4">After you save a new style, the Schedule tab shows your link with a Copy button (and Share, where the device supports it), ready to send to your audience.</p>
        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Always easy to read</div>
            <p>Visitors who turn off animations on their device, or with the accessibility menu on your schedule, see every event right away with no motion. Events a visitor has already scrolled past, returns to with the back button, or prints are never hidden or replayed.</p>
        </div>
    </section>

    <!-- Event List Wording -->
    <section id="list-wording" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 8.25h9m-9 3H12m-9.75 1.51c0 1.6 1.123 2.994 2.707 3.227 1.129.166 2.27.293 3.423.379.35.026.67.21.865.501L12 21l2.755-4.133a1.14 1.14 0 01.865-.501 48.172 48.172 0 003.423-.379c1.584-.233 2.707-1.626 2.707-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0012 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018z" />
            </svg>
            Event List Wording
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">The last setting of the <strong class="text-gray-900 dark:text-white">Events</strong> row, under <strong class="text-gray-900 dark:text-white">Edit Schedule &rarr; Style &rarr; Events &rarr; Event list wording</strong>, decides how each event is worded on your schedule's list, from three choices. <strong class="text-gray-900 dark:text-white">Standard</strong> is the list's own card, and what every schedule starts with. <strong class="text-gray-900 dark:text-white">Same as the Events graphic caption</strong> words each card the way your <a href="{{ route('marketing.docs.event_graphics') }}#text-template" class="doc-link">caption</a> does, so the list says what you post to WhatsApp, and follows the caption when you change it. <strong class="text-gray-900 dark:text-white">My own wording</strong> is a template for the list alone, written with the same <a href="{{ route('marketing.docs.event_graphics') }}#variables" class="doc-link">variables</a>; it starts from your caption.</p>
        <p class="text-gray-600 dark:text-gray-300">The line with <code class="doc-inline-code">{event_name}</code> becomes the card's title and the next three lines go under it. The list keeps its day headings, each card's time, the price and Sold out labels and the picture, so the date, time, price and link variables are left out on the list, together with the words around them (<code class="doc-inline-code">🕗 {time} | 📍 {venue}</code> reads <em>📍 Blue Room</em>), and so is any line above the title. A custom field shows only where it is set to show on the event page. <code class="doc-inline-code">*bold*</code>, <code class="doc-inline-code">_italic_</code> and <code class="doc-inline-code">~strike~</code> work as they do in WhatsApp. A preview under the field shows your next three events before you save. Visitors who read your schedule in its other language see the standard cards, because your own words cannot be translated. Free on every plan.</p>
    </section>

    <!-- Custom CSS -->
    <section id="custom-css" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M17.25 6.75L22.5 12l-5.25 5.25m-10.5 0L1.5 12l5.25-5.25m7.5-3l-4.5 16.5" />
            </svg>
            Custom CSS <x-doc-badge plan="pro" />
        </h2>
        <div class="doc-callout doc-callout-plan">
            <div class="doc-callout-title">Pro feature</div>
            <p><x-doc-badge plan="pro" /> The Custom CSS box is editable on <strong class="text-gray-900 dark:text-white">Pro</strong> and <strong class="text-gray-900 dark:text-white">Enterprise</strong>, and on <a href="{{ route('marketing.docs.selfhost') }}" class="doc-link">selfhosted</a> installs, which count as Enterprise. Below Pro the row carries a Pro badge. With no CSS saved it shows an upgrade line instead of the box. If you saved CSS before, the box is shown read-only: that CSS is kept, not deleted, but it is not applied to your pages until the schedule is back on Pro, when it also becomes editable again.</p>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-4">When the built-in controls do not reach far enough, write your own CSS under <strong class="text-gray-900 dark:text-white">Edit Schedule &rarr; Style &rarr; Custom CSS</strong>, the last row of the Style section. The row shows the first line of what you have written, so you can tell with it closed that some is set. It is added to every public page drawn in your schedule's own style: your schedule page, event pages, embeds, and the pages visitors reach from them such as booking, event requests and gift cards. Ticket, order and installment payment pages use the app's standard layout, so your CSS does not reach them.</p>
        <ul class="doc-list mb-6">
            <li>Override any of the built-in styles for complete control</li>
            <li>Fine-tune spacing, borders, radii and shadows</li>
            <li>Add your own animations and effects</li>
            <li>Up to 10,000 characters per schedule</li>
        </ul>
        <p class="text-gray-600 dark:text-gray-300 mb-6">To change the page's background with CSS, aim at <code class="doc-inline-code">.gp-bg</code>, the layer the background is drawn on, and at <code class="doc-inline-code">.gp-aurora</code> inside it for Aurora. For example, <code class="doc-inline-code">.gp-bg { background-position: top; }</code> moves a picture up. If your CSS already styles the background on <code class="doc-inline-code">body</code> or <code class="doc-inline-code">html</code>, a gradient or picture background is still drawn on <code class="doc-inline-code">body</code> for you, so those rules keep working; Aurora is drawn over them.</p>
        <div class="doc-callout doc-callout-warning">
            <div class="doc-callout-title">What the sanitizer strips</div>
            <p>Saved CSS is cleaned before it is stored, so a few constructs are silently removed rather than rejected with an error. Do not rely on <code class="doc-inline-code">@import</code>, <code class="doc-inline-code">@font-face</code>, <code class="doc-inline-code">@charset</code>, <code class="doc-inline-code">expression()</code>, <code class="doc-inline-code">javascript:</code> URLs, <code class="doc-inline-code">behavior</code> or <code class="doc-inline-code">binding</code>, <code class="doc-inline-code">image-set()</code> or <code class="doc-inline-code">image()</code>, or any <code class="doc-inline-code">url()</code> pointing at an <code class="doc-inline-code">http:</code>, <code class="doc-inline-code">https:</code>, <code class="doc-inline-code">//</code> or <code class="doc-inline-code">data:</code> address. Everything else, including modern layout and animation properties, is kept as written. If a rule seems to vanish after saving, check it against that list first.</p>
        </div>
    </section>

    <!-- Hiding Sections -->
    <section id="hiding-sections" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
            </svg>
            Hiding Sections <x-doc-badge plan="pro" />
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Every panel on your schedule page and on your event pages carries a stable <code class="doc-inline-code">id</code> that starts with <code class="doc-inline-code">gp-</code>. To remove one from the public page, add a <code class="doc-inline-code">display: none</code> rule for that id in <strong class="text-gray-900 dark:text-white">Edit Schedule &rarr; Style &rarr; Custom CSS</strong>. Nothing else has to change, and you can put back what you hid by deleting the line.</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>Hide one panel</span>
            </div>
            <pre><code>#gp-talent-list { display: none; }</code></pre>
        </div>

        <div class="doc-callout doc-callout-tip">
            <div class="doc-callout-title">Two panels have their own switch</div>
            <p>The <strong>&ldquo;Notify me when tickets go on sale&rdquo;</strong> card is off unless you turn it on, and the <strong>Stay up to date</strong> sign-up panel can be turned off. Both switches are in the <a href="{{ route('marketing.docs.creating_schedules') }}#engagement-mailing-list" class="doc-link">Mailing list</a> row of the schedule form's Engagement section and work on every plan, so neither needs CSS.</p>
        </div>

        <h3 class="doc-subheading">A common example</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">The <strong class="text-gray-900 dark:text-white">performer list</strong> is the compact list of names under the <em>Lineup</em> heading, for acts that were typed in or picked up by AI import and have no page of their own. If the names on your events are often wrong or incomplete, hide the list and let the event description carry the lineup instead.</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>Hide the performer name list on event pages</span>
            </div>
            <pre><code>#gp-talent-list { display: none; }</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mt-6 mb-4">Rules can be combined, and one rule can hide several panels at once:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>Hide several at once</span>
            </div>
            <pre><code>#gp-upcoming-events,
#gp-talent-list,
#gp-reviews {
    display: none;
}</code></pre>
        </div>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Hiding a panel is not the same as turning a feature off</div>
            <p>A <code class="doc-inline-code">display: none</code> rule removes a panel from the page. It does not disable what sits behind it. People who already signed up to be notified are still notified, a hidden subscribe panel still accepts a submission posted to its address, and a hidden reviews panel does not delete the reviews. Where a real on/off setting exists, use that instead: videos, fan photos, fan comments, feedback, carpooling{{ \App\Services\Promotions\Stay22Service::isEnabled() || ! config('app.hosted') ? ', accommodation' : '' }} and the &ldquo;Notify me&rdquo; card each have their own switch on the schedule edit page, and so does the sponsor grid (<strong>Show sponsors</strong>), which hides it without deleting a sponsor. The <strong>Show Sign-Up Panel</strong> switch is the exception: like this rule, it only hides the panel, and sign-ups through your follow link, and on eventschedule.com the Follow button, still arrive.</p>
        </div>

        <h3 class="doc-subheading">Schedule page sections</h3>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Section</th>
                    </tr>
                </thead>
                <tbody>
                    <tr><td><code class="doc-inline-code">#gp-announcement</code></td><td>Your announcement bar</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-language-switcher</code></td><td>The language switcher row</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-header</code></td><td>The whole header card or bar</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-header-image</code></td><td>The header image behind the name</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-logo-wall</code></td><td>The logo wall header</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-profile-image</code></td><td>The profile picture tile</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-header-body-mobile</code>, <code class="doc-inline-code">#gp-header-body-desktop</code></td><td>Name, description, social links and buttons inside the header. Both ids name the same block at every screen width (the header used to be laid out twice), so a rule for either one applies.</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-header-bar</code></td><td>The slim bar that follows visitors down the page once the banner header has scrolled away</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-below-bar</code></td><td>The description and contact strip under the compact header</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-video-carousel</code></td><td>The strip of videos from upcoming events</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-sponsors</code></td><td>The sponsor logo grid (also on event pages)</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-map</code></td><td>The venue map: its band and the map it opens</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-map-sheet</code></td><td>The full-window venue map, on a phone and when a visitor enlarges it</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-events</code></td><td>Everything from the events heading down, including the calendar</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-next-event</code></td><td>The cards above the month calendar that show your next three events (<a href="#next-event" class="doc-link">Show Next Event</a> turns it off on any plan)</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-calendar</code></td><td>The calendar or event list panel on its own</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-subscribe</code></td><td>The follow and subscribe panel (also on event pages)</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-gallery</code></td><td>Your photo gallery (also on event pages, for an event's own gallery)</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-videos</code></td><td>Your own video grid</td></tr>
                </tbody>
            </table>
        </div>

        <h3 class="doc-subheading">Event page sections</h3>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Section</th>
                    </tr>
                </thead>
                <tbody>
                    <tr><td><code class="doc-inline-code">#gp-status-bar</code></td><td>The bar that says an event is cancelled, draft, internal or awaiting review</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-event-hero-image</code></td><td>The large square picture that stands in for a flyer when an event has none</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-talent</code></td><td>All performer cards</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-talent-list</code></td><td>The compact list of performer names</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-venue</code></td><td>The venue card</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-venue-socials</code></td><td>The venue's social links</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-venue-map</code></td><td>The map at the foot of the venue card</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-vendor-map</code></td><td>The vendors at a market, fair or expo and the link to its vendor map</td></tr>
                    @if (\App\Services\Promotions\Stay22Service::isEnabled() || ! config('app.hosted'))
                    <tr><td><code class="doc-inline-code">#gp-accommodation</code></td><td>The places-to-stay map</td></tr>
                    @endif
                    <tr><td><code class="doc-inline-code">#gp-create-your-own</code></td><td>The &ldquo;create your own schedule&rdquo; card</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-upcoming-events</code></td><td>The schedule's other upcoming events, down the left column</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-event-details</code></td><td>The main card: title, date, venue, price and buttons</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-back-link</code></td><td>The &ldquo;back to schedule&rdquo; link</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-event-title</code></td><td>The event title</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-event-short-description</code></td><td>The one-line summary under the title</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-event-date</code></td><td>The date and time row</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-event-location</code></td><td>The venue row</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-event-fields</code></td><td>The row of <a href="{{ route('marketing.docs.creating_schedules') }}#customize-custom-fields" class="doc-link">custom fields</a> you ticked <strong class="text-gray-900 dark:text-white">On event page</strong></td></tr>
                    <tr><td><code class="doc-inline-code">#gp-event-price</code></td><td>The price or free-entry row</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-event-cta</code></td><td>The main buttons on wide screens. On a phone only its carpool button is drawn, and the rest are in <code class="doc-inline-code">#gp-mobile-cta</code></td></tr>
                    <tr><td><code class="doc-inline-code">#gp-mobile-cta</code></td><td>The button bar pinned to the bottom on phones</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-event-carpool</code></td><td>The carpool button</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-event-share</code></td><td>The share button</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-event-interest</code></td><td>The &ldquo;notify me when tickets go on sale&rdquo; card</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-event-form</code></td><td>The ticket or RSVP form</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-flyer</code></td><td>The flyer image</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-about</code></td><td>The event description panel</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-gallery</code></td><td>The event's photo gallery. It takes the flyer's place at the top when there is no flyer</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-agenda-image</code></td><td>The agenda image</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-agenda</code></td><td>The agenda or setlist</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-faq</code></td><td>The event's FAQ</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-fan-content</code></td><td>Polls, fan photos, videos and comments</td></tr>
                    <tr><td><code class="doc-inline-code">#gp-reviews</code></td><td>Public reviews</td></tr>
                </tbody>
            </table>
        </div>

        <h3 id="styling-sections" class="doc-subheading">Styling, not just hiding</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">The same ids work for any rule, not only <code class="doc-inline-code">display: none</code>. <code class="doc-inline-code">#gp-about { padding: 3rem; }</code> gives the description panel more room, and <code class="doc-inline-code">#gp-venue { order: -1; }</code> moves the venue card to the top of the sidebar. See <a href="#custom-css" class="doc-link">Custom CSS</a> for what the sanitizer removes and where your rules land in the cascade.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">A rule on the panel itself always wins, because an id outranks the styling the page already puts on that element. Text is the exception: headings and body copy carry their own size on an inner element, and a size inherited from the panel never beats one set directly. So <code class="doc-inline-code">#gp-about { font-size: 1.125rem; }</code> changes nothing, while <code class="doc-inline-code">#gp-about p { font-size: 1.125rem; }</code> does. If a rule seems to be ignored, check whether you are styling the panel when you meant to style what is inside it.</p>

        <h3 id="calendar-hooks" class="doc-subheading">Smaller hooks inside the calendar</h3>
        <p class="text-gray-600 dark:text-gray-300">A few elements inside the calendar carry older names that do not start with <code class="doc-inline-code">gp-</code>: <code class="doc-inline-code">#calendar-app</code>, <code class="doc-inline-code">#month-year-title</code>, <code class="doc-inline-code">#events-carousel</code> and <code class="doc-inline-code">#event-popup</code>, which is the card that opens beside a day when an event in the month is pointed at. They are useful for small adjustments, but they are internals rather than sections, and unlike the <code class="doc-inline-code">gp-</code> ids above they may change. Prefer a <code class="doc-inline-code">gp-</code> id whenever one covers what you want.</p>
    </section>

    <!-- Your AI agent -->
    <section id="ai-agent" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 6.75h12M8.25 12h12m-12 5.25h12M3.75 6.75h.007v.008H3.75V6.75zM3.75 12h.007v.008H3.75V12zM3.75 17.25h.007v.008H3.75v-.008z" />
            </svg>
            Design it with your AI agent <x-doc-badge plan="pro" />
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Claude, ChatGPT or any other AI agent can write the <a href="#custom-css" class="doc-link">Custom CSS</a> for you. Say what the page should look like, in your own words, and paste back what it writes. The box takes CSS only, so nothing it writes can break your events, your tickets or your sales.</p>
        <ol class="doc-list doc-list-numbered mb-6">
            <li>Copy the brief below and fill in its first two lines.</li>
            <li>Give it to your agent. One that can open web pages will read this guide and your page by itself. For one that cannot, save your page from the browser and attach the file.</li>
            <li>Pick the font and the Page style it names, paste its answer under <strong class="text-gray-900 dark:text-white">Edit Schedule &rarr; Style &rarr; Custom CSS</strong> and click <strong class="text-gray-900 dark:text-white">Save</strong>.</li>
            <li>Look at your schedule and at one event, on a phone too, in light and in dark. Tell the agent what to change, and paste again. To go back, empty the box and save.</li>
        </ol>
        <pre class="whitespace-pre-wrap"><code>{{ \App\Services\GuestPages\DesignBrief::text() }}</code></pre>

        <h3 id="design-tokens" class="doc-subheading">The page's colors</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Every public page takes its colors from these. Set them on <code class="doc-inline-code">html body</code> and the whole page follows, the list, the month, the event pages and the forms included. Pick a <a href="#backgrounds" class="doc-link">Page style</a> of the same brightness as well: Paper, Mist or Sand under a light design, and Carbon, Midnight or Espresso under a dark one. Your page is then always light or always dark, and the few parts that do not read these colors match the rest.</p>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead><tr><th>Token</th><th>What it colors</th></tr></thead>
                <tbody>
                    <tr><td><code class="doc-inline-code">--gk-stage</code></td><td>The ground of the page</td></tr>
                    <tr><td><code class="doc-inline-code">--gk-stage-raised</code></td><td>A card on it: an event in the list, the venue</td></tr>
                    <tr><td><code class="doc-inline-code">--gk-stage-well</code></td><td>A field, a chip, anything sunken</td></tr>
                    <tr><td><code class="doc-inline-code">--gk-stage-ink</code></td><td>Text</td></tr>
                    <tr><td><code class="doc-inline-code">--gk-stage-ink-2</code></td><td>Quieter text: descriptions</td></tr>
                    <tr><td><code class="doc-inline-code">--gk-stage-ink-3</code></td><td>The quietest: labels, small print</td></tr>
                    <tr><td><code class="doc-inline-code">--es-accent</code></td><td>The main buttons and highlights</td></tr>
                    <tr><td><code class="doc-inline-code">--es-accent-text</code></td><td>Text on a main button</td></tr>
                    <tr><td><code class="doc-inline-code">--es-accent-readable</code></td><td>The accent where it is text on the page</td></tr>
                </tbody>
            </table>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-4">For everything else there are the ids under <a href="#hiding-sections" class="doc-link">Hiding Sections</a>, which stay the same from one release to the next. The classes that begin with <code class="doc-inline-code">gk-</code> are finer and may change, so look at your page after an update if your CSS uses them.</p>
        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Selfhosted: a whole design of your own</div>
            <p>On a <a href="{{ route('marketing.docs.selfhost') }}" class="doc-link">selfhosted</a> install an agent can go further and write the page's own templates. A design is one folder, <code class="doc-inline-code">resources/views/designs/your-design</code>, and it appears under <a href="#page-design" class="doc-link">Page design</a> as soon as it is there. Point your agent at <a href="https://github.com/eventschedule/eventschedule/blob/main/docs/PAGE_DESIGNS.md" target="_blank" rel="noopener" class="doc-link">docs/PAGE_DESIGNS.md</a>. An update leaves your folder alone.</p>
        </div>
    </section>

    <!-- Live Preview -->
    <section id="live-preview" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 17.25v1.007a3 3 0 01-.879 2.122L7.5 21h9l-.621-.621A3 3 0 0115 18.257V17.25m6-12V15a2.25 2.25 0 01-2.25 2.25H5.25A2.25 2.25 0 013 15V5.25m18 0A2.25 2.25 0 0018.75 3H5.25A2.25 2.25 0 003 5.25m18 0V12a2.25 2.25 0 01-2.25 2.25H5.25A2.25 2.25 0 013 12V5.25" />
            </svg>
            Live Preview
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">A <strong class="text-gray-900 dark:text-white">Preview</strong> of your page stands beside the Style form and stays in place as you scroll, so it is still there with a row open. It draws your header, then your next events (or their month, in the Calendar layout) on your background, in your accent color and font, and redraws as you change any of them, so you can experiment freely without publishing anything half-finished.</p>
        <div class="doc-fields">
            <div class="doc-field">
                <h3 class="font-semibold text-gray-900 dark:text-white mb-2">On a narrower screen</h3>
                <p class="text-sm text-gray-500 dark:text-gray-400">On a laptop with the sidebar open, a tablet or a phone, the preview is a strip pinned under the Style heading. It shows the part you are changing: your header, your background while the Background row is open, or your event cards while the Events row is open. The arrow beside it opens the whole preview.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Light and dark</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Your visitors get the light or the dark version of your page according to their own device. The sun and moon buttons above the preview switch it between the two, and leave the theme of your own admin alone.</p>
            </div>
        </div>

        <div class="doc-callout doc-callout-tip">
            <div class="doc-callout-title">Save when you are happy</div>
            <p>The preview is only a preview. Click <strong class="text-gray-900 dark:text-white">Save</strong> in the bar at the bottom of the page to apply your changes, then use <strong class="text-gray-900 dark:text-white">View Schedule</strong> under the preview to open the real page in a new tab, including any custom CSS, which the preview does not draw. While changes are waiting, <strong class="text-gray-900 dark:text-white">Not saved yet</strong> stands beside that link, because the real page still shows what was last saved.</p>
        </div>
    </section>

    <!-- AI Style Generator -->
    <section id="ai-style-generator" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.455 2.456L21.75 6l-1.036.259a3.375 3.375 0 00-2.455 2.456zM16.894 20.567L16.5 21.75l-.394-1.183a2.25 2.25 0 00-1.423-1.423L13.5 18.75l1.183-.394a2.25 2.25 0 001.423-1.423l.394-1.183.394 1.183a2.25 2.25 0 001.423 1.423l1.183.394-1.183.394a2.25 2.25 0 00-1.423 1.423z" />
            </svg>
            AI Style Generator <x-doc-badge plan="enterprise" />
        </h2>
        <div class="doc-callout doc-callout-plan">
            <div class="doc-callout-title">Enterprise feature</div>
            <p><x-doc-badge plan="enterprise" /> AI style generation needs the <strong class="text-gray-900 dark:text-white">Enterprise</strong> plan. A <a href="{{ route('marketing.docs.selfhost') }}" class="doc-link">selfhosted</a> install counts as Enterprise, so nothing here is held back by plan there, but it does need its own AI keys (see below).</p>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Let AI put together a coherent look for your schedule from its name, type and description, so the color, font and images belong to each other rather than being chosen one at a time.</p>
        <ol class="doc-list doc-list-numbered mb-6">
            <li>Click <strong class="text-gray-900 dark:text-white">AI Generator</strong>, at the end of the Style section's title row.</li>
            <li>Tick which of the five elements to generate: profile image, header image, accent color, font, or background image. The dialog marks the ones you have already set with a dot, so you can leave them alone.</li>
            <li>Optionally add <strong class="text-gray-900 dark:text-white">Style instructions</strong>, for example "modern and minimal with blue tones", and tick <strong class="text-gray-900 dark:text-white">Save as default for this schedule</strong> to keep them for next time. <strong class="text-gray-900 dark:text-white">View/edit AI prompt</strong> shows the prompt that will be sent and lets you adjust it for this run.</li>
            <li>Click <strong class="text-gray-900 dark:text-white">Generate</strong>, then review the previews in the dialog. <strong class="text-gray-900 dark:text-white">Regenerate</strong> redoes one item, <strong class="text-gray-900 dark:text-white">Accept</strong> drops the results into the Style form, <strong class="text-gray-900 dark:text-white">Discard</strong> throws them away, and nothing reaches your public page until you click Save on the form itself.</li>
        </ol>
        <div class="doc-fields">
            <div class="doc-field">
                <h3 class="font-semibold text-gray-900 dark:text-white mb-2">Color and font come first</h3>
                <p class="text-sm text-gray-500 dark:text-gray-400">The accent color and font are generated in one step, then the images are generated with that color passed in, so they share a palette. If you leave the profile image out of the selection, the existing one is described to the model instead, so a new header still matches it.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Daily limits</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">On the hosted platform, AI text and AI image generation each have a daily allowance per schedule, shared with the other AI features. A selfhosted install has no such limit. AI generation is disabled in demo mode.</p>
            </div>
        </div>
        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Selfhosted API keys</div>
            <p>Selfhosted installs supply their own keys, and either a <a href="https://ai.google.dev/" target="_blank" rel="noopener" class="doc-link">Gemini API key</a> or an <a href="https://platform.openai.com/" target="_blank" rel="noopener" class="doc-link">OpenAI API key</a> is enough to use every part of the generator. The accent color and font use Gemini when its key is set and OpenAI when it is not, unless the operator chose OpenAI for AI text. Image generation uses OpenAI when its key is set, and Gemini otherwise. The button does not appear at all until at least one key is configured. On the hosted platform, a schedule below Enterprise sees the button greyed out.</p>
        </div>
    </section>

    <!-- Remove Branding -->
    <section id="remove-branding" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
            Remove Branding <x-doc-badge plan="pro" />
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Free schedules on eventschedule.com carry a small "Made with Event Schedule" credit at the foot of their public pages. There is no switch for it: it is removed automatically the moment the schedule is on <strong class="text-gray-900 dark:text-white">Pro</strong> or <strong class="text-gray-900 dark:text-white">Enterprise</strong>, and it returns if the plan lapses. The one exception is a Pro or Enterprise plan an admin granted by hand, which keeps it. For an overview, see <a href="{{ marketing_url('/features/white-label') }}" class="doc-link">white-label event pages and tickets</a>.</p>
        <div class="doc-fields">
            <div class="doc-field">
                <h3 class="font-semibold text-gray-900 dark:text-white mb-2">What a paid plan removes</h3>
                <p class="text-sm text-gray-500 dark:text-gray-400">Five surfaces at once: the credit at the foot of your pages, the "Running an event of your own?" card at the foot of your event pages, the credit line printed under your embed snippets, the same line inside a ticket or RSVP embed, and the footer of your newsletter emails.{{ config('ads.enabled') || ! config('app.hosted') ? ' Ads, where a platform runs them on free schedules, follow the same tier.' : '' }} The calendar inside an embed never carries any of it, on any plan; an event a visitor opens from it ends with the same credit your pages carry, for as long as they carry it.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">White-label your schedule</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">With those gone, a hosted schedule reads entirely as your own to visitors. Pair it with a <a href="{{ route('marketing.docs.creating_schedules') }}#custom-domain" class="doc-link">custom domain</a> on Enterprise and the one thing on the page that points back at Event Schedule is the Privacy Policy link at its foot, which opens our policy because we host the page. <a href="{{ route('marketing.docs.event_graphics') }}" class="doc-link">Event graphics</a> are the exception: an image generated on the hosted platform carries a small eventschedule.com credit in its bottom-right corner on every plan.</p>
            </div>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-4">A single-tenant <a href="{{ route('marketing.docs.selfhost') }}" class="doc-link">selfhosted</a> install has no plan tiers at all, so the event-page card, the embed and newsletter lines and ads are all absent by default, with nothing to buy. If instead you run your own multi-tenant platform on Event Schedule, those surfaces follow each tenant's tier exactly as they do on eventschedule.com.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">On every install that is not eventschedule.com itself, upgrading never removes that credit at the foot. It is the attribution the Attribution Assurance License asks for in return for the application, so there is no setting that removes it. On a single-tenant selfhost, and on a platform of your own, it is on every page, whatever the schedule's plan.</p>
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
            <li><a href="{{ route('marketing.docs.creating_schedules') }}" class="doc-link">Creating Schedules</a> - Configure details, settings, sub-schedules, and integrations</li>
            <li><a href="{{ route('marketing.docs.managing_schedules') }}" class="doc-link">Managing Schedules</a> - Plans, team members, and booking requests</li>
            <li><a href="{{ route('marketing.docs.event_graphics') }}" class="doc-link">Event Graphics</a> - Generate shareable images for social media</li>
            <li><a href="{{ route('marketing.docs.sharing') }}" class="doc-link">Sharing Your Schedule</a> - Embed and share your schedule</li>
            <li><a href="{{ route('marketing.docs.creating_events') }}" class="doc-link">Creating Events</a> - Add events to see your styling in action</li>
        </ul>
    </section>


</x-docs-page>
