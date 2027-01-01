<x-docs-page
    key="selfhost/index"
    title="Selfhost Guide: Run Event Schedule on Your Own Server"
    heading="Selfhost Event Schedule"
    description="Selfhost Event Schedule: installation, email, Stripe, PayPal, Payfast and Razorpay payments, AI, calendar sync, Google Wallet, federation and the admin panel."
    lede="Run Event Schedule on your own server and your own database. A single-tenant install has no plan tiers, so every Pro and Enterprise feature is switched on."
    :with-toc="false"
>
    {{-- The cards below used to be hand-written here, each duplicating a
         page's title, blurb and icon from what is now config/docs.php - and
         each carrying a saturated dark:from-*-900 gradient fill, which is why
         a wall of them read as a rainbow wash in dark mode. --}}

    <section id="guides" class="doc-section">
        <h2 class="doc-heading">
            <x-docs.icon name="server" />
            Selfhost guides
        </h2>
        <p class="mb-6">
            Start with the <a href="{{ route('marketing.docs.selfhost.docker') }}" class="doc-link">ready Docker image</a>, or <a href="{{ route('marketing.docs.selfhost.installation') }}" class="doc-link">install by hand</a> on ordinary PHP hosting. Then add only the integrations you need. Each guide lists the <code class="doc-inline-code">.env</code> keys it requires. If you want to host schedules for other people, each on its own subdomain, follow the <a href="{{ route('marketing.docs.saas.setup') }}" class="doc-link">SaaS documentation</a> after installing.
        </p>

        <div class="doc-callout doc-callout-plan">
            <div class="doc-callout-title"><x-doc-badge plan="selfhost" /> No plan gates</div>
            <p>
                Setting <code class="doc-inline-code">IS_HOSTED=false</code> makes every schedule resolve to the top tier, so the Pro and Enterprise badges you see elsewhere in these docs do not apply to your install: unlimited paid ticket sales, the check-in dashboard, passes, gift cards, installment plans, promo codes, add-ons, the ticket waitlist, custom fields, webhooks, custom CSS, internal and unlisted events, team members, scheduled graphic emails and unlimited newsletters are all available, and the AI features come with them once you add an AI key. The differences run the other way instead, and they are listed below.
            </p>
        </div>

        <x-docs.card-grid group="selfhost" except="selfhost/index" accent="sky" :level="3" />

        <h3 id="where-to-start" class="doc-subheading">Where to start</h3>
        <ol class="doc-steps">
            <li class="doc-step">
                <h4 class="doc-step-title">Install the app</h4>
                <p>With Docker, one Compose file starts the app and its database, scheduler included, and you go straight to creating your account.</p>
                <p>By hand, it runs on ordinary PHP hosting: PHP 8.2 or newer, MySQL 5.7 or MariaDB 10.3, a web server whose document root is the <code class="doc-inline-code">public</code> directory, and HTTPS. Create an empty database, upload the release files, set the file permissions, then open your domain: the sign-up page doubles as the first-run setup wizard, and it takes your database details, runs the migrations, writes <code class="doc-inline-code">.env</code> and creates your account. Finish with the cron entry that runs the scheduler every minute. It is not optional: without it everything that happens on a timer quietly stops, from reminders and scheduled newsletters to calendar sync and the queue.</p>
                <p><a href="{{ route('marketing.docs.selfhost.docker') }}" class="doc-link">Docker</a>, <a href="{{ route('marketing.docs.selfhost.installation') }}" class="doc-link">Installation</a></p>
            </li>
            <li class="doc-step">
                <h4 class="doc-step-title">Set up email</h4>
                <p>Nothing that emails a person works until a mail driver is configured, including password resets, ticket confirmations, booking requests and newsletters. One driver in <code class="doc-inline-code">.env</code> serves the whole instance.</p>
                <p><a href="{{ route('marketing.docs.selfhost.email') }}" class="doc-link">Email Setup</a></p>
            </li>
            <li class="doc-step">
                <h4 class="doc-step-title">Add a way to take payment</h4>
                <p>Needed only if you sell tickets, passes, gift cards or paid appointments. Stripe covers all four and collects into the one account whose keys you put in <code class="doc-inline-code">.env</code>; paying each event owner into their own Stripe account takes Stripe Connect, which only runs in SaaS mode. PayPal, Payfast (South African rand only) and Razorpay (Indian rupees only) take ticket orders and paid appointments, through one account for the whole install or through each user's own, and Invoice Ninja needs no <code class="doc-inline-code">.env</code> configuration at all. No platform fee is ever added to a sale.</p>
                <p><a href="{{ route('marketing.docs.selfhost.stripe') }}" class="doc-link">Stripe, PayPal, Payfast and Razorpay</a></p>
            </li>
            <li class="doc-step">
                <h4 class="doc-step-title">Add an AI key</h4>
                <p>Google Gemini or OpenAI, if you want AI event import, agenda scanning, translation or auto import. Everything else works without one, feeds included.</p>
                <p><a href="{{ route('marketing.docs.selfhost.ai') }}" class="doc-link">AI Setup</a></p>
            </li>
            <li class="doc-step">
                <h4 class="doc-step-title">Connect calendars</h4>
                <p>Google and Outlook sync each need your own OAuth credentials in <code class="doc-inline-code">.env</code>; CalDAV needs no server-side configuration, so a schedule can connect one straight away.</p>
                <p><a href="{{ route('marketing.docs.selfhost.google_calendar') }}" class="doc-link">Google Calendar</a>, <a href="{{ route('marketing.docs.selfhost.microsoft_calendar') }}" class="doc-link">Outlook Calendar</a></p>
            </li>
        </ol>

        <p class="mb-4">Then the optional pieces, in any order:</p>
        <ul class="doc-list mb-6">
            <li><a href="{{ route('marketing.docs.selfhost.federation') }}" class="doc-link">The Event Schedule network</a> lists your public events on eventschedule.com and links each one back to your site. It stays off until you turn it on in the admin panel.</li>
            <li><a href="{{ route('marketing.docs.selfhost.boost') }}" class="doc-link">Boost</a> runs Meta ads from inside the app, billed to the one Meta ad account you configure, so every campaign spends your money.</li>
            <li><a href="{{ route('marketing.docs.selfhost.google_wallet') }}" class="doc-link">Google Wallet</a> puts an "Add to Google Wallet" button on every ticket, free registrations included, and needs a Google Wallet issuer account of your own.</li>
            <li><a href="{{ route('marketing.docs.selfhost.apple_wallet') }}" class="doc-link">Apple Wallet</a> puts an "Add to Apple Wallet" button beside it, and needs an Apple Developer Program membership of your own.</li>
            <li>The <a href="{{ route('marketing.docs.selfhost.admin') }}" class="doc-link">admin panel</a> at <code class="doc-inline-code">/admin</code> gives you instance-wide monitoring and settings, and lets you edit any schedule on the install down to its name, path and contact details. The account the setup wizard created is already an instance admin.</li>
            <li>The <a href="{{ route('marketing.docs.selfhost.accessibility') }}" class="doc-link">accessibility</a> guide covers the accessibility panel you can switch on for a schedule, and what to put in your own accessibility statement.</li>
            <li><a href="{{ route('marketing.docs.selfhost.installation') }}#google-keys" class="doc-link">Google keys</a> add venue coordinates, Google maps on event pages and YouTube search, and the <a href="{{ route('marketing.docs.selfhost.admin') }}#venue-map" class="doc-link">venue map</a> shows a schedule's venues on its public page. Both are off until configured.</li>
            <li><a href="{{ route('marketing.docs.selfhost.installation') }}#push-notifications" class="doc-link">Push notifications</a> through OneSignal, and a <a href="{{ route('marketing.docs.selfhost.installation') }}#spam-protection" class="doc-link">Turnstile challenge</a> on public forms.</li>
        </ul>

        <h3 id="differences" class="doc-subheading">How a selfhosted install differs</h3>
        <p class="mb-6">
            Same codebase either way. <code class="doc-inline-code">IS_HOSTED=false</code> is what selects the middle column.
        </p>

        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Area</th>
                        <th>Your own server</th>
                        <th>eventschedule.com</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Plans</span></td>
                        <td>No tiers. Every schedule has every feature.</td>
                        <td>Free, Pro and Enterprise</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Schedule addresses</span></td>
                        <td>Paths under your domain, e.g. <code class="doc-inline-code">yourdomain.com/my-schedule</code>, set in the <strong>Path</strong> field on the <strong>Settings</strong> tab of a schedule's edit page</td>
                        <td>A subdomain, e.g. <code class="doc-inline-code">my-schedule.eventschedule.com</code>, and Enterprise can point its own domain at a schedule</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Accounts</span></td>
                        <td>The setup wizard creates the first account, which becomes the instance admin, then sign-up closes. Set <code class="doc-inline-code">ALLOW_REGISTRATION=true</code> to reopen it.</td>
                        <td>Anyone can sign up</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Team members</span></td>
                        <td>Unlimited</td>
                        <td>The owner only, until Enterprise, which allows up to five people per schedule, the owner included</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Email delivery</span></td>
                        <td>One mail driver in <code class="doc-inline-code">.env</code> for the whole instance</td>
                        <td>Per-schedule SMTP in the <strong>Email Settings</strong> row of a schedule's <strong>Integrations</strong> tab. Hosted only, so that row is not shown on your install.</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Newsletter allowance</span></td>
                        <td>Unlimited</td>
                        <td>10 newsletter emails a month on Free, 100 on Pro, 1,000 on Enterprise, and unlimited for a schedule sending through its own SMTP. Each recipient counts as one.</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Selling priced tickets</span></td>
                        <td>Included, unlimited</td>
                        <td>A Pro or Enterprise feature. Free registration and zero-price ticket types are unlimited on every plan, including Free.</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Payments</span></td>
                        <td>Stripe collects into the one account whose keys are in <code class="doc-inline-code">.env</code>. PayPal, Payfast and Razorpay can do the same for the whole install, or each user connects their own</td>
                        <td>Each owner connects their own Stripe (through Stripe Connect), PayPal, Payfast or Razorpay account and is paid into it directly</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Auto Import</span></td>
                        <td>An <a href="{{ route('marketing.docs.creating_schedules') }}#auto-import" class="doc-link">Auto import</a> row in the Integrations tab of a schedule's edit page imports the events found at its <strong>Import URLs</strong> once a day, from the scheduler. <strong>Import Cities</strong> is optional and only filters: an event held in a city that is not on the list is skipped. Needs an AI key.</td>
                        <td>Not available</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Updates</span></td>
                        <td>An instance admin's <a href="{{ route('marketing.docs.account_settings') }}#app-update" class="doc-link">Settings &rarr; App Update</a> compares your installed version against the latest release and applies it in one click, as does <a href="{{ route('marketing.docs.selfhost.admin') }}#system-app-update" class="doc-link">Admin &rarr; System &rarr; App Update</a>. Or run <code class="doc-inline-code">php artisan app:update</code> on the server. See <a href="{{ route('marketing.docs.selfhost.installation') }}#updating" class="doc-link">Updating</a></td>
                        <td>Updated for you</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Realtime</span></td>
                        <td>Off until an instance admin turns it on at <a href="{{ route('marketing.docs.selfhost.admin') }}#settings-realtime" class="doc-link">Admin &rarr; Settings</a>. A second switch there gives schedule owners their own <a href="{{ route('marketing.docs.analytics') }}#realtime" class="doc-link">Realtime tab</a></td>
                        <td>On, with the owners' Realtime tab</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Maps</span></td>
                        <td>Google maps on event pages need your own <a href="{{ route('marketing.docs.selfhost.installation') }}#google-keys" class="doc-link">Google keys</a>. The <a href="{{ route('marketing.docs.selfhost.admin') }}#venue-map" class="doc-link">venue map</a> on a schedule's page is off until you name an address search service</td>
                        <td>Configured by the service</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Invitations to claim a page</span></td>
                        <td>Not sent. A venue or performer an organizer names gets a page, but is never emailed or texted an invitation to claim it</td>
                        <td>Sent when the organizer ticks it, by email, or by text message where only a phone number was given</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Attribution</span></td>
                        <td>No "Powered by" lines, but every public page keeps a small "Made with Event Schedule" credit at its foot, which the license asks you to leave in place. An embedded calendar does not carry it; an event opened inside one ends with it.</td>
                        <td>Branding is removed on Pro and Enterprise</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <section id="more" class="doc-section">
        <h2 class="doc-heading">
            <x-docs.icon name="book" />
            Beyond selfhosting
        </h2>
        <p class="mb-6">
            The rest of the documentation applies to every deployment: the user guide describes the same screens your install runs.
        </p>

        <div class="doc-seealso">
            <a href="{{ route('marketing.docs.getting_started') }}" class="doc-seealso-item doc-unstyled">
                <span class="doc-seealso-title">Getting Started</span>
                <span class="doc-seealso-blurb">Create your first schedule and add events.</span>
                <svg class="doc-seealso-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5-5 5M6 12h12" />
                </svg>
            </a>
            <a href="{{ route('marketing.docs') }}" class="doc-seealso-item doc-unstyled">
                <span class="doc-seealso-title">All documentation</span>
                <span class="doc-seealso-blurb">User guides, SaaS setup and the developer API.</span>
                <svg class="doc-seealso-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5-5 5M6 12h12" />
                </svg>
            </a>
            <a href="{{ route('marketing.docs.developer.api') }}" class="doc-seealso-item doc-unstyled">
                <span class="doc-seealso-title">REST API and webhooks</span>
                <span class="doc-seealso-blurb">Drive your instance from your own tools.</span>
                <svg class="doc-seealso-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5-5 5M6 12h12" />
                </svg>
            </a>
            <a href="{{ route('marketing.docs.saas.setup') }}" class="doc-seealso-item doc-unstyled">
                <span class="doc-seealso-title">Run it as a SaaS</span>
                <span class="doc-seealso-blurb">Multi-tenant routing, custom domains and plans.</span>
                <svg class="doc-seealso-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5-5 5M6 12h12" />
                </svg>
            </a>
        </div>

        <p class="mt-6">
            Event Schedule is released under the Attribution Assurance License, an OSI-approved licence adapted from the BSD licence, which is why the credit stays on a selfhosted install. The <a href="{{ route('marketing.open_source') }}" class="doc-link">open source page</a> links the repository, the releases and the license text.
        </p>
    </section>
</x-docs-page>
