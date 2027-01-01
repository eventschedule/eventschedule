<x-docs-page
    key="selfhost/email"
    title="Email Setup for a Selfhosted Install - Event Schedule"
    description="Set up email for a selfhosted Event Schedule from its admin pages or in .env, and see which emails it sends on its own, from ticket confirmations to on-sale alerts."
    lede="Configure email delivery so your Event Schedule install can send ticket confirmations, newsletters, subscriber digests, on-sale alerts, account emails and owner notifications."
    article-description="Configure email sending for your selfhosted Event Schedule instance. Set up SMTP, Amazon SES or another mail driver, and see which emails go out automatically and what each one needs."
>
    <x-slot:toc>
        <x-doc-nav-link href="#overview">Overview</x-doc-nav-link>
        <x-doc-nav-link href="#what-is-sent">What Is Sent Automatically</x-doc-nav-link>
        <x-doc-nav-link href="#admin-page">From the Admin Pages</x-doc-nav-link>
        <x-doc-nav-link href="#smtp">SMTP in .env</x-doc-nav-link>
        <x-doc-nav-link href="#drivers">Other Mail Drivers</x-doc-nav-link>
        <x-doc-nav-link href="#sender">Sender Configuration</x-doc-nav-link>
        <x-doc-nav-link href="#testing">Testing</x-doc-nav-link>
        <x-doc-nav-link href="#troubleshooting">Troubleshooting</x-doc-nav-link>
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
        <p class="text-gray-600 dark:text-gray-300 mb-6">Mail is set up once for the whole install: on the <a href="#admin-page" class="doc-link">Email page</a> of the admin pages, which is the easy way, or in your <code class="doc-inline-code">.env</code> file. Every schedule on the instance sends through that one mail transport. Without a working mail configuration these features do nothing:</p>

        <div class="doc-fields doc-fields--2">
            <div class="doc-field">
                <h3 class="font-semibold text-gray-900 dark:text-white mb-2">Ticket and booking confirmations</h3>
                <p class="text-gray-600 dark:text-gray-400 text-sm">The confirmation a buyer receives after checkout, with the ticket details and QR code, plus appointment confirmations, reminders and reschedule notices, and gift card deliveries.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Newsletters</h4>
                <p class="text-gray-600 dark:text-gray-400 text-sm">Newsletters a schedule owner writes and sends, plus the automatic new-event digest that goes to confirmed email subscribers when a schedule publishes events. Both leave through this transport, so an install with no mail settings sends neither.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Guest notifications</h4>
                <p class="text-gray-600 dark:text-gray-400 text-sm">Reminders to ticket holders and registered guests before an event, waitlist openings when a spot frees up, the emails to an event's interest list, change and cancellation notices to ticket buyers, the confirmation link a visitor gets after using a schedule's sign-up panel, post-event feedback requests, and carpool messages between attendees. See <a href="#what-is-sent" class="doc-link">What Is Sent Automatically</a>.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Account and owner emails</h4>
                <p class="text-gray-600 dark:text-gray-400 text-sm">Password resets, email verification for accounts and for a schedule's contact address, team member invitations, the email an owner gets when an event request arrives and the daily summary of those still waiting, opt-in alerts when a ticket sells, and the scheduled event graphic emails an owner sends to their own recipient list.</p>
            </div>
        </div>

        <div class="doc-callout doc-callout-warning">
            <div class="doc-callout-title">The default is not a real mail transport</div>
            <p>Out of the box <code class="doc-inline-code">MAIL_MAILER=log</code>, and Event Schedule treats <code class="doc-inline-code">log</code> and <code class="doc-inline-code">array</code> as "no mail transport": nothing is delivered. Set email up before you take a single booking.</p>
        </div>

        <h3 id="no-transport" class="doc-subheading">What happens with no mail transport</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">While <code class="doc-inline-code">MAIL_MAILER</code> is <code class="doc-inline-code">log</code> or <code class="doc-inline-code">array</code> and nothing is set up under <strong class="text-gray-900 dark:text-white">Admin &gt; System &gt; Email</strong>, an email goes one of two ways:</p>

        <div class="doc-fields doc-fields--2">
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Skipped, with nothing logged</h4>
                <p class="text-gray-600 dark:text-gray-400 text-sm">Ticket and pass confirmations, ticket reminders, appointment emails, gift card emails, sale alerts, feedback requests, carpool messages, installment notices, poll suggestion notices, change and cancellation notices to ticket buyers, the new-event digest and the interest list's on-sale and reminder emails.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Written to the log instead of sent</h4>
                <p class="text-gray-600 dark:text-gray-400 text-sm">Mail that is not gated this way ends up in <code class="doc-inline-code">storage/logs/laravel.log</code>: password reset links, waitlist openings, verification emails, scheduled event graphic emails and the interest list's cancellation and change notices, among others.</p>
            </div>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Pages that would otherwise say "check your email" know this and say so:</p>
        <ul class="doc-list">
            <li><strong class="text-gray-900 dark:text-white">Sign-up boxes are not shown.</strong> Visitors see neither the email sign-up on a schedule's pages nor the <strong class="text-gray-900 dark:text-white">Tell me when tickets go on sale</strong> card, and the embedded form says that sign-ups are not open.</li>
            <li><strong class="text-gray-900 dark:text-white">Newsletters cannot be sent or scheduled.</strong> They stay drafts, and the page says why. One that was scheduled before mail was switched off goes back to being a draft.</li>
            <li><strong class="text-gray-900 dark:text-white">A new team member is added without an email.</strong> Where the invitation made their account, the <strong class="text-gray-900 dark:text-white">Team</strong> tab gives you a link to pass on, which lets them choose a password once, within 60 minutes. Somebody who already has an account signs in with it.</li>
            <li><strong class="text-gray-900 dark:text-white">A forgotten password is set on the server.</strong> See <a href="{{ route('marketing.docs.selfhost.installation') }}#locked-out" class="doc-link">Locked out</a>.</li>
        </ul>

        <h3 id="hosted-differences" class="doc-subheading">What differs from the hosted service</h3>
        <ul class="doc-list">
            <li><strong class="text-gray-900 dark:text-white">No plan gate.</strong> A selfhosted install resolves to the Enterprise feature set, so no email feature here is held back by a plan.</li>
            <li><strong class="text-gray-900 dark:text-white">No per-schedule sender.</strong> The <strong class="text-gray-900 dark:text-white">Email Settings</strong> row, on the <strong class="text-gray-900 dark:text-white">Integrations</strong> tab of the schedule form, is drawn only in hosted mode. Every schedule on your install sends through the transport you configure below. See <a href="#sender" class="doc-link">Sender Configuration</a>.</li>
            <li><strong class="text-gray-900 dark:text-white">No newsletter allowance.</strong> The monthly allowance of the hosted service, which counts individual recipients rather than newsletters, does not apply. Your schedules send unlimited newsletters to unlimited recipients.</li>
            <li><strong class="text-gray-900 dark:text-white">No platform mail.</strong> Onboarding and activation nudges, the weekly owner digest, plan renewal reminders and referral credit notices belong to the hosted service. Their scheduled tasks do nothing while <code class="doc-inline-code">IS_HOSTED=false</code>.</li>
        </ul>
    </section>

    <!-- What Is Sent Automatically -->
    <section id="what-is-sent" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            What Is Sent Automatically
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-6">Most mail answers something a person just did, such as a purchase, a booking or a password reset. The emails below go out on a timer or on someone else's action instead, so they are the ones an operator gets asked about. Every one of them needs a real mail transport; the table says what else each needs.</p>

        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Email</th>
                        <th>Who gets it</th>
                        <th>When it goes out, and what it needs</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>New-event digest</td>
                        <td>A schedule's confirmed email subscribers</td>
                        <td>Checked every hour. While <strong class="text-gray-900 dark:text-white">Email subscribers about new events</strong> is on (the default), the schedule sends one digest of the public events it has created since the last one, at most one every 72 hours. Events another schedule lists on it are not included. See <a href="{{ route('marketing.docs.newsletters') }}#email-subscribers" class="doc-link">Email subscribers</a>.</td>
                    </tr>
                    <tr>
                        <td>Ticket reminder</td>
                        <td>Everyone with a paid ticket, a free ticket or a registration for an event</td>
                        <td>Checked every hour. One email before each date they hold a ticket for, a day before unless the schedule chose 3 hours, 2 days or 3 days, or turned it off (Schedule settings &gt; Tickets &gt; Reminders; on for every schedule until its owner changes it). A day-based reminder that would arrive between 10 PM and 8 AM in the schedule's timezone goes at 8 PM the evening before. Not sent to imported attendees, season pass holders, or a ticket bought after the reminder was due. <code class="doc-inline-code">TICKET_REMINDERS=false</code> stops them for the whole install. See <a href="{{ route('marketing.docs.creating_schedules') }}#ticket-reminders" class="doc-link">Reminders</a>.</td>
                    </tr>
                    <tr>
                        <td>Tickets on sale, and a reminder</td>
                        <td>People who used <strong class="text-gray-900 dark:text-white">Tell me when tickets go on sale</strong> on an event page, the &ldquo;Notify me&rdquo; card a schedule can switch on</td>
                        <td>Checked every hour. One email when tickets for that date go on sale, and a reminder 48 hours before it starts. Each date of a recurring event is separate. See <a href="{{ route('marketing.docs.tickets') }}#interest-list" class="doc-link">Interest list</a>.</td>
                    </tr>
                    <tr>
                        <td>Cancellation or change notice to the interest list</td>
                        <td>The same people</td>
                        <td>Sent when the organizer cancels the event. A new date or time (one-off events only), venue or online link reaches them only when the organizer chooses to notify in the prompt that appears on save.</td>
                    </tr>
                    <tr>
                        <td>Change or cancellation notice to ticket buyers</td>
                        <td>Buyers and registered attendees</td>
                        <td>Sent through your install's mailer, on the same terms as the interest list: when the organizer cancels the event, and for a new date or time (one-off events only), venue or online link only when they choose to notify in the prompt that appears on save. There is no per-schedule SMTP to set up first.</td>
                    </tr>
                    <tr>
                        <td>Sign-up confirmation</td>
                        <td>Anyone who gives their email address in a schedule's sign-up panel</td>
                        <td>Sent when they sign up. Clicking the link confirms the subscription. With <code class="doc-inline-code">ALLOW_REGISTRATION=true</code> it also sets up a passwordless account that follows the schedule; with registration closed, the default on a selfhosted install, the address is confirmed and nothing more.</td>
                    </tr>
                    <tr>
                        <td>Waitlist opening</td>
                        <td>The person who has waited longest on a sold-out event's waitlist</td>
                        <td>Sent when a place comes back, for example when a sale is cancelled, refunded or expires. They have 24 hours to buy. An hourly task then closes the offer and makes it to the next person. See <a href="{{ route('marketing.docs.tickets') }}#waitlist" class="doc-link">Waitlist</a>.</td>
                    </tr>
                    <tr>
                        <td>Appointment reminder</td>
                        <td>The guest of a confirmed appointment booking</td>
                        <td>Checked every hour. One reminder for each booking that starts within the next 24 hours. A booking still waiting for approval, or for an online payment, gets none.</td>
                    </tr>
                    <tr>
                        <td>Feedback request</td>
                        <td>Buyers and registered attendees</td>
                        <td>Checked every hour, while <strong class="text-gray-900 dark:text-white">Post-event feedback</strong> is on for the schedule or the event. One request per order, sent once the delay the schedule chose has passed since the event ended (24 hours unless changed), and never more than 30 days after it. Pass purchases get none. See <a href="{{ route('marketing.docs.tickets') }}#feedback" class="doc-link">Feedback</a>.</td>
                    </tr>
                    <tr>
                        <td>Carpool reminder</td>
                        <td>A rider with an approved seat, and the driver</td>
                        <td>Checked every hour. One reminder in the 24 hours before the event starts, or before it ends for a ride home. Anyone who has unsubscribed from email gets none.</td>
                    </tr>
                    <tr>
                        <td>Installment notices</td>
                        <td>A buyer paying for tickets in installments</td>
                        <td>Checked every hour. A heads-up two days before each charge, a notice when a charge fails, needs the buyer to authenticate or leaves the plan on hold, and a final notice a week before the event to anyone who still owes a balance. See <a href="{{ route('marketing.docs.tickets') }}#installments" class="doc-link">Installments</a>.</td>
                    </tr>
                    <tr>
                        <td>Daily notice of what is waiting</td>
                        <td>Team members who switched the notification on, and the schedule's shared notification address</td>
                        <td>Once a day, at 12:00 in the app's timezone. A schedule that requires approval is told about each event request that no earlier email has named, with its details. The same run reports new poll suggestions, and tells an event's creator about audience comments, photos and videos waiting for review.</td>
                    </tr>
                    <tr>
                        <td>Feed emails</td>
                        <td>Owners and admins who have <strong class="text-gray-900 dark:text-white">Feeds</strong> switched on, and the schedule's shared notification address</td>
                        <td>Checked every minute, as each <a href="{{ route('marketing.docs.managing_schedules') }}#feeds" class="doc-link">feed</a> is read. Three kinds: drafts waiting for review, an event that needs a decision, and a feed that has not been read for three days (and once more when it is paused after two weeks). At most one of each kind a day per schedule, except a decision about an event within three days, which is sent at once. An email that could not be sent is tried again at the feed's next read.</td>
                    </tr>
                    <tr>
                        <td>Scheduled event graphic</td>
                        <td>The addresses listed under <strong class="text-gray-900 dark:text-white">Send To</strong> in the schedule's graphic email settings</td>
                        <td>Checked every hour. Sent daily, weekly or monthly, at the hour the owner chose in the schedule's timezone, at most once per period. See <a href="{{ route('marketing.docs.event_graphics') }}#email-scheduling" class="doc-link">Email scheduling</a>.</td>
                    </tr>
                    <tr>
                        <td>Invitation to claim a page</td>
                        <td>A performer or venue an organizer named who is not on the install</td>
                        <td>Sent on the hosted service only. A selfhosted install creates the page but never emails an invitation to claim it.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4 mt-6">Every row that is checked on the hour or once a day is a scheduled task, so it needs the <code class="doc-inline-code">schedule:run</code> cron entry from the <a href="{{ route('marketing.docs.selfhost.installation') }}#cron" class="doc-link">installation guide</a> even when <code class="doc-inline-code">QUEUE_CONNECTION=sync</code>. Six optional variables change the timing and the size of the digest and the interest list's emails:</p>

        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Variable</th>
                        <th>Default</th>
                        <th>What it sets</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><code class="doc-inline-code">AUDIENCE_ANNOUNCEMENT_MIN_HOURS</code></td>
                        <td><code class="doc-inline-code">72</code></td>
                        <td>The least time between two digests from one schedule. The sign-up confirmation promises "At most one email every few days", so keep it at a few days.</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">AUDIENCE_ANNOUNCEMENT_BATCH</code></td>
                        <td><code class="doc-inline-code">100</code></td>
                        <td>The most schedules one hourly run handles. The rest wait for the next run.</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">AUDIENCE_ANNOUNCEMENT_RECIPIENT_BATCH</code></td>
                        <td><code class="doc-inline-code">2000</code></td>
                        <td>The most digest emails one hourly run queues. Schedules past that point go out on the next run.</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">EVENT_INTEREST_REMINDER_HOURS</code></td>
                        <td><code class="doc-inline-code">48</code></td>
                        <td>How many hours before a date the interest list's reminder goes out.</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">EVENT_INTEREST_RECIPIENT_BATCH</code></td>
                        <td><code class="doc-inline-code">2000</code></td>
                        <td>The most interest-list emails one hourly run queues. The rest go out on the next run.</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">TICKET_REMINDER_RECIPIENT_BATCH</code></td>
                        <td><code class="doc-inline-code">2000</code></td>
                        <td>The most ticket reminders one hourly run queues. The rest go out on the next run.</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">TICKET_REMINDERS</code></td>
                        <td><code class="doc-inline-code">true</code></td>
                        <td>Set to <code class="doc-inline-code">false</code> to stop every ticket reminder on the install, whatever each schedule chose.</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">EVENT_INTEREST_TICKETS_MAX_AGE_DAYS</code></td>
                        <td><code class="doc-inline-code">180</code></td>
                        <td>How many days a request to hear when tickets go on sale keeps waiting. After that the on-sale email is no longer sent for it.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <!-- From the Admin Pages -->
    <section id="admin-page" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75" />
            </svg>
            From the Admin Pages
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-6">Open <strong class="text-gray-900 dark:text-white">Admin &gt; System &gt; Email</strong>. It needs no file on the server and no restart, and works the same on a Docker install. If there is no Email page there, your version is from before it: set email up in <code class="doc-inline-code">.env</code>, as below.</p>

        <ol class="doc-list doc-list-numbered mb-6">
            <li><strong class="text-gray-900 dark:text-white">Choose what sends your email.</strong> An email account you have (Gmail, iCloud Mail, Yahoo or Fastmail), a service that sends email for websites (Amazon SES, Brevo, Mailgun, Mailjet, Postmark, Resend, SendGrid or SMTP2GO), or <strong class="text-gray-900 dark:text-white">Another mail server</strong>. The server and the port of a known one are filled in for you, under <strong class="text-gray-900 dark:text-white">Server details</strong>.</li>
            <li><strong class="text-gray-900 dark:text-white">Type what it asks for.</strong> An email account wants an app password, which is not the one you sign in with. The page says what each one needs and links to where you make it.</li>
            <li><strong class="text-gray-900 dark:text-white">Press Send a test and save.</strong> A test email goes to your own account's address. The settings are saved once the mail server has accepted it, and used from then on.</li>
        </ol>

        <p class="text-gray-600 dark:text-gray-300 mb-4">If the test does not go through, the page says what was wrong, such as a password that was not accepted, a port that does not answer or a sender address your provider has not confirmed. Nothing is saved then, and settings that were already in use stay in use.</p>
        <ul class="doc-list">
            <li><strong class="text-gray-900 dark:text-white">Your .env file comes first.</strong> While <code class="doc-inline-code">MAIL_MAILER</code> there is anything but <code class="doc-inline-code">log</code> or <code class="doc-inline-code">array</code>, those settings are used and the page only shows them and sends a test. To set email up on the page instead, take <code class="doc-inline-code">MAIL_MAILER</code> out of the file.</li>
            <li><strong class="text-gray-900 dark:text-white">The password is stored encrypted</strong> with your install's <code class="doc-inline-code">APP_KEY</code> and is never shown again. It was typed for one server, so changing the server, the port, the encryption or the user name asks for it again. If <code class="doc-inline-code">APP_KEY</code> changes, it can no longer be read, and the page asks you to type it once more.</li>
            <li><strong class="text-gray-900 dark:text-white">Send me a test</strong> tries the settings in use at any time. <strong class="text-gray-900 dark:text-white">Stop using it</strong> deletes them.</li>
            <li><strong class="text-gray-900 dark:text-white">Microsoft 365</strong> goes under <strong class="text-gray-900 dark:text-white">Another mail server</strong>, with the values in the <a href="#smtp" class="doc-link">list below</a>.</li>
        </ul>
    </section>

    <!-- SMTP Setup -->
    <section id="smtp" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.24-.438.613-.431.992a6.759 6.759 0 010 .255c-.007.378.138.75.43.99l1.005.828c.424.35.534.954.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.57 6.57 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.28c-.09.543-.56.941-1.11.941h-2.594c-.55 0-1.02-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613.43-.992a6.932 6.932 0 010-.255c.007-.378-.138-.75-.43-.99l-1.004-.828a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.087.22-.128.332-.183.582-.495.644-.869l.214-1.281z" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
            </svg>
            SMTP in .env
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-6">Prefer a file to the <a href="#admin-page" class="doc-link">Email page</a>, or set servers up by script? Put the same settings in <code class="doc-inline-code">.env</code>. SMTP is the recommended setup for a selfhosted install: it works with every provider and needs no extra packages. You can point it at your hosting provider's mail server, a mailbox at Gmail or Microsoft 365, or a transactional email service such as Amazon SES, Mailgun or Postmark.</p>

        <h3 class="doc-subheading">Configure it in four steps</h3>
        <ol class="doc-list doc-list-numbered mb-6">
            <li><strong class="text-gray-900 dark:text-white">Get SMTP credentials from your provider.</strong> A host name, a port, a username and a password. Transactional services issue SMTP credentials that are separate from their API keys.</li>
            <li><strong class="text-gray-900 dark:text-white">Add the variables to <code class="doc-inline-code">.env</code>.</strong> Use the block below as a starting point and replace every value.</li>
            <li><strong class="text-gray-900 dark:text-white">Clear the config cache.</strong> Run <code class="doc-inline-code">php artisan config:clear</code>, otherwise the old values keep being used.</li>
            <li><strong class="text-gray-900 dark:text-white">Send yourself a test message.</strong> See <a href="#testing" class="doc-link">Testing</a> below.</li>
        </ol>

        <h3 class="doc-subheading">Environment Variables</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Add these to your <code class="doc-inline-code">.env</code> file:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>.env</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code><span class="code-variable">MAIL_MAILER</span>=<span class="code-string">smtp</span>
