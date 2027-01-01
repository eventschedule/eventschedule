<x-docs-page
    key="event-graphics"
    title="How to Make Event Graphics and Text Posts - Event Schedule"
    description="Turn your upcoming events into one shareable image and ready-to-paste text, free on every plan: layouts, social sizes and every template variable."
    lede="Compose your upcoming events into one image and one block of text you can paste anywhere: a social post, a WhatsApp group, or an email."
    plan="free"
>
    <x-slot:toc>
        <x-doc-nav-link href="#overview">Overview</x-doc-nav-link>
        <x-doc-nav-link href="#header-footer-text">Header &amp; Footer Text</x-doc-nav-link>
        <x-doc-nav-link href="#dates-and-numbers">Dates and Numbers</x-doc-nav-link>
        <x-doc-nav-link href="#text-template">Text Template</x-doc-nav-link>
        <x-doc-nav-link href="#quick-reference">Quick Reference</x-doc-nav-link>
        <x-doc-nav-link href="#variables">All Variables</x-doc-nav-link>
        <x-doc-nav-link href="#ai-prompt">AI Text Prompt</x-doc-nav-link>
        <x-doc-nav-link href="#email-scheduling">Email Scheduling</x-doc-nav-link>
        <x-doc-nav-link href="#public-link">Public Link</x-doc-nav-link>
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
            Event Graphics builds two things from your upcoming events at once: a single PNG image made from their flyers, and a block of formatted text listing the same events. Nothing is posted for you, so the result works anywhere:
        </p>
        <ul class="doc-list mb-6">
            <li>Social media posts (Instagram, Facebook, Twitter/X)</li>
            <li>WhatsApp and Telegram messages</li>
            <li>Email <a href="{{ route('marketing.docs.newsletters') }}" class="doc-link">newsletters</a></li>
            <li>Anywhere else you can paste an image or some text</li>
        </ul>

        <div class="doc-callout doc-callout-plan mb-6">
            <div class="doc-callout-title">Free on every plan</div>
            <p><x-doc-badge plan="free" /> Generating, downloading and copying event graphics is free on every plan, and so is uploading a flyer to an event. Three parts are <strong class="text-gray-900 dark:text-white">Enterprise</strong>: the <a href="#ai-prompt" class="doc-link">AI text prompt</a>, <a href="#email-scheduling" class="doc-link">scheduled graphic emails</a> and the <a href="#public-link" class="doc-link">public link</a>. A <a href="{{ route('marketing.docs.selfhost') }}" class="doc-link">selfhosted</a> install counts as Enterprise, so nothing on this page is held back by plan there.</p>
            <p class="mt-2">On eventschedule.com every graphic carries a small eventschedule.com credit in its bottom-right corner, whatever your plan, and upgrading does not remove it. A selfhosted install adds no credit.</p>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">
            To open it, go to your schedule in the admin panel and choose <strong>Events graphic</strong> from the <strong>Actions</strong> menu at the end of the schedule's title row. Anyone on the schedule's team can open the page and generate; saving the settings, uploading a header image and sending the scheduled email are for the owner and admins. The link above the page's title, named after your schedule, goes back to it.
        </p>

        <x-doc-screenshot id="event-graphics--graphic-page" alt="The Events graphic page: the settings in a column on one side, the image and its caption on the other" loading="eager" />

        <h3 class="doc-subheading">The page</h3>
        <ul class="doc-list mb-6">
            <li><strong class="text-gray-900 dark:text-white">Settings</strong> are a column beside the result. <strong class="text-gray-900 dark:text-white">Layout</strong>, <strong class="text-gray-900 dark:text-white">Flyers per row</strong> and <strong class="text-gray-900 dark:text-white">Shape</strong> are always open, and six rows open in place under them: <strong class="text-gray-900 dark:text-white">Events</strong>, <strong class="text-gray-900 dark:text-white">Header and footer</strong>, <strong class="text-gray-900 dark:text-white">Dates and numbers</strong>, <strong class="text-gray-900 dark:text-white">Caption</strong>, <strong class="text-gray-900 dark:text-white">Scheduled email</strong> and <strong class="text-gray-900 dark:text-white">Public link</strong>. Each row has a line under its name saying what it holds, so a setting can be read without opening it.</li>
            <li><strong class="text-gray-900 dark:text-white">The image</strong> redraws by itself about half a second after you change something. While a new one is on its way the old one is dimmed and marked Updating, and its buttons are off. Under it are <strong class="text-gray-900 dark:text-white">Copy image</strong>, <strong class="text-gray-900 dark:text-white">Download</strong>, and <strong class="text-gray-900 dark:text-white">Share</strong> on devices whose browser can share a file, where it hands the image and the caption to another app together. <strong class="text-gray-900 dark:text-white">Refresh</strong> above it asks for a fresh one, for example after adding an event in another tab, and pressing the image enlarges it.</li>
            <li><strong class="text-gray-900 dark:text-white">The caption</strong> stands beside the image on a wide window, with <strong class="text-gray-900 dark:text-white">Copy caption</strong>. On a smaller laptop one of the two is shown in full and the other as a single line with its button: opening the Caption row, or pressing the arrow beside the caption, swaps them.</li>
            <li><strong class="text-gray-900 dark:text-white">Saving</strong> is not needed for a download: what you download is what is on screen. While something is unsaved a bar along the foot of the page names what changed, with <strong class="text-gray-900 dark:text-white">Discard changes</strong> and <strong class="text-gray-900 dark:text-white">Save</strong>. Save keeps your settings for next time, and the scheduled email uses the saved ones.</li>
            <li><strong class="text-gray-900 dark:text-white">On a phone</strong> the image and the caption come first and the settings follow. A small copy of the image stays in the corner while you change a setting further down, and leads back up.</li>
        </ul>
        <p class="text-gray-600 dark:text-gray-300 mb-6">
            If some upcoming events use a different timezone than the schedule, and so may show the wrong time on the graphic, a notice at the top of the page says how many, with <strong class="text-gray-900 dark:text-white">Review</strong> leading to the schedule so you can correct them before sharing.
        </p>

        <h3 id="events" class="doc-subheading">Which events</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The page reads your schedule's upcoming events, earliest first:
        </p>
        <ul class="doc-list mb-6">
            <li><strong class="text-gray-900 dark:text-white">Upcoming or ongoing only.</strong> An event that has started but not finished still counts.</li>
            <li><strong class="text-gray-900 dark:text-white">Flyer required for the image.</strong> Only events that have their own flyer image are drawn. Events without one still appear in the text, which needs no artwork.</li>
            <li><strong class="text-gray-900 dark:text-white">Hidden events stay hidden.</strong> Draft and internal events, unlisted events, password-protected events and cancelled events are never included.</li>
            <li><strong class="text-gray-900 dark:text-white">Up to 20 events.</strong> That is the ceiling; <strong>Number of events</strong> can lower it, and <strong>Choose the events</strong> decides which ones they are.</li>
            <li><strong class="text-gray-900 dark:text-white">A recurring event appears once, under its next date.</strong> It is placed by that date among your other events, and the image and the caption both show that date, even when the series began weeks ago. Today's date counts until it starts. A series with no date in the coming year is left out.</li>
            <li><strong class="text-gray-900 dark:text-white">Recurring events can be left out</strong> with <strong>Exclude recurring events</strong>, which affects both the image and the caption. The switch is offered once the schedule has a recurring event.</li>
        </ul>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The <strong>Events</strong> row holds the settings that decide which events are used:
        </p>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Setting</th>
                        <th>What it does</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><strong class="text-gray-900 dark:text-white">Number of events</strong></td>
                        <td>How many upcoming events to include, from 1 to 20. "All, up to 20" uses the maximum.</td>
                    </tr>
                    <tr>
                        <td><strong class="text-gray-900 dark:text-white">Limit per performer or venue</strong></td>
                        <td>Caps how many events any one performer or venue can contribute, from 1 to 10, so a single act or room cannot fill the graphic. It counts the performer and venue schedules attached to each event, not the schedule the graphic is for, and it fills the freed slots from further down the calendar. Because it counts venues too, the graphic can still come out shorter than Number of events when your events do not spread across enough different performers and venues: a residency at one room with a cap of 2 gives you 2 events, however many are coming up. Applies to the image and the caption alike. "No limit" is the default and changes nothing.</td>
                    </tr>
                    <tr>
                        <td><strong class="text-gray-900 dark:text-white">Exclude recurring events</strong></td>
                        <td>Leaves recurring events out of both the image and the caption.</td>
                    </tr>
                    <tr>
                        <td><strong class="text-gray-900 dark:text-white">Choose the events</strong></td>
                        <td>A list of the coming events with a flyer, to tick by hand. See below.</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <h3 id="choose-events" class="doc-subheading">Choosing the events by hand</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            <strong class="text-gray-900 dark:text-white">Choose the events</strong>, at the end of the Events row, lists up to 100 coming events that have a flyer, each with a small picture, its name, its date and its venue. All of them are ticked to begin with. Untick the ones you do not want and the next ones take their places, so picking 18 posters out of 30 events is a matter of unticking 12. A recurring event is one line, under its next date.
        </p>
        <ul class="doc-list mb-6">
            <li><strong class="text-gray-900 dark:text-white">The count above the list</strong> says how many are on the image out of the number of events you set, such as "16 of 18". That number never grows by itself, so ticking more does not make the flyers smaller: when more are ticked than fit, the page says so, the earliest go on and the others stand under a line in the list, <strong class="text-gray-900 dark:text-white">No room for these</strong>. One that the limit per performer or venue leaves out is marked.</li>
            <li><strong class="text-gray-900 dark:text-white">The choice stays right next week.</strong> With <strong class="text-gray-900 dark:text-white">Add new events by themselves</strong> on, as it is to begin with, what is remembered is what you took off: a new event with a flyer is added by itself, and an event that has passed drops out of the list.</li>
            <li><strong class="text-gray-900 dark:text-white">Or only the ones you picked.</strong> Turn that switch off and the image holds the ticked events and no others. New ones appear in the list without a tick, and as the chosen ones pass the image empties until you tick more.</li>
            <li><strong class="text-gray-900 dark:text-white">An event is missing?</strong> The list is of events with a flyer. A line under it says how many coming events have none.</li>
            <li><strong class="text-gray-900 dark:text-white">It holds everywhere once you save:</strong> the download, the scheduled email, the public link and the caption. If you switch on <strong>Include every upcoming event</strong> in the Caption row, the caption also lists the events you took off the image.</li>
        </ul>
        <p class="text-gray-600 dark:text-gray-300 mb-6">
            Every flyer also carries a QR code in its lower corner pointing at that event's page, so a printed or projected graphic still leads people to the listing. <strong>QR code on each flyer</strong>, under Dates and numbers, turns them off.
        </p>

        <h3 class="doc-subheading">Layout</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Layout is the first choice on the page: three tiles, each with a sketch of what it draws, and a line under them describing the chosen one. A layout says how the flyers are arranged; where the result is posted is a matter of <a href="#shape" class="doc-link">Shape</a>.
        </p>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Layout</th>
                        <th>What it draws</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><strong class="text-gray-900 dark:text-white">Grid</strong></td>
                        <td>Flyers side by side in a block, all drawn at one size</td>
                    </tr>
                    <tr>
                        <td><strong class="text-gray-900 dark:text-white">Rows</strong></td>
                        <td>Rows that fill the width, where each flyer keeps its own shape. The rows hold about the same number of flyers, so none is left alone at the end</td>
                    </tr>
                    <tr>
                        <td><strong class="text-gray-900 dark:text-white">List</strong></td>
                        <td>One event on each line: a small flyer, then the event name, its short description, the venue and the date and time</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-6">
            <strong>Flyers per row</strong>, under the layout, is how many flyers are drawn before wrapping to the next row, from 1 to 10, or Auto. On Auto, Rows puts up to 6 on a row. Flyers per row is switched off for List, which puts one event on each line.
        </p>

        <h3 id="shape" class="doc-subheading">Shape</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            <strong>Shape</strong> fits the finished graphic to a fixed social-media shape. The graphic is scaled to fit inside the shape and centered, and the padding around it is filled with your schedule's own background, so nothing is ever cropped or stretched. Under the five shapes the page gives the chosen one's size in pixels and where it is used.
        </p>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Option</th>
                        <th>Pixels</th>
                        <th>Where it is used</th>
                    </tr>
                </thead>
                <tbody>
                    <tr><td>Natural</td><td>No fixed shape: the size the flyers need, which grows with the number of events</td><td>Anywhere a fixed shape is not needed</td></tr>
                    <tr><td>Square</td><td>1080 × 1080</td><td>Instagram and Facebook posts</td></tr>
                    <tr><td>Portrait</td><td>1080 × 1350</td><td>The tallest post an Instagram feed shows</td></tr>
                    <tr><td>Story</td><td>1080 × 1920</td><td>Stories and WhatsApp status</td></tr>
                    <tr><td>Wide</td><td>1200 × 630</td><td>Link previews, X and banners</td></tr>
                </tbody>
            </table>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-6">
            A fixed shape is a fixed number of pixels, so the more events you include the smaller each flyer is drawn inside it. In Rows with the Natural shape more events make the image longer instead, and the flyers keep their size. The page says which of the two holds under Number of events. Twenty events fill a grid roughly twice the width of a Square post, which halves every flyer and its text. If the artwork is coming out too small to read, lower <strong>Number of events</strong> or switch back to Natural, which lets the graphic grow instead.
        </p>

        <p class="text-gray-600 dark:text-gray-300 mb-6">
            <strong>Border</strong>, below the shapes, puts a black, white or accent-colored border around the whole graphic, with a thinner line of it under the header image. <strong>Another color</strong> opens a color picker for any other. It is off unless you choose one.
        </p>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Nothing to draw</div>
            <p>If no upcoming event has a flyer image, the image's place says so, with a link back to your schedule. Add a flyer to at least one upcoming event, or use the caption on its own: it is still there to copy.</p>
        </div>
    </section>

    <!-- Header & Footer Text -->
    <section id="header-footer-text" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
            </svg>
            Header &amp; Footer Text
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The <strong>Header and footer</strong> row brands the image itself. Its settings are all optional, and the text is drawn in your schedule's own colors and reading direction.
        </p>
        <div class="doc-fields mb-6">
            <div class="doc-field">
                <h3 class="font-semibold text-gray-900 dark:text-white mb-2">Header</h3>
                <p class="text-sm text-gray-600 dark:text-gray-400"><strong>None</strong>, <strong>A picture</strong>, or <strong>Build it here</strong> for a header you <a href="#build-header" class="doc-link">put together on the page</a>. Going from one to another keeps what the others held. For a picture, upload a JPG, PNG, GIF or WebP to run across the top of the graphic, edge to edge. It is scaled to the full width of the image, and a wide, short band works best: in Grid and List it is capped at 200 pixels tall and in Rows at a quarter of the image's width, and a taller picture is cropped around its middle. Upload a new file to replace it, or remove it. Unlike the other settings it is saved the moment you choose it, without pressing Save, and the scheduled email uses it from the next send.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Profile Image</h4>
                <p class="text-sm text-gray-600 dark:text-gray-400">Turn on <strong>Show the profile image</strong> to put your schedule's profile image at the top, centered below the header image and above the events, with space above and below it. It keeps its own shape, up to 120 pixels tall and 360 wide; without a header image it sits at the very top. The switch is offered once the schedule has a profile image, which is set in the schedule's settings.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Header Text</h4>
                <p class="text-sm text-gray-600 dark:text-gray-400">A bold headline on one line in one color, centered above the events. It shrinks automatically to fit the width and is truncated with an ellipsis if it still does not. Up to 200 characters.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Footer Text</h4>
                <p class="text-sm text-gray-600 dark:text-gray-400">A sign-off below the events, in a slightly softer tone than the events themselves. Up to two lines and 300 characters; extra lines are dropped.</p>
            </div>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-6">
            The pieces stack in order: the header at the very top, then the profile image, then the header text, then the events. A banner with your logo under it and a tagline below that takes all three. With a built header, the profile image and the header text are put away unless one of them is in use, because both belong on the header itself; one that is in use is drawn under it.
        </p>

        <h3 id="build-header" class="doc-subheading">Building the header</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Choose <strong class="text-gray-900 dark:text-white">Build it here</strong> under Header. The editor opens the first time, and <strong class="text-gray-900 dark:text-white">Edit the header</strong> opens it again. It shows the header exactly as it is drawn on the graphic, and everything on it can be moved. The header stays at the top of the window while you work on what is under it.
        </p>
        <ul class="doc-list mb-4">
            <li><strong class="text-gray-900 dark:text-white">Logos.</strong> Your schedule's own profile picture and those of the venues on your upcoming events are offered: press one to add it, or <strong class="text-gray-900 dark:text-white">Add all the venues</strong> for all of them in one or two even rows under the text. The header grows when it has to, and one Undo takes them all off. Venues with no profile picture are named under the list; <strong class="text-gray-900 dark:text-white">Upload pictures</strong> adds their logos and any others, up to 40 pictures on one header.</li>
            <li><strong class="text-gray-900 dark:text-white">Round logos.</strong> A venue's logo comes in whole, inside a circle. <strong class="text-gray-900 dark:text-white">Logo size inside the circle</strong> makes it larger or smaller there, <strong class="text-gray-900 dark:text-white">Fill around the logo</strong> is the color behind it, and a ring can go around it. <strong class="text-gray-900 dark:text-white">Do the same to all the logos</strong> gives the other venues' logos the same shape, ring and size. Turn <strong class="text-gray-900 dark:text-white">Cut it round</strong> off for a logo in its own shape.</li>
            <li><strong class="text-gray-900 dark:text-white">Text.</strong> Up to six lines, each with its own colors and size, and plain or poster lettering. Select some words and press <strong class="text-gray-900 dark:text-white">Color the selected words</strong> to give them a second color; in the field they then stand between stars, <code class="doc-inline-code">*like this*</code>. For another line, press <strong class="text-gray-900 dark:text-white">Add text</strong>. The buttons under the field write what they say: <strong class="text-gray-900 dark:text-white">Today: 01/01</strong> puts in <code class="doc-inline-code">{day_pad}/{month_pad}</code>, which is the right date every week.</li>
            <li><strong class="text-gray-900 dark:text-white">Color strips.</strong> <strong class="text-gray-900 dark:text-white">Add a color strip</strong> lays a band behind everything, as wide as the line of text it finds, for texts and logos to stand on together. It has a color, a width, a height and round or square ends. A background behind one line alone is a setting of that text. When letters are close in color to what they stand on, the editor says so.</li>
            <li><strong class="text-gray-900 dark:text-white">Placing.</strong> Drag a picture or a text to move it, or its corner to change its size. On a touch screen, tap it first, and swipe the header sideways to see the rest. It catches on the middle of the header and on the line of the others; hold Alt to place it freely. <strong class="text-gray-900 dark:text-white">Center across</strong> and <strong class="text-gray-900 dark:text-white">Center top to bottom</strong> do it exactly, <strong class="text-gray-900 dark:text-white">Space the row evenly</strong> spreads the pictures standing on one line, and <strong class="text-gray-900 dark:text-white">Exact position</strong> takes numbers. On the keyboard the arrows move it (further with Shift), + and - change its size and Delete removes it.</li>
            <li><strong class="text-gray-900 dark:text-white">The header itself.</strong> With nothing selected: any color, a height, and a background picture if you want one. Where that picture is see-through the header color shows, so a texture saved as a see-through PNG can be recolored with one change. Under every color are the ones already on the header, to use again with one press.</li>
            <li><strong class="text-gray-900 dark:text-white">Going back.</strong> <strong class="text-gray-900 dark:text-white">Undo</strong>, or Ctrl+Z (Cmd+Z on a Mac), takes back one step at a time, <strong class="text-gray-900 dark:text-white">Clear the header</strong> included.</li>
        </ul>
        <p class="text-gray-600 dark:text-gray-300 mb-6">
            <strong class="text-gray-900 dark:text-white">Done</strong> puts the header on the preview and <strong class="text-gray-900 dark:text-white">Save</strong> keeps it, for the download, the scheduled email and the public link. Positions are kept in proportion, so the header looks the same in every layout and shape.
        </p>

        <h3 class="doc-subheading">Schedule Variables</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Header and footer text, and the text on a built header, support a small set of schedule-wide variables. The most used ones are buttons under each field, named after what they write today: press one to put it in. Unlike the per-event variables used in the <a href="#text-template" class="doc-link">caption's wording</a> or on the date strip, these describe the schedule or the batch as a whole, not any single event.
        </p>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Variable</th>
                        <th>Description</th>
                    </tr>
                </thead>
                <tbody>
                    <tr><td><code class="doc-inline-code">{schedule_name}</code></td><td>The schedule's display name</td></tr>
                    <tr><td><code class="doc-inline-code">{month_name}</code></td><td>Current month (e.g. "May"), translated</td></tr>
                    <tr><td><code class="doc-inline-code">{month_short}</code></td><td>Current month abbreviation (e.g. "May"), translated</td></tr>
                    <tr><td><code class="doc-inline-code">{month}</code></td><td>Current month number (e.g. "5")</td></tr>
                    <tr><td><code class="doc-inline-code">{month_pad}</code></td><td>Current month number, zero-padded (e.g. "05")</td></tr>
                    <tr><td><code class="doc-inline-code">{year}</code></td><td>Current year (e.g. "2026")</td></tr>
                    <tr><td><code class="doc-inline-code">{day}</code></td><td>Current day of the month (e.g. "3")</td></tr>
                    <tr><td><code class="doc-inline-code">{day_pad}</code></td><td>Current day of the month, zero-padded (e.g. "03")</td></tr>
                    <tr><td><code class="doc-inline-code">{date_dmy}</code></td><td>Today's date, day first (e.g. "3/5")</td></tr>
                    <tr><td><code class="doc-inline-code">{date_mdy}</code></td><td>Today's date, month first (e.g. "5/3")</td></tr>
                    <tr><td><code class="doc-inline-code">{date_full_dmy}</code></td><td>Today's date with the year, day first (e.g. "03/05/2026")</td></tr>
                    <tr><td><code class="doc-inline-code">{date_full_mdy}</code></td><td>Today's date with the year, month first (e.g. "05/03/2026")</td></tr>
                    <tr><td><code class="doc-inline-code">{day_name}</code></td><td>Current weekday (e.g. "Wednesday"), translated</td></tr>
                    <tr><td><code class="doc-inline-code">{day_short}</code></td><td>Current weekday abbreviation (e.g. "Wed"), translated</td></tr>
                    <tr><td><code class="doc-inline-code">{first_event_date}</code></td><td>Date of the earliest event in the graphic (e.g. "May 3")</td></tr>
                    <tr><td><code class="doc-inline-code">{last_event_date}</code></td><td>Date of the latest event in the graphic (e.g. "May 28")</td></tr>
                </tbody>
            </table>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The date variables read "now" in your schedule's timezone. Per-event variables such as <code class="doc-inline-code">{event_name}</code> are not available here, because a header covers the whole batch.
        </p>

        <h3 class="doc-subheading">Examples</h3>
        <ul class="doc-list mb-6">
            <li><code class="doc-inline-code">Spring Lineup {month_name} {year}</code></li>
            <li><code class="doc-inline-code">{schedule_name} - Upcoming Events</code></li>
            <li><code class="doc-inline-code">{first_event_date} to {last_event_date}</code></li>
        </ul>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Fonts on the image</div>
            <p>The graphic is drawn with built-in Noto fonts, picked automatically from the characters in your text so Hebrew and Arabic render correctly. The font you choose in <a href="{{ route('marketing.docs.schedule_styling') }}" class="doc-link">schedule styling</a> applies to your web pages, not to this image; the background and text colors do come from your schedule.</p>
        </div>
    </section>

    <section id="dates-and-numbers" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" />
            </svg>
            Dates and Numbers
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The <strong>Dates and numbers</strong> row holds what is drawn on each flyer. The date strip applies to Grid and Rows; the List layout writes each name and date itself.
        </p>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Setting</th>
                        <th>What it does</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><strong class="text-gray-900 dark:text-white">Date on each flyer</strong></td>
                        <td>Draws a date strip across the top of each flyer. <strong>None</strong> (the default) draws nothing, <strong>On the flyer</strong> puts a translucent dark band over the artwork, and <strong>Above the flyer</strong> puts it just above: on a solid dark bar in Grid, and in large letters on your own background in Rows. Grid and Rows only.</td>
                    </tr>
                    <tr>
                        <td><strong class="text-gray-900 dark:text-white">Lettering of the date</strong></td>
                        <td>Appears for Rows with the date above the flyer. <strong>Plain</strong> is a clear bold face. <strong>Poster</strong> is heavy, narrow and a little worn, like a printed event board; it is for Latin and Hebrew letters, and other scripts stay plain.</td>
                    </tr>
                    <tr>
                        <td><strong class="text-gray-900 dark:text-white">Color of the date</strong></td>
                        <td>Any color, from the picker or typed as <code class="doc-inline-code">#d6a326</code>. <strong>Automatic</strong> keeps the layout's own. Where the color would be hard to read on what is behind it, a light or dark shade is put there, only as strong as it needs to be. In List it colors the line with the date and time.</td>
                    </tr>
                    <tr>
                        <td><strong class="text-gray-900 dark:text-white">Text instead of the date</strong></td>
                        <td>Appears once a date strip is chosen. Replaces the date in that strip with your own short wording, for example <code class="doc-inline-code">{date_dmy} | {time}</code>. The variables under the field can be pressed in. Leave it empty for the date on its own.</td>
                    </tr>
                    <tr>
                        <td><strong class="text-gray-900 dark:text-white">QR code on each flyer</strong></td>
                        <td>On to begin with, in every layout. Scanning a flyer's code opens that event's page. Turn it off to leave the artwork uncovered.</td>
                    </tr>
                    <tr>
                        <td><strong class="text-gray-900 dark:text-white">Number each flyer</strong></td>
                        <td>Puts a numbered badge on each flyer. Use <code class="doc-inline-code">{number}</code> in the caption's wording so the list matches the badges. It also limits the caption to the events that have a flyer, so the numbering cannot drift. List draws no badge, but the caption is limited in the same way and <code class="doc-inline-code">{number}</code> still works.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <!-- Text Template -->
    <section id="text-template" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
            </svg>
            Text Template
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The <strong>Caption</strong> row controls the caption that goes with the image. The template defines how one event is written, and it is repeated once per event, with a blank line between entries.
        </p>

        <x-doc-screenshot id="event-graphics--settings" alt="The caption settings: the wording of each event, filled with the default template, and the AI instruction under it" />

        <h3 class="doc-subheading">Default Template</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Until you save a template of your own, the <strong>How each event is written</strong> box opens filled in with this one:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>Default Template</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>*{day_name}* {date_dmy} | {time}
*{event_name}*:
{short_description}
{venue} | {city}
{url}</code></pre>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-4">The same default is used if the box is empty, and by a scheduled email sent before any template was saved. <strong>Use the default wording</strong>, under the box, puts it back. The variables you are most likely to want are buttons under the box. A template can be up to 2,000 characters.</p>

        <h3 class="doc-subheading">Example Output</h3>
        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>Generated Text</span>
            </div>
            <pre><code>*Wednesday* 15/3 | 20:00
*Summer Concert*:
Live jazz with local artists
Central Park | New York
example.com/summer-concert</code></pre>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-4">The link has no <code class="doc-inline-code">https://</code> and no event id unless you turn on <strong>Start with https://</strong> or <strong>End with the event's ID</strong>, described <a href="#text-options" class="doc-link">below</a>. An event with no short description has no third line.</p>

        <div class="doc-callout doc-callout-tip mt-6">
            <div class="doc-callout-title">Tip</div>
            <p>Stars around a word, <code class="doc-inline-code">*text*</code>, make it bold in WhatsApp, and underscores, <code class="doc-inline-code">_text_</code>, make it italic. Other apps show the stars and underscores as they are, so leave them out of a caption meant for somewhere else.</p>
        </div>

        <h3 class="doc-subheading">Showing a price before and after a coupon</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            When an event carries a coupon, <code class="doc-inline-code">{discounted_price}</code> is the price with the discount already taken off and <code class="doc-inline-code">{original_price}</code> is what it was before. Both are bare figures with no currency symbol, so you write the currency and the wording yourself. They are written the way prices are, with the currency's decimal places and a thousands separator (<code class="doc-inline-code">1,224.50</code>), which is a little different from plain <code class="doc-inline-code">{price}</code> (<code class="doc-inline-code">1234.5</code>) - worth knowing if you put the two on one line.
        </p>
        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>Template</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>*{event_name}*
{discounted_price} &#8362; ({original_price} &#8362;) with {coupon_code}</code></pre>
        </div>
        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>Generated Text</span>
            </div>
            <pre><code>*Summer Concert*