<span class="code-variable">MAIL_HOST</span>=<span class="code-string">smtp.example.com</span>
<span class="code-variable">MAIL_PORT</span>=<span class="code-string">587</span>
<span class="code-variable">MAIL_USERNAME</span>=<span class="code-string">your-email@example.com</span>
<span class="code-variable">MAIL_PASSWORD</span>=<span class="code-string">your-password</span>
<span class="code-variable">MAIL_ENCRYPTION</span>=<span class="code-string">tls</span>
<span class="code-variable">MAIL_FROM_ADDRESS</span>=<span class="code-string">hello@yourdomain.com</span>
<span class="code-variable">MAIL_FROM_NAME</span>=<span class="code-string">"${APP_NAME}"</span></code></pre>
        </div>

        <h3 class="doc-subheading">Variable Reference</h3>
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
                        <td><code class="doc-inline-code">MAIL_MAILER</code></td>
                        <td>Mail driver to use</td>
                        <td><code class="doc-inline-code">smtp</code></td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">MAIL_HOST</code></td>
                        <td>SMTP server hostname</td>
                        <td><code class="doc-inline-code">smtp.gmail.com</code></td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">MAIL_PORT</code></td>
                        <td>SMTP port number. It also decides the encryption: <code class="doc-inline-code">465</code> connects over SSL from the start, and any other port, such as <code class="doc-inline-code">587</code>, upgrades to TLS with STARTTLS whenever the server offers it</td>
                        <td><code class="doc-inline-code">587</code> (STARTTLS) or <code class="doc-inline-code">465</code> (SSL)</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">MAIL_USERNAME</code></td>
                        <td>SMTP authentication username</td>
                        <td>Your email address or API username</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">MAIL_PASSWORD</code></td>
                        <td>SMTP authentication password</td>
                        <td>Your password or app-specific password</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">MAIL_ENCRYPTION</code></td>
                        <td>Not read by the install-wide mailer, whatever its value: the port chooses the encryption (see <code class="doc-inline-code">MAIL_PORT</code>). Harmless to leave in place</td>
                        <td><code class="doc-inline-code">tls</code></td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">MAIL_FROM_ADDRESS</code></td>
                        <td>Default sender email address. Left empty, it is <code class="doc-inline-code">MAIL_USERNAME</code> where that is an email address, otherwise <code class="doc-inline-code">hello@</code> your site's domain</td>
                        <td><code class="doc-inline-code">hello@yourdomain.com</code></td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">MAIL_FROM_NAME</code></td>
                        <td>Default sender name. Left as shipped, it is <code class="doc-inline-code">Event Schedule</code></td>
                        <td><code class="doc-inline-code">${APP_NAME}</code> (uses your app name)</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">MAIL_URL</code></td>
                        <td>Optional. A full SMTP connection string that stands in for the host, port, username and password values above. Useful when a provider hands you a single DSN</td>
                        <td><code class="doc-inline-code">smtp://user:pass@smtp.example.com:587</code></td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">MAIL_EHLO_DOMAIN</code></td>
                        <td>Optional. The domain announced in the SMTP handshake. Defaults to the host in your <code class="doc-inline-code">APP_URL</code>, which is usually correct; set it only if your provider requires a specific EHLO name</td>
                        <td><code class="doc-inline-code">yourdomain.com</code></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <h3 class="doc-subheading">Popular SMTP Providers</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Here are the settings for commonly used SMTP services:</p>

        <div class="doc-fields">
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Gmail / Google Workspace</h4>
                <div class="text-gray-600 dark:text-gray-400 text-sm space-y-1">
                    <p>Host: <code class="doc-inline-code">smtp.gmail.com</code> | Port: <code class="doc-inline-code">587</code> (STARTTLS)</p>
                    <p>Requires an <a href="https://myaccount.google.com/apppasswords" target="_blank" rel="noopener noreferrer" class="doc-link">App Password</a> if 2FA is enabled. Personal mailboxes also apply a daily sending cap, so this suits a small instance rather than a busy one.</p>
                </div>
            </div>

            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Outlook / Microsoft 365</h4>
                <div class="text-gray-600 dark:text-gray-400 text-sm space-y-1">
                    <p>Host: <code class="doc-inline-code">smtp.office365.com</code> | Port: <code class="doc-inline-code">587</code> (STARTTLS)</p>
                    <p>SMTP authentication has to be enabled for the mailbox in the Microsoft 365 admin center; many tenants have it off by default.</p>
                </div>
            </div>

            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Amazon SES</h4>
                <div class="text-gray-600 dark:text-gray-400 text-sm space-y-1">
                    <p>Host: <code class="doc-inline-code">email-smtp.us-east-1.amazonaws.com</code> (region-specific) | Port: <code class="doc-inline-code">587</code> (STARTTLS)</p>
                    <p>Use your SES SMTP credentials (not your AWS access keys). SES also has a dedicated driver, see <a href="#drivers" class="doc-link">Other Mail Drivers</a>.</p>
                </div>
            </div>

            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Mailgun</h4>
                <div class="text-gray-600 dark:text-gray-400 text-sm space-y-1">
                    <p>Host: <code class="doc-inline-code">smtp.mailgun.org</code> | Port: <code class="doc-inline-code">587</code> (STARTTLS)</p>
                    <p>Username is usually <code class="doc-inline-code">postmaster@yourdomain.com</code>. Mailgun is supported through SMTP; there is no <code class="doc-inline-code">mailgun</code> API driver in Event Schedule.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Other Mail Drivers -->
    <section id="drivers" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 6.75h12M8.25 12h12M8.25 17.25h12M3.75 6.75h.007v.008H3.75V6.75zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zM3.75 12h.007v.008H3.75V12zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm-.375 5.25h.007v.008H3.75v-.008zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z" />
            </svg>
            Other Mail Drivers
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-6">Besides SMTP, Event Schedule ships with the mailers listed below. Set the one you want as <code class="doc-inline-code">MAIL_MAILER</code>. Anything not in this table has to be added to <code class="doc-inline-code">config/mail.php</code> yourself, and the app will fail with "Mailer is not defined" until it is.</p>

        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Driver</th>
                        <th><code class="doc-inline-code">MAIL_MAILER</code> Value</th>
                        <th>Notes</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>SMTP</td>
                        <td><code class="doc-inline-code">smtp</code></td>
                        <td>Works with any SMTP server. Recommended for most installs</td>
                    </tr>
                    <tr>
                        <td>Amazon SES</td>
                        <td><code class="doc-inline-code">ses</code></td>
                        <td>Ready to use. Set <code class="doc-inline-code">AWS_ACCESS_KEY_ID</code>, <code class="doc-inline-code">AWS_SECRET_ACCESS_KEY</code> and <code class="doc-inline-code">AWS_DEFAULT_REGION</code>; the AWS SDK is already bundled</td>
                    </tr>
                    <tr>
                        <td>Sendmail</td>
                        <td><code class="doc-inline-code">sendmail</code></td>
                        <td>Uses the server's local sendmail binary. Override the path with <code class="doc-inline-code">MAIL_SENDMAIL_PATH</code></td>
                    </tr>
                    <tr>
                        <td>Failover</td>
                        <td><code class="doc-inline-code">failover</code></td>
                        <td>Tries <code class="doc-inline-code">smtp</code> first and falls back to <code class="doc-inline-code">log</code>, so a delivery outage is recorded instead of throwing</td>
                    </tr>
                    <tr>
                        <td>Round robin</td>
                        <td><code class="doc-inline-code">roundrobin</code></td>
                        <td>Alternates between <code class="doc-inline-code">ses</code> and <code class="doc-inline-code">postmark</code>. Only worth using once both of those are set up</td>
                    </tr>
                    <tr>
                        <td>Postmark</td>
                        <td><code class="doc-inline-code">postmark</code></td>
                        <td>Set <code class="doc-inline-code">POSTMARK_TOKEN</code>, and install the transport with <code class="doc-inline-code">composer require symfony/postmark-mailer symfony/http-client</code>. See the warning below. Postmark's SMTP endpoint needs no extra package</td>
                    </tr>
                    <tr>
                        <td>Resend</td>
                        <td><code class="doc-inline-code">resend</code></td>
                        <td>Set <code class="doc-inline-code">RESEND_KEY</code>, and install the transport with <code class="doc-inline-code">composer require resend/resend-php</code>. See the warning below. Resend also offers SMTP, which needs no extra package</td>
                    </tr>
                    <tr>
                        <td>Log</td>
                        <td><code class="doc-inline-code">log</code></td>
                        <td>The default. Writes to <code class="doc-inline-code">storage/logs/laravel.log</code> and suppresses transactional email. Development only</td>
                    </tr>
                    <tr>
                        <td>Array</td>
                        <td><code class="doc-inline-code">array</code></td>
                        <td>Keeps messages in memory and sends nothing. Used by the test suite</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div id="composer-packages" class="doc-callout doc-callout-warning">
            <div class="doc-callout-title">An update removes packages you added</div>
            <p>The in-app update, and <code class="doc-inline-code">php artisan app:update</code>, replace the <code class="doc-inline-code">vendor</code> directory with the release's own copy. A package added with <code class="doc-inline-code">composer require</code> is gone after the next update, and mail then fails with a "class not found" error. On an install from the release zip, send through Postmark's or Resend's SMTP endpoint with <code class="doc-inline-code">MAIL_MAILER=smtp</code> instead, which needs no package. The <code class="doc-inline-code">postmark</code> and <code class="doc-inline-code">resend</code> drivers suit an install you build and update yourself with Composer, from a <code class="doc-inline-code">git clone</code>.</p>
        </div>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Mailgun</div>
            <p>There is no <code class="doc-inline-code">mailgun</code> mailer in <code class="doc-inline-code">config/mail.php</code>, so <code class="doc-inline-code">MAIL_MAILER=mailgun</code> will not boot, and <code class="doc-inline-code">MAILGUN_DOMAIN</code> and <code class="doc-inline-code">MAILGUN_SECRET</code> are not read anywhere. Use Mailgun through <a href="#smtp" class="doc-link">SMTP</a> instead, which is the same infrastructure and needs no extra package.</p>
        </div>

        <p class="text-gray-600 dark:text-gray-300">For a production install we recommend SMTP pointed at a transactional email service such as Mailgun, Amazon SES or Postmark. These services are built for application-generated email, they let you authenticate your sending domain, and they deliver far better than a personal mailbox.</p>
    </section>

    <!-- Sender Configuration -->
    <section id="sender" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75" />
            </svg>
            Sender Configuration
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-6">With email set up on the <a href="#admin-page" class="doc-link">Email page</a>, the sender is the address and the name typed there. In <code class="doc-inline-code">.env</code>, <code class="doc-inline-code">MAIL_FROM_ADDRESS</code> and <code class="doc-inline-code">MAIL_FROM_NAME</code> determine who emails appear to come from. A fresh install ships with <code class="doc-inline-code">MAIL_FROM_ADDRESS="hello@example.com"</code>, a reserved example domain that no receiving server will trust, so change it to an address on a domain you control before you send anything.</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>.env</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code><span class="code-variable">MAIL_FROM_ADDRESS</span>=<span class="code-string">events@yourdomain.com</span>
<span class="code-variable">MAIL_FROM_NAME</span>=<span class="code-string">"My Event Schedule"</span></code></pre>
        </div>

        <h3 class="doc-subheading">One sender for every schedule</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-6">On a selfhosted install this is the From address for all outgoing mail, whichever schedule triggered it. There is no per-schedule sender to configure: the <strong class="text-gray-900 dark:text-white">Email Settings</strong> row of the schedule form's <strong class="text-gray-900 dark:text-white">Integrations</strong> tab, where an owner supplies their own SMTP credentials, is part of the hosted service and is not rendered when the app runs selfhosted, so mail that a hosted schedule may only send from its own address, such as change and cancellation notices to ticket buyers, goes out from this one (see <a href="#what-is-sent" class="doc-link">What Is Sent Automatically</a>). Pick an address that reads sensibly for every schedule on the instance, and one you can actually receive replies at.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-6">Three emails also name the schedule. The sign-up confirmation, the new-event digest and the interest list's emails keep your address but put the schedule in the sender name, for example "The Blue Note via My Event Schedule" with the settings above, and send replies to the schedule's own email address when it has one.</p>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">DNS Records</div>
            <p>To improve email deliverability and avoid spam filters, set up these DNS records for your sending domain:</p>
            <ul class="doc-list mt-2">
                <li><strong class="text-gray-900 dark:text-white">SPF</strong> - Authorizes your mail server to send on behalf of your domain</li>
                <li><strong class="text-gray-900 dark:text-white">DKIM</strong> - Adds a digital signature to verify email authenticity</li>
                <li><strong class="text-gray-900 dark:text-white">DMARC</strong> - Tells receiving servers how to handle authentication failures</li>
            </ul>
            <p class="mt-2">Your email provider will give you the specific DNS records to add. Check their documentation for setup instructions.</p>
        </div>
    </section>

    <!-- Testing -->
    <section id="testing" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9.75 3.104v5.714a2.25 2.25 0 01-.659 1.591L5 14.5M9.75 3.104c-.251.023-.501.05-.75.082m.75-.082a24.301 24.301 0 014.5 0m0 0v5.714c0 .597.237 1.17.659 1.591L19.8 15.3M14.25 3.104c.251.023.501.05.75.082M19.8 15.3l-1.57.393A9.065 9.065 0 0112 15a9.065 9.065 0 00-6.23.693L5 14.5m14.8.8l1.402 1.402c1.232 1.232.65 3.318-1.067 3.611A48.309 48.309 0 0112 21c-2.773 0-5.491-.235-8.135-.687-1.718-.293-2.3-2.379-1.067-3.61L5 14.5" />
            </svg>
            Testing
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-6">After configuring your email settings, verify that mail is really being sent. The quickest way is <strong class="text-gray-900 dark:text-white">Send me a test</strong> under <strong class="text-gray-900 dark:text-white">Admin &gt; System &gt; Email</strong>, which also tests settings that are in <code class="doc-inline-code">.env</code> and says what was wrong. The same from the command line:</p>

        <ol class="doc-steps">
            <li class="doc-step">
                <h4 class="doc-step-title">Clear the config cache</h4>
                <p>Laravel caches <code class="doc-inline-code">.env</code> values, so do this first or you will be testing the old configuration:</p>

                <div class="doc-code-block">
                    <div class="doc-code-header">
                        <span>bash</span>
                        <button class="doc-copy-btn">Copy</button>
                    </div>
                    <pre><code>php artisan config:clear</code></pre>
                </div>
            </li>
            <li class="doc-step">
                <h4 class="doc-step-title">Send a test message</h4>
                <p>Use Laravel's built-in Artisan command to send a test email:</p>

                <div class="doc-code-block">
                    <div class="doc-code-header">
                        <span>bash</span>
                        <button class="doc-copy-btn">Copy</button>
                    </div>
                    <pre><code>php artisan tinker --execute="Mail::raw('Test email from Event Schedule', function(\$m) { \$m->to('your@email.com')->subject('Test'); });"</code></pre>
                </div>

                <p>Send it to a real mailbox you can open. Addresses on the reserved test domains (<code class="doc-inline-code">example.com</code>, <code class="doc-inline-code">example.org</code>, <code class="doc-inline-code">example.net</code>, <code class="doc-inline-code">test.com</code>, <code class="doc-inline-code">test.org</code>, <code class="doc-inline-code">test.net</code>) and anything at <code class="doc-inline-code">@localhost</code> are deliberately never emailed by the app's own notifications.</p>
            </li>
            <li class="doc-step">
                <h4 class="doc-step-title">Confirm queued mail is being processed</h4>
                <p>Ticket confirmations, sale alerts and newsletter batches are dispatched as background jobs rather than sent inline. Which means:</p>
                <ul class="doc-list">
                    <li>With the default <code class="doc-inline-code">QUEUE_CONNECTION=sync</code> they run immediately, in the same request. Nothing extra is needed.</li>
                    <li>With <code class="doc-inline-code">database</code> or <code class="doc-inline-code">redis</code> they wait for a worker. Event Schedule's scheduler runs <code class="doc-inline-code">queue:work --stop-when-empty</code> every minute and retries failed jobs every five minutes, so the <code class="doc-inline-code">schedule:run</code> cron job from the <a href="{{ route('marketing.docs.selfhost.installation') }}#cron" class="doc-link">installation guide</a> is what actually drains the mail queue. No cron, no email.</li>
                    <li>Scheduled newsletters are also released by that same cron, once a minute.</li>
                    <li>The hourly and daily emails listed under <a href="#what-is-sent" class="doc-link">What Is Sent Automatically</a> are sent by tasks on that same cron, whatever the queue connection.</li>
                </ul>
            </li>
            <li class="doc-step">
                <h4 class="doc-step-title">Run one through the app</h4>
                <p>A real end-to-end check is a free RSVP or a test ticket purchase on one of your own schedules: it exercises the queue, the mailable and the sender address together.</p>
                <p>Two buttons inside the app also send through your transport once their feature is set up: <strong class="text-gray-900 dark:text-white">Send test feedback email</strong>, in the <strong class="text-gray-900 dark:text-white">Feedback</strong> row of the schedule form's <strong class="text-gray-900 dark:text-white">Engagement</strong> tab while <strong class="text-gray-900 dark:text-white">Post-event feedback</strong> is on, and <strong class="text-gray-900 dark:text-white">Send Test Email</strong> in a schedule's <a href="{{ route('marketing.docs.event_graphics') }}#email-scheduling" class="doc-link">graphic email settings</a>. With <code class="doc-inline-code">MAIL_MAILER</code> still on <code class="doc-inline-code">log</code> or <code class="doc-inline-code">array</code>, the feedback test answers "Email settings are not configured" instead of sending.</p>
            </li>
        </ol>
    </section>

    <!-- Troubleshooting -->
    <section id="troubleshooting" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75a4.5 4.5 0 01-4.884 4.484c-1.076-.091-2.264.071-2.95.904l-7.152 8.684a2.548 2.548 0 11-3.586-3.586l8.684-7.152c.833-.686.995-1.874.904-2.95a4.5 4.5 0 016.336-4.486l-3.276 3.276a3.004 3.004 0 002.25 2.25l3.276-3.276c.256.565.398 1.192.398 1.852z" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M4.867 19.125h.008v.008h-.008v-.008z" />
            </svg>
            Troubleshooting
        </h2>

        <div class="doc-fields doc-fields--grouped">
            <div class="doc-field">
                <h3 class="font-semibold text-gray-900 dark:text-white mb-2">Emails not sending</h3>
                <ul class="doc-list text-sm">
                    <li>Press <strong class="text-gray-900 dark:text-white">Send me a test</strong> under <strong class="text-gray-900 dark:text-white">Admin &gt; System &gt; Email</strong>: it names the most common problems</li>
                    <li>With settings in <code class="doc-inline-code">.env</code>, verify <code class="doc-inline-code">MAIL_MAILER</code> is not still <code class="doc-inline-code">log</code> or <code class="doc-inline-code">array</code> (<code class="doc-inline-code">log</code> is the default)</li>
                    <li>Run <code class="doc-inline-code">php artisan config:clear</code> after changing <code class="doc-inline-code">.env</code></li>
                    <li>Check <code class="doc-inline-code">storage/logs/laravel.log</code> for error messages</li>
                    <li>If <code class="doc-inline-code">QUEUE_CONNECTION</code> is not <code class="doc-inline-code">sync</code>, confirm the <code class="doc-inline-code">schedule:run</code> cron job is installed. It is what runs the queue worker; check <code class="doc-inline-code">storage/logs/scheduler.log</code> and the <code class="doc-inline-code">failed_jobs</code> table</li>
                    <li>The admin panel's <a href="{{ route('marketing.docs.selfhost.admin') }}#system-queue" class="doc-link">Queue</a> page, under <strong class="text-gray-900 dark:text-white">System</strong>, shows the same from inside the app: when the scheduler last ran, the pending jobs and the failed ones with their errors</li>
                </ul>
            </div>

            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Nothing arrives and nothing is logged</h4>
                <ul class="doc-list text-sm">
                    <li>With <code class="doc-inline-code">MAIL_MAILER=log</code> the app treats itself as having no mail transport and skips ticket, ticket reminder, appointment, gift card, sale-alert and feedback emails, change and cancellation notices to ticket buyers, the new-event digest and the interest list's on-sale and reminder emails outright, so there is no error to find. Configure a real driver</li>
                    <li>Confirmation emails are also skipped for addresses on the reserved test domains listed under <a href="#testing" class="doc-link">Testing</a>. Buy a test ticket with a real address</li>
                </ul>
            </div>

            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Ticket buyers were not told about a change</h4>
                <ul class="doc-list text-sm">
                    <li>Buyers and registrants hear about a change only when you choose <strong class="text-gray-900 dark:text-white">Notify attendees</strong> in the prompt on save, and only for a new date or time (one-off events only), venue or online link. Cancelling tells them as part of cancelling</li>
                    <li>Those notices go through your mail transport, so with <code class="doc-inline-code">MAIL_MAILER=log</code> or <code class="doc-inline-code">array</code> they are skipped outright, with nothing logged. A buyer on one of the reserved test domains listed under <a href="#testing" class="doc-link">Testing</a> is never mailed either</li>
                    <li>People on the event's interest list are told on the same terms, but their notices are not skipped: with <code class="doc-inline-code">MAIL_MAILER=log</code> they end up in <code class="doc-inline-code">storage/logs/laravel.log</code></li>
                </ul>
            </div>

            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">"Mailer [mailgun] is not defined"</h4>
                <ul class="doc-list text-sm">
                    <li><code class="doc-inline-code">MAIL_MAILER</code> names a mailer that does not exist in <code class="doc-inline-code">config/mail.php</code>. <code class="doc-inline-code">mailgun</code> is the usual culprit; use <code class="doc-inline-code">smtp</code> instead</li>
                    <li>A "class not found" error from a valid value such as <code class="doc-inline-code">postmark</code> or <code class="doc-inline-code">resend</code> means the transport package is missing, often because an update replaced <code class="doc-inline-code">vendor</code>. See <a href="#composer-packages" class="doc-link">An update removes packages you added</a></li>
                </ul>
            </div>

            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Connection refused or timeout</h4>
                <ul class="doc-list text-sm">
                    <li>Verify your server's firewall allows outbound connections on port <code class="doc-inline-code">587</code> (or <code class="doc-inline-code">465</code>)</li>
                    <li>Some hosting providers block outbound SMTP. Check with your host.</li>
                    <li>If port <code class="doc-inline-code">587</code> is blocked, try <code class="doc-inline-code">MAIL_PORT=465</code>, which connects over SSL. The port alone decides that: <code class="doc-inline-code">MAIL_ENCRYPTION</code> is not read</li>
                </ul>
            </div>

            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Authentication errors</h4>
                <ul class="doc-list text-sm">
                    <li>Double-check your <code class="doc-inline-code">MAIL_USERNAME</code> and <code class="doc-inline-code">MAIL_PASSWORD</code></li>
                    <li>For Gmail, use an <a href="https://myaccount.google.com/apppasswords" target="_blank" rel="noopener noreferrer" class="doc-link">App Password</a> instead of your regular password</li>
                    <li>Make sure special characters in your password are properly quoted in the <code class="doc-inline-code">.env</code> file (wrap in double quotes)</li>
                </ul>
            </div>

            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Emails going to spam</h4>
                <ul class="doc-list text-sm">
                    <li>Set up SPF, DKIM, and DMARC DNS records for your domain</li>
                    <li>Use a <code class="doc-inline-code">MAIL_FROM_ADDRESS</code> on a domain you own, not a free email provider and not the shipped <code class="doc-inline-code">hello@example.com</code></li>
                    <li>Consider using a dedicated transactional email service (Mailgun, SES, Postmark)</li>
                </ul>
            </div>
        </div>
    </section>
</x-docs-page>