119 &#8362; (149 &#8362;) with SAVE30</code></pre>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The pair is blank together, so an event with no coupon prints neither figure. The wording and symbols you typed around them still print, though, so on such an event that line comes out as <code class="doc-inline-code">&#8362; (&#8362;) with</code> and nothing else. Use this shape on a schedule where every event carries a coupon.
        </p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Both figures are also blank on any event that sells tickets or takes RSVPs through the platform. The coupon is a pointer at an outside ticket link, and nothing here redeems it, so quoting a discounted price on an event we take the money for would advertise a total the checkout will not charge.
        </p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            If only some of your events run coupons, give the price and the coupon their own lines. A line is dropped only once nothing but spaces and punctuation is left on it, which is exactly what happens to the coupon line when both of its variables come back empty:
        </p>
        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>Template</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>{price} &#8362;
{coupon_code} {coupon_discount}</code></pre>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            One catch: a currency symbol, or any word you type yourself, is not punctuation, so it survives on its own. On a free event, where <code class="doc-inline-code">{price}</code> is blank, that first line still prints a lone <code class="doc-inline-code">&#8362;</code>. If your schedule mixes free and paid events, put the symbol on a line that always has something else on it. The text on the date strip is stricter still: it never drops a line, so anything you type there prints even when every variable on it came back empty.
        </p>

        <h3 class="doc-subheading">Blank values clean themselves up</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            You do not need a separate template for events that have no venue or no price. If a variable comes back empty, a stranded <code class="doc-inline-code">|</code> separator around it is removed, and a line left with nothing but punctuation is dropped from that event's entry.
        </p>

        <h3 id="text-options" class="doc-subheading">The rest of the Caption row</h3>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Setting</th>
                        <th>What it does</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><strong class="text-gray-900 dark:text-white">Include every upcoming event</strong></td>
                        <td>Lists every upcoming event in the caption, not only the ones shown on the image. Switched off while Number each flyer is on, so the numbering keeps matching the badges.</td>
                    </tr>
                    <tr>
                        <td><strong class="text-gray-900 dark:text-white">In English</strong></td>
                        <td>Produces the caption, and the dates and details on the image, in English instead of the schedule language. Shown only for a non-English schedule whose translation target is English.</td>
                    </tr>
                    <tr>
                        <td><strong class="text-gray-900 dark:text-white">Start with https://</strong></td>
                        <td>Keeps the <code class="doc-inline-code">https://</code> prefix on <code class="doc-inline-code">{url}</code>. Off by default, which is shorter and still auto-links in most apps.</td>
                    </tr>
                    <tr>
                        <td><strong class="text-gray-900 dark:text-white">End with the event's ID</strong></td>
                        <td>Keeps the event id in <code class="doc-inline-code">{url}</code> and, for a recurring event, its date, so the link opens that exact one. Off by default, which produces the clean slug-only link.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">The same words on your schedule's list</div>
            <p>Your schedule's list can word each event the way this caption does, so the website says what you post. Choose <strong>Same as the Events graphic caption</strong> under <a href="{{ route('marketing.docs.schedule_styling') }}#list-wording" class="doc-link">Event list wording</a> in the Events row of the schedule's Style section, or write a wording for the list alone there. While the list follows the caption, the Caption row says so and a save here changes the list too.</p>
        </div>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">An invitation at the end</div>
            <p>If your schedule accepts <a href="{{ route('marketing.docs.managing_schedules') }}#requests" class="doc-link">event requests</a>, the text opens with one short line, "Add your event:" followed by the link to your request page. Turn off event requests on the schedule to remove it.</p>
        </div>
    </section>

    <!-- Quick Reference -->
    <section id="quick-reference" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 13.5l10.5-11.25L12 10.5h8.25L9.75 21.75 12 13.5H3.75z" />
            </svg>
            Quick Reference
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Most templates only need these essential variables. Copy the ones you need:
        </p>

        <div class="grid md:grid-cols-2 gap-4 mb-6">
            <div class="doc-field">
                <h3 class="font-semibold text-gray-900 dark:text-white mb-3">Event Basics</h3>
                <div class="space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><code class="doc-inline-code">{event_name}</code> <span class="text-gray-600 dark:text-gray-400">Event name</span></div>
                    <div class="flex justify-between gap-3"><code class="doc-inline-code">{short_description}</code> <span class="text-gray-600 dark:text-gray-400">Short description</span></div>
                    <div class="flex justify-between gap-3"><code class="doc-inline-code">{url}</code> <span class="text-gray-600 dark:text-gray-400">Event link</span></div>
                    <div class="flex justify-between gap-3"><code class="doc-inline-code">{description}</code> <span class="text-gray-600 dark:text-gray-400">Full description</span></div>
                </div>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-3">Date &amp; Time</h4>
                <div class="space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><code class="doc-inline-code">{day_name}</code> <span class="text-gray-600 dark:text-gray-400">Wednesday</span></div>
                    <div class="flex justify-between gap-3"><code class="doc-inline-code">{date_dmy}</code> <span class="text-gray-600 dark:text-gray-400">15/3</span></div>
                    <div class="flex justify-between gap-3"><code class="doc-inline-code">{time}</code> <span class="text-gray-600 dark:text-gray-400">20:00</span></div>
                </div>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-3">Location</h4>
                <div class="space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><code class="doc-inline-code">{venue}</code> <span class="text-gray-600 dark:text-gray-400">Venue name</span></div>
                    <div class="flex justify-between gap-3"><code class="doc-inline-code">{city}</code> <span class="text-gray-600 dark:text-gray-400">City</span></div>
                    <div class="flex justify-between gap-3"><code class="doc-inline-code">{address}</code> <span class="text-gray-600 dark:text-gray-400">Street</span></div>
                </div>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-3">Tickets</h4>
                <div class="space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><code class="doc-inline-code">{price}</code> <span class="text-gray-600 dark:text-gray-400">10, 60 - 80, From 60, or blank if free</span></div>
                    <div class="flex justify-between gap-3"><code class="doc-inline-code">{currency}</code> <span class="text-gray-600 dark:text-gray-400">USD</span></div>
                    <div class="flex justify-between gap-3"><code class="doc-inline-code">{coupon_code}</code> <span class="text-gray-600 dark:text-gray-400">SAVE20</span></div>
                    <div class="flex justify-between gap-3"><code class="doc-inline-code">{coupon_discount}</code> <span class="text-gray-600 dark:text-gray-400">15%</span></div>
                    <div class="flex justify-between gap-3"><code class="doc-inline-code">{discounted_price}</code> <span class="text-gray-600 dark:text-gray-400">119</span></div>
                    <div class="flex justify-between gap-3"><code class="doc-inline-code">{original_price}</code> <span class="text-gray-600 dark:text-gray-400">149</span></div>
                </div>
            </div>
        </div>

        <p class="text-gray-600 dark:text-gray-400 text-sm">See <a href="#variables" class="doc-link">All Variables</a> below for the complete list including date formats, end times, and more.</p>
    </section>

    <!-- Variables -->
    <section id="variables" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M17.25 6.75L22.5 12l-5.25 5.25m-10.5 0L1.5 12l5.25-5.25m7.5-3l-4.5 16.5" />
            </svg>
            All Template Variables
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Use these variables in your template. They are replaced with the actual event data when the text is generated. An unknown variable is left in place, so a typo shows up as itself rather than disappearing.
        </p>

        <h3 class="doc-subheading">Date &amp; Time</h3>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Variable</th>
                        <th>Description</th>
                        <th>Example</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><code class="doc-inline-code">{day_name}</code></td>
                        <td>Full day name (translated)</td>
                        <td>Wednesday</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">{day_short}</code></td>
                        <td>Short day name (translated)</td>
                        <td>Wed</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">{date_dmy}</code></td>
                        <td>Day/month format (a two-digit year is added when the event is not in the current year)</td>
                        <td>15/3</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">{date_mdy}</code></td>
                        <td>Month/day format (a two-digit year is added when the event is not in the current year)</td>
                        <td>3/15</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">{date_full_dmy}</code></td>
                        <td>Full date (day/month/year)</td>
                        <td>15/03/2025</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">{date_full_mdy}</code></td>
                        <td>Full date (month/day/year)</td>
                        <td>03/15/2025</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">{month}</code></td>
                        <td>Month number</td>
                        <td>3</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">{month_pad}</code></td>
                        <td>Month number (zero-padded)</td>
                        <td>03</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">{month_name}</code></td>
                        <td>Full month name (translated)</td>
                        <td>March</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">{month_short}</code></td>
                        <td>Short month name (translated)</td>
                        <td>Mar</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">{day}</code></td>
                        <td>Day of month</td>
                        <td>15</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">{day_pad}</code></td>
                        <td>Day of month (zero-padded)</td>
                        <td>05</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">{year}</code></td>
                        <td>Year</td>
                        <td>2025</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">{time}</code></td>
                        <td>Start time (uses schedule's 24h setting)</td>
                        <td>20:00 or 8:00 PM</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">{end_time}</code></td>
                        <td>End time (uses schedule's 24h setting). An event with no duration set is treated as two hours long.</td>
                        <td>22:00 or 10:00 PM</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">{duration}</code></td>
                        <td>Duration in hours</td>
                        <td>2</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-6">
            Dates and times are rendered in the schedule's timezone, so the image and the text always agree.
        </p>

        <h3 class="doc-subheading">Event Information</h3>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Variable</th>
                        <th>Description</th>
                        <th>Example</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><code class="doc-inline-code">{number}</code></td>
                        <td>1-based position in the list, matching the badge on the flyer when <strong>Number each flyer</strong> is on. Specific to the Events graphic caption; it has no value in calendar description templates.</td>
                        <td>1</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">{event_name}</code></td>
                        <td>Event name</td>
                        <td>Summer Concert</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">{short_description}</code></td>
                        <td>Short description</td>
                        <td>Live jazz with local artists</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">{description}</code></td>
                        <td>Full description, converted to plain text (no markdown or HTML markup)</td>
                        <td>Join us for a night of music...</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">{url}</code></td>
                        <td>Event URL, formatted by the <a href="#text-options" class="doc-link">Start with https:// and End with the event's ID</a> switches</td>
                        <td>example.com/summer-concert</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <h3 class="doc-subheading">Venue Information</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            All five are blank when the event has no venue.
        </p>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Variable</th>
                        <th>Description</th>
                        <th>Example</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><code class="doc-inline-code">{venue}</code></td>
                        <td>Venue name (in English when <strong>In English</strong> is on)</td>
                        <td>Central Park</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">{city}</code></td>
                        <td>City</td>
                        <td>New York</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">{address}</code></td>
                        <td>Street address</td>
                        <td>123 Main St</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">{state}</code></td>
                        <td>State/Province</td>
                        <td>NY</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">{country}</code></td>
                        <td>The venue's two-letter country code, in capitals</td>
                        <td>US</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <h3 class="doc-subheading"><a href="{{ route('marketing.docs.tickets') }}" class="doc-link">Ticket</a> Information</h3>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Variable</th>
                        <th>Description</th>
                        <th>Example</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><code class="doc-inline-code">{currency}</code></td>
                        <td>Currency code</td>
                        <td>USD</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">{price}</code></td>
                        <td>Lowest ticket price. Blank when every ticket is free, when the event has no price, and when the event has no tickets at all, so a free event drops the line rather than printing a zero. A price range typed under <a href="{{ route('marketing.docs.tickets') }}#external" class="doc-link">Tickets elsewhere</a> gives both ends, lowest first, and a starting price reads "From 60".</td>
                        <td>10, 60 - 80 or From 60</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">{coupon_code}</code></td>
                        <td>Event coupon code</td>
                        <td>SAVE20</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">{coupon_discount}</code></td>
                        <td>What the coupon is worth. A percentage renders as <code class="doc-inline-code">15%</code>; a fixed discount renders as an amount in the event's currency. Blank when no discount is set, so the line drops rather than printing a zero.</td>
                        <td>15%</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">{discounted_price}</code></td>
                        <td>The price with the coupon already taken off, as a bare figure with no currency symbol so you can word the line yourself. Blank when the event has no discount or no price, and on any event that sells tickets or takes RSVPs through the platform.</td>
                        <td>119</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">{original_price}</code></td>
                        <td>The price before the discount, for showing what the coupon saves. The same price as <code class="doc-inline-code">{price}</code>, written to the currency's own decimal places and with a thousands separator, but blank unless a discount actually applies, so a before-and-after pair appears together or not at all.</td>
                        <td>149</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <h3 class="doc-subheading">Custom Fields <x-doc-badge plan="pro" /></h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            If you have defined <a href="{{ route('marketing.docs.creating_schedules') }}#customize-custom-fields" class="doc-link">Event Custom Fields</a> in your schedule settings, you can include their values in graphics using numbered variables.
        </p>

        @if (!empty($customFieldsData))
            {{-- Dynamic: Show user's actual custom fields --}}
            @foreach ($customFieldsData as $scheduleData)
                <h4 class="text-md font-medium text-gray-900 dark:text-white mb-2">{{ $scheduleData['role_name'] }}</h4>
                <div class="doc-table-wrap">
                    <table class="doc-table">
                        <thead>
                            <tr>
                                <th>Variable</th>
                                <th>Field Name</th>
                                <th>Type</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($scheduleData['fields'] as $index => $field)
                            <tr>
                                <td><code class="doc-inline-code">{custom_{{ $field['index'] ?? $loop->iteration }}}</code></td>
                                <td>{{ $field['name'] }}</td>
                                <td>{{ __('messages.type_'.($field['type'] ?? 'string')) }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endforeach
        @else
            {{-- Static: Generic documentation for logged-out users or users without custom fields --}}
            <div class="doc-table-wrap">
                <table class="doc-table">
                    <thead>
                        <tr>
                            <th>Variable</th>
                            <th>Description</th>
                            <th>Example</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><code class="doc-inline-code">{custom_1}</code></td>
                            <td>Value of the 1st custom field</td>
                            <td>John Smith</td>
                        </tr>
                        <tr>
                            <td><code class="doc-inline-code">{custom_2}</code></td>
                            <td>Value of the 2nd custom field</td>
                            <td>Room 101</td>
                        </tr>
                        <tr>
                            <td><code class="doc-inline-code">{custom_3}</code></td>
                            <td>Value of the 3rd custom field</td>
                            <td>Workshop</td>
                        </tr>
                        <tr>
                            <td colspan="3" class="text-gray-600 dark:text-gray-400 text-sm">...up to {custom_10}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        @endif

        <p class="text-gray-600 dark:text-gray-300 mb-6">Custom field variables follow the number shown beside each field in your schedule's settings. For example, if your first custom field is "Speaker Name", then <code class="doc-inline-code">{custom_1}</code> shows the speaker's name. A yes/no field prints as Yes or No. A field marked private always prints nothing, here and on the date strip, because its answers are for the schedule's team only.</p>

        <h3 id="overlay-variables" class="doc-subheading">On the date strip</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-6">The same variables work in <strong>Text instead of the date</strong> on the flyer strip, with four exceptions: <code class="doc-inline-code">{url}</code>, <code class="doc-inline-code">{number}</code>, <code class="doc-inline-code">{month_pad}</code> and <code class="doc-inline-code">{day_pad}</code> are caption-only and are left as they are there. Keep it short: it is drawn on one line across the width of a flyer.</p>

        <h3 id="localization" class="doc-subheading">Language and Direction</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Date and time variables like <code class="doc-inline-code">{day_name}</code>, <code class="doc-inline-code">{month_name}</code>, and <code class="doc-inline-code">{time}</code> are written in your schedule's language and respect its 24-hour time setting. Text for a Hebrew or Arabic schedule is also marked so it pastes right-to-left into apps like WhatsApp, while the event links stay intact.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-6">If your schedule uses a non-English language and translates into English, you can turn on <strong>In English</strong> in the Caption row to produce the caption, and the dates and event details on the graphic itself, in English instead. English translations of event and venue names are used when available, falling back to the original values.</p>
    </section>

    <div class="doc-callout doc-callout-plan">
        <div class="doc-callout-title">One flyer at a time <x-doc-badge plan="enterprise" /></div>
        <p>Event Graphics composes flyers you already have. To create a flyer for a single event, Enterprise schedules can generate one with AI from the <a href="{{ route('marketing.docs.creating_events') }}#ai-flyer" class="doc-link">event edit page</a>.</p>
    </div>

    <!-- AI Prompt -->
    <section id="ai-prompt" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.455 2.456L21.75 6l-1.036.259a3.375 3.375 0 00-2.455 2.456zM16.894 20.567L16.5 21.75l-.394-1.183a2.25 2.25 0 00-1.423-1.423L13.5 18.75l1.183-.394a2.25 2.25 0 001.423-1.423l.394-1.183.394 1.183a2.25 2.25 0 001.423 1.423l1.183.394-1.183.394a2.25 2.25 0 00-1.423 1.423z" />
            </svg>
            AI Text Prompt
        </h2>
        <div class="doc-callout doc-callout-plan">
            <div class="doc-callout-title">Enterprise feature</div>
            <p><x-doc-badge plan="enterprise" /> The <strong>Tell AI how to rewrite the caption</strong> field, at the foot of the Caption row, needs the <strong class="text-gray-900 dark:text-white">Enterprise</strong> plan. Below Enterprise it carries a lock badge and an upgrade note in place of the field. On a <a href="{{ route('marketing.docs.selfhost') }}" class="doc-link">selfhosted</a> install the plan is not the obstacle, but the instance needs its own AI key configured, and the field says so when there is none.</p>
        </div>

        <h3 class="doc-subheading">How It Works</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The prompt runs after your template, on the finished text. It rewrites the text output only: the image is never changed, and the original events are passed along as reference data so the model does not have to invent names, venues or prices. Typical uses:
        </p>
        <ul class="doc-list mb-6">
            <li>Add emojis to make posts more engaging</li>
            <li>Translate the listing to another language</li>
            <li>Adjust formatting for a specific platform</li>
            <li>Add hashtags or mentions</li>
        </ul>
        <p class="text-gray-600 dark:text-gray-300 mb-6">
            AI rewrites the caption once when the page opens: the plain caption appears first and is replaced when the rewrite finishes, with a line above it saying it was rewritten. After you change a setting or the instruction the page does not rewrite again by itself. The line says which caption you are looking at, the plain one or one made with the earlier instruction, and offers <strong>Rewrite</strong>. Your instruction is treated strictly as formatting instructions, and if it cannot be applied the plain caption is kept and the page says so. The same instruction is applied to every scheduled email described below. An instruction can be up to 2,000 characters. On eventschedule.com each schedule gets 50 AI content requests a day, an allowance this field shares with the AI details generators of the event and schedule forms; past it the page says the limit was reached and keeps the plain caption.
        </p>

        <h3 class="doc-subheading">Example Prompts</h3>
        <div class="doc-fields">
            <div class="doc-field">
                <code class="doc-inline-code">Add a calendar emoji before each date and a pin emoji before each venue</code>
            </div>
            <div class="doc-field">
                <code class="doc-inline-code">Translate to Spanish</code>
            </div>
            <div class="doc-field">
                <code class="doc-inline-code">Add relevant hashtags for Instagram</code>
            </div>
        </div>
    </section>

    <!-- Email Scheduling -->
    <section id="email-scheduling" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75" />
            </svg>
            Email Scheduling
        </h2>
        <div class="doc-callout doc-callout-plan">
            <div class="doc-callout-title">Enterprise feature</div>
            <p><x-doc-badge plan="enterprise" /> Scheduled graphic emails need the <strong class="text-gray-900 dark:text-white">Enterprise</strong> plan. The controls are in the <strong>Scheduled email</strong> row.</p>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Have the current graphic and its text emailed on a cadence, using the settings you last saved. This is an internal reminder rather than a campaign: it goes only to the addresses you type into <strong>To</strong>, never to the people following your schedule. One email goes to all of them, so each sees the others' addresses. To email your followers a designed campaign, use <a href="{{ route('marketing.docs.newsletters') }}" class="doc-link">newsletters</a> instead.
        </p>

        <h3 class="doc-subheading">Configuration Options</h3>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Option</th>
                        <th>Description</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><strong class="text-gray-900 dark:text-white">Email the image and caption on a schedule</strong></td>
                        <td>Turns the schedule on. Saving with it on and no valid address is refused, and the page marks the field. Under the switch the page says when the email last went.</td>
                    </tr>
                    <tr>
                        <td><strong class="text-gray-900 dark:text-white">How often</strong></td>
                        <td>Daily, Weekly, or Monthly</td>
                    </tr>
                    <tr>
                        <td><strong class="text-gray-900 dark:text-white">Days</strong></td>
                        <td>For Weekly: press one or more days of the week. At least one is required.</td>
                    </tr>
                    <tr>
                        <td><strong class="text-gray-900 dark:text-white">Day of the month</strong></td>
                        <td>For Monthly: the day to send on, from 1 to 28, so every month has it.</td>
                    </tr>
                    <tr>
                        <td><strong class="text-gray-900 dark:text-white">Time</strong></td>
                        <td>The hour to send, in your schedule's timezone and written the way your schedule writes its own times. Delivery is at or shortly after that hour, and each day or month gets at most one send.</td>
                    </tr>
                    <tr>
                        <td><strong class="text-gray-900 dark:text-white">To</strong></td>
                        <td>A comma-separated list of email addresses. Everyone on the list receives the same email, addressed to all of them.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <h3 class="doc-subheading">Send it now</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            <strong>Send it now</strong> sends the real thing immediately, to everyone in <strong>To</strong>. The email is built from the saved settings, so while something is unsaved the button reads <strong>Save and send it now</strong> and does both. Use it to check the result before you leave the schedule running.
        </p>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Nothing to send</div>
            <p>If no upcoming event has a flyer image when the send is due, no email goes out, and the schedule tries again at the next cadence. Send it now reports the same thing instead of sending an empty graphic, and the line under the switch in the Scheduled email row says a send is skipped in that case.</p>
        </div>
    </section>

    <section id="public-link" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.688a4.5 4.5 0 011.242 7.244l-4.5 4.5a4.5 4.5 0 01-6.364-6.364l1.757-1.757m13.35-.622l1.757-1.757a4.5 4.5 0 00-6.364-6.364l-4.5 4.5a4.5 4.5 0 001.242 7.244" />
            </svg>
            Public Link
        </h2>
        <div class="doc-callout doc-callout-plan">
            <div class="doc-callout-title">Enterprise feature</div>
            <p><x-doc-badge plan="enterprise" /> The public link needs the <strong class="text-gray-900 dark:text-white">Enterprise</strong> plan. The control is in the <strong>Public link</strong> row.</p>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Keep the current graphic at an address that does not change, so a screen at your venue, a page on your website or anything else that shows a picture from an address always has your upcoming events. Switch on <strong>Keep the image at a public address</strong>, save, and the row shows the address with a <strong>Copy</strong> button.
        </p>
        <ul class="doc-list mb-4">
            <li>The image at the address is drawn from the settings you last saved. It is redrawn every hour, so an event that has passed leaves it and a new one joins it, and again each time you save or change the header image.</li>
            <li>Anyone who has the address can see the image. The address is a long random one that does not name your schedule, and the image shows only what the graphic on this page shows.</li>
            <li>Switching the link off and saving removes the image from its address; a screen that already has a copy may show it for up to five more minutes. Switching it on again gives a new address, so the old one stays closed. The bar at the foot of the page says so before you save.</li>
            <li>The image needs at least one upcoming event with a flyer. Until there is one, a new address has no image and the row says so; once there has been one, the last image stays in place while there is nothing new to draw.</li>
        </ul>
        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Showing it on a screen</div>
            <p>The address answers with a PNG image. A browser or a signage player keeps a copy for up to five minutes, so set the screen to load the address again from time to time (most players call this a refresh interval) and it will pick up each hour's image.</p>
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
            <li><a href="{{ route('marketing.docs.sharing') }}" class="doc-link">Sharing Your Schedule</a> - More ways to share your events</li>
            <li><a href="{{ route('marketing.docs.creating_events') }}" class="doc-link">Creating Events</a> - Add events and upload the flyers this page composes</li>
            <li><a href="{{ route('marketing.docs.schedule_styling') }}" class="doc-link">Schedule Styling</a> - The colors the graphic inherits</li>
            <li><a href="{{ route('marketing.docs.analytics') }}" class="doc-link">Analytics</a> - Track views and engagement from shared graphics</li>
            <li><a href="{{ route('marketing.docs.newsletters') }}" class="doc-link">Newsletters</a> - Send designed email campaigns to your audience</li>
        </ul>
    </section>


</x-docs-page>
