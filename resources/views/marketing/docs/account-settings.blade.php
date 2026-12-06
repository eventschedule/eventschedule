{{-- A feature an operator switches on with credentials is described only where it can be used:
     on hosted its section is hidden while it is off, so its passage is too. A selfhost operator reads
     about it either way. --}}
@php
    $guideOutlook = outlook_sync_offered();
    $guideFacebook = facebook_login_enabled() || ! config('app.hosted');
    $guidePromotions = config('ads.enabled') || ! config('app.hosted');
@endphp
<x-docs-page
    key="account-settings"
    title="Account Settings: Payments, API, Calendars - Event Schedule"
    description="Manage your Event Schedule profile and theme, connect Stripe, PayPal, Payfast, Razorpay or Invoice Ninja, and set up API keys, webhooks, calendar sync and backups."
    lede="Everything on the Settings page: your profile, how the admin portal looks, the payment method your tickets are sold through, API and webhook access, connected calendars, backups and account security."
>
    <x-slot:toc>
        <x-doc-nav-group label="Profile Information" href="#profile">
            <x-doc-nav-link href="#preferences">Preferences</x-doc-nav-link>
            <x-doc-nav-link href="#localization">Localization</x-doc-nav-link>
            <x-doc-nav-link href="#appearance">Appearance</x-doc-nav-link>
            <x-doc-nav-link href="#accessibility">Accessibility</x-doc-nav-link>
        </x-doc-nav-group>
        <x-doc-nav-group label="Payment Methods" href="#payments">
            <x-doc-nav-link href="#stripe">Stripe</x-doc-nav-link>
            <x-doc-nav-link href="#invoice-ninja">Invoice Ninja</x-doc-nav-link>
            <x-doc-nav-link href="#payment-url">Payment Link</x-doc-nav-link>
            <x-doc-nav-link href="#payfast">Payfast</x-doc-nav-link>
            <x-doc-nav-link href="#paypal">PayPal</x-doc-nav-link>
            <x-doc-nav-link href="#razorpay">Razorpay</x-doc-nav-link>
            <x-doc-nav-link href="#payouts">When You Are Paid</x-doc-nav-link>
        </x-doc-nav-group>
        {{-- The four entries below hold several sections each on the settings page, so each is
             a group here, named as the page's sidebar names it. --}}
        <x-doc-nav-group label="Security">
            <x-doc-nav-link href="#password">Password</x-doc-nav-link>
            <x-doc-nav-link href="#two-factor">Two-Factor Authentication</x-doc-nav-link>
        </x-doc-nav-group>
        <x-doc-nav-group label="Integrations">
            <x-doc-nav-link href="#google">Google Settings</x-doc-nav-link>
            @if ($guideOutlook)
            <x-doc-nav-link href="#microsoft">Outlook Calendar</x-doc-nav-link>
            @endif
            @if ($guideFacebook)
            <x-doc-nav-link href="#facebook">Facebook Settings</x-doc-nav-link>
            @endif
        </x-doc-nav-group>
        <x-doc-nav-group label="Boosts">
            <x-doc-nav-link href="#boosts">Boosts</x-doc-nav-link>
            <x-doc-nav-link href="#boosts-account" sub>Page and Ad Account</x-doc-nav-link>
            <x-doc-nav-link href="#boosts-card" sub>Fee Card</x-doc-nav-link>
        </x-doc-nav-group>
        <x-doc-nav-group label="Developers">
            <x-doc-nav-link href="#api">API Settings</x-doc-nav-link>
            <x-doc-nav-link href="#webhooks">Webhooks</x-doc-nav-link>
        </x-doc-nav-group>
        <x-doc-nav-group label="Data">
            <x-doc-nav-link href="#backup">Backup &amp; Restore</x-doc-nav-link>
            <x-doc-nav-link href="#backup-export" sub>Exporting</x-doc-nav-link>
            <x-doc-nav-link href="#backup-import" sub>Importing</x-doc-nav-link>
            <x-doc-nav-link href="#your-data">Your Data</x-doc-nav-link>
            <x-doc-nav-link href="#delete-account">Delete Account</x-doc-nav-link>
        </x-doc-nav-group>
        <x-doc-nav-link href="#app-update">App Update</x-doc-nav-link>
        <x-doc-nav-link href="#see-also">See Also</x-doc-nav-link>
    </x-slot:toc>

    <!-- Profile Information -->
    <section id="profile" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z" />
            </svg>
            Profile Information
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Open <strong class="text-gray-900 dark:text-white">Settings</strong> from the sidebar. These settings belong to <em>you</em>, not to a schedule: anything that differs per schedule, such as calendar sync or a schedule's own sending address, lives in <a href="{{ route('marketing.docs.creating_schedules') }}#integrations" class="doc-link">the schedule's settings</a> instead. That includes the notification emails you get about a schedule, such as a new ticket sale or a new event request, which are chosen under its <a href="{{ route('marketing.docs.creating_schedules') }}#settings-notifications" class="doc-link">Notifications</a> settings.
        </p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Six entries are listed down the left side of the page (an accordion on a phone or tablet), with Boosts for a boost partner and App Update on a selfhosted site, and this guide follows them in order. Under each entry's name is a line saying what is set there, so most questions (is two-factor on? which payment methods are connected?) are answered without opening anything.
        </p>

        <x-doc-screenshot id="account-settings--settings" alt="The Settings page: six entries down the left, each with a line saying what is set, and Profile Information open" loading="eager" />

        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Entry</th>
                        <th>What it holds</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><a href="#profile" class="doc-link">Profile Information</a></td>
                        <td>Your details and preferences, then rows for Localization and Appearance</td>
                    </tr>
                    <tr>
                        <td><a href="#payments" class="doc-link">Payment Methods</a></td>
                        <td>One row per method: Stripe, Invoice Ninja, Payment Link, Payfast, PayPal and Razorpay</td>
                    </tr>
                    <tr>
                        <td>Security</td>
                        <td><a href="#password" class="doc-link">Update Password</a>, then <a href="#two-factor" class="doc-link">Two-Factor Authentication</a></td>
                    </tr>
                    <tr>
                        <td>Integrations</td>
                        @if ($guideOutlook && $guideFacebook)
                        <td><a href="#google" class="doc-link">Google Settings</a>, <a href="#microsoft" class="doc-link">Outlook Calendar</a> and, where Facebook login is enabled, <a href="#facebook" class="doc-link">Facebook Settings</a></td>
                        @elseif ($guideOutlook)
                        <td><a href="#google" class="doc-link">Google Settings</a>, then <a href="#microsoft" class="doc-link">Outlook Calendar</a></td>
                        @elseif ($guideFacebook)
                        <td><a href="#google" class="doc-link">Google Settings</a> and, where Facebook login is enabled, <a href="#facebook" class="doc-link">Facebook Settings</a></td>
                        @else
                        <td><a href="#google" class="doc-link">Google Settings</a></td>
                        @endif
                    </tr>
                    <tr>
                        <td><a href="#boosts" class="doc-link">Boosts</a></td>
                        <td>Only for an account set up as a boost partner: the Page and ad account, then the fee card</td>
                    </tr>
                    <tr>
                        <td>Developers</td>
                        <td><a href="#api" class="doc-link">API Settings</a>, then <a href="#webhooks" class="doc-link">Webhooks</a></td>
                    </tr>
                    <tr>
                        <td>Data</td>
                        <td><a href="#backup" class="doc-link">Backup &amp; Restore</a>, <a href="#your-data" class="doc-link">Your data</a>, then <a href="#delete-account" class="doc-link">Delete Account</a></td>
                    </tr>
                    <tr>
                        <td><a href="#app-update" class="doc-link">App Update</a></td>
                        <td>The last entry, only on a selfhosted site that can update itself, for its administrators</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">
            An entry that holds several sections stacks them one under the other, each under its full name as a title, which is the name this guide uses. Each section has its own <strong class="text-gray-900 dark:text-white">Save</strong>, at the end of the section, and saving one does not save another: a dot beside an entry's name marks one with changes you have not saved.
        </p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Profile Information opens on your general details and your preferences, described first below. Under them are rows that open in place, each showing what it holds beside its name: <strong class="text-gray-900 dark:text-white">Localization</strong> and <strong class="text-gray-900 dark:text-white">Appearance</strong>. A third row, <strong class="text-gray-900 dark:text-white">Accessibility</strong>, appears only after you have hidden the accessibility widget, and its single button brings the widget back. One <strong class="text-gray-900 dark:text-white">Save</strong> button at the bottom saves the general details, the preferences and the Localization row together.
        </p>

        <h3 class="doc-subheading">General</h3>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Setting</th>
                        <th>Description</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Name</span></td>
                        <td>Required. Your display name, shown to the other members of any schedule you belong to.</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Email</span></td>
                        <td>Required. The address you sign in with and where account email is sent. Changing it un-verifies the account: saving takes you to the email verification page, and the admin portal opens again once you click the link in the verification email. The page has a button to send that email again.</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Phone Number</span></td>
                        <td>Optional, in international format. On the hosted platform you can verify it by SMS. A verified number is required before you can buy <a href="{{ route('marketing.docs.boost') }}" class="doc-link">ad campaigns</a>{{ $guidePromotions ? ' and on-network promotions' : '' }}, and it lets a schedule without its own email settings send <a href="{{ route('marketing.docs.newsletters') }}" class="doc-link">newsletters</a> and automatic new-event emails to more than 50 people at once. If one of your schedules uses the same number, that schedule's number counts as verified too.</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Default schedule</span></td>
                        <td>Only shown when you can edit more than one schedule. It decides which schedule a new event belongs to when you start from the general Add Event entry point rather than from a schedule. It starts on None.</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Square Profile Image</span></td>
                        <td>Your avatar, as a PNG or JPEG. A square image works best: the form warns you if the picture is not square or is larger than 2.5MB. Use the small red cross on the thumbnail to remove the current image, after a confirmation.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <h3 id="preferences" class="doc-subheading">Preferences</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Three switches under your details, always on the page, about what the app sends you and asks you.</p>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Setting</th>
                        <th>Description</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Email updates</span></td>
                        <td>On by default. Covers newsletters, tips, the reminders about setting up your schedule, the weekly summary and updates on events you asked other schedules to list. Turning it off (or using the Unsubscribe link at the bottom of one of those emails) stops them all. Receipts, password resets and the notifications you turned on for your own schedules are always sent.</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Suggestions</span></td>
                        <td>Shown only if you edit a schedule. On by default: the setup guide and the next steps on your dashboard. It changes what the app shows and stops no email; the reminder emails about the same steps follow <strong class="text-gray-900 dark:text-white">Email updates</strong>. Requests waiting on you are always shown, whatever this is set to.</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Ask me before I follow a new schedule</span></td>
                        <td>On by default. Shows a short consent notice, explaining that the schedule will see your name and email, the first time you follow a schedule. Turn it off to follow in one click.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <h3 id="localization" class="doc-subheading">Localization</h3>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Setting</th>
                        <th>Description</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Timezone</span></td>
                        <td>Your own clock. It decides what counts as today on your dashboard, the times shown for newsletters you schedule and send, and the hour the weekly summary and reminder emails reach you (your morning). A schedule you create starts on it. Event times are not converted to it: an event is always shown in its schedule's timezone.</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Language</span></td>
                        <td>Sets the interface language. Thirteen languages are available: Arabic, Dutch, English, Estonian, French, German, Hebrew, Italian, Portuguese (Brazil), Portuguese (Portugal), Romanian, Russian and Spanish.</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Use 24-hour time format</span></td>
                        <td>On, times are shown on a 24-hour clock wherever you are signed in. Off, each schedule's own choice of 12-hour (AM/PM) or 24-hour applies.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <h3 id="appearance" class="doc-subheading">Appearance</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The <strong class="text-gray-900 dark:text-white">Appearance</strong> row controls how the admin portal looks, and says beside its name what is chosen. You can also change it on any page from the <strong class="text-gray-900 dark:text-white">Theme</strong> button in the row of icons pinned to the bottom of the sidebar, which opens the same Theme and Palette controls in a popup. Nothing here waits for Save: a choice applies as you make it.
        </p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            <strong class="text-gray-900 dark:text-white">Theme</strong> chooses Light, Dark, or System. System follows your device's own light/dark setting and updates the moment your device switches.
        </p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            <strong class="text-gray-900 dark:text-white">Palette</strong> then picks the exact colours. There are three light palettes and three dark ones, and you set each side independently: the palette row shows the three options for whichever mode you are currently viewing, so switch Theme to Dark to choose your dark palette.
        </p>

        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr><th>Palette</th><th>Description</th></tr>
                </thead>
                <tbody>
                    <tr><td><span class="font-semibold text-gray-900 dark:text-white">Sand</span></td><td>Light. Warm beige page with white panels.</td></tr>
                    <tr><td><span class="font-semibold text-gray-900 dark:text-white">Mist</span></td><td>Light. Cool blue-grey page with white panels. The default.</td></tr>
                    <tr><td><span class="font-semibold text-gray-900 dark:text-white">Paper</span></td><td>Light. Crisp white page with softly recessed panels.</td></tr>
                    <tr><td><span class="font-semibold text-gray-900 dark:text-white">Espresso</span></td><td>Dark. Warm deep brown.</td></tr>
                    <tr><td><span class="font-semibold text-gray-900 dark:text-white">Midnight</span></td><td>Dark. Cool charcoal-navy. The default.</td></tr>
                    <tr><td><span class="font-semibold text-gray-900 dark:text-white">Carbon</span></td><td>Dark. True black, easiest on OLED screens.</td></tr>
                </tbody>
            </table>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Your choice is stored in your browser rather than on your account, so it applies to the device you set it on. Set it again on your phone or another computer to match. Public schedule pages are unaffected: they keep the colours the schedule owner configured.
        </p>

        <h3 id="accessibility" class="doc-subheading">Accessibility</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">This row is only there after you have hidden the accessibility widget on this device. Its one button, <strong class="text-gray-900 dark:text-white">Show accessibility widget</strong>, brings the widget back on every page. Nothing here is saved to your profile: the choice is remembered by the browser you made it in.</p>
    </section>

    <!-- Payment Methods -->
    <section id="payments" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0zm3 0h.008v.008H18V10.5zm-12 0h.008v.008H6V10.5z" />
            </svg>
            Payment Methods
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Cash needs nothing set up. To take payment any other way, connect a method here. There are six, each a row that opens in place and says beside its name whether it is connected, or what the method is while it is not: Stripe, Invoice Ninja, Payment Link, Payfast, PayPal and Razorpay. The line under Payment Methods in the list of entries names the ones that are. While nothing is connected the first row opens by itself, and a row's button reads <strong class="text-gray-900 dark:text-white">Connect</strong> until there is something to save over.
        </p>

        <x-doc-screenshot id="account-settings--payment-methods" alt="The Payment Methods tab of Settings: six rows, Stripe, Invoice Ninja, Payment Link, Payfast, PayPal and Razorpay, each with a line beside its name" />
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Which one an event uses is decided per event, in the <a href="{{ route('marketing.docs.tickets') }}#payment" class="doc-link">Payment</a> row of the event's Tickets tab, so connecting more than one lets you route different events differently. With nothing connected, an event can only take cash, unless the site you are on provides an account for everyone, as described below.
        </p>
        <div class="doc-callout doc-callout-plan mb-6">
            <div class="doc-callout-title">Selling priced tickets needs Pro <x-doc-badge plan="pro" /></div>
            <p>Taking money for a ticket is the Pro plan, and it comes with all six methods. A free schedule sells nothing priced, so until it is on Pro (which starts with a <a href="{{ route('marketing.docs.tickets') }}#selling-trial" class="doc-link">free trial</a>) it needs none of them.</p>
        </div>

        <h3 id="stripe" class="doc-subheading">Stripe</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Stripe gives the most integrated experience: the buyer pays on Stripe's secure checkout page and comes straight back, the sale is marked paid automatically and the ticket with its QR code is emailed straight away. It is also the only method that can take <a href="{{ route('marketing.docs.tickets') }}#installments" class="doc-link">installment payments</a> <x-doc-badge plan="pro" />.
        </p>
        <div class="doc-fields">
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Hosted platform</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Click <strong class="text-gray-900 dark:text-white">Connect Stripe</strong> to start Stripe Connect onboarding, then complete the details on Stripe. Until Stripe finishes reviewing them the row shows your account ID and reads <strong class="text-gray-900 dark:text-white">Setup not finished</strong>, and the line under Payment Methods says it first and in amber (Stripe: Setup not finished), even when another method is connected, and Connect Stripe stays there to pick the setup up again. Buyers are charged on your own Stripe account, so payouts and Stripe's own processing fees are between you and Stripe. Event Schedule adds no platform fee of its own.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Selfhosted</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Stripe is configured once at the server level with the <code class="doc-inline-code">STRIPE_PLATFORM_KEY</code> and <code class="doc-inline-code">STRIPE_PLATFORM_SECRET</code> variables in your <code class="doc-inline-code">.env</code> file, not per account. The row simply reports whether the server has Stripe configured. See the <x-link href="{{ route('marketing.docs.selfhost.stripe') }}">selfhosted Stripe setup guide</x-link>.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Disconnecting</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Click <strong class="text-gray-900 dark:text-white">Disconnect</strong> beside the account name in the Stripe row and confirm. This only removes the connection to Event Schedule; your Stripe account and its history are untouched.</p>
            </div>
        </div>

        <h3 id="invoice-ninja" class="doc-subheading">Invoice Ninja</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Connect your <x-link href="https://invoiceninja.com" target="_blank">Invoice Ninja</x-link> account to take payment through any gateway Invoice Ninja supports, and to have each sale land in your books as an invoice. This is often the easiest route for a selfhosted deployment.
        </p>
        <div class="doc-fields">
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Connecting</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Enter your <strong class="text-gray-900 dark:text-white">API Token</strong> (required) and, if you selfhost Invoice Ninja, the <strong class="text-gray-900 dark:text-white">API URL</strong>. The token is in Invoice Ninja under Settings &rarr; Account Management. Enter the base address of your installation, without <code class="doc-inline-code">/api/v1</code>, or leave the API URL blank to use the hosted invoicing.co service. Saving verifies the credentials against your installation, which can take up to 30 seconds. Before you connect, the row also links to a special offer: first-time Invoice Ninja users may be eligible for a free 1-year upgrade to Invoice Ninja Pro.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Changing credentials</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Once connected, click <strong class="text-gray-900 dark:text-white">Edit</strong> next to the company name to correct the API URL or rotate the token. Leave the token blank to keep the existing one. Your current connection is only replaced once the new credentials work.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Checkout modes</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">After connecting, the row offers two choices under <strong class="text-gray-900 dark:text-white">Checkout mode</strong>, with a Save of their own: <strong class="text-gray-900 dark:text-white">Invoice</strong> (buyers pick tickets in Event Schedule) and <strong class="text-gray-900 dark:text-white">Payment link</strong> (buyers pick tickets on Invoice Ninja's purchase page, with grouped invoices). See <x-link href="{{ route('marketing.docs.tickets') }}#invoiceninja-modes">Invoice Ninja Modes</x-link> for a full comparison. If a payment link cannot be created for a sale, that checkout falls back to invoice mode automatically.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Troubleshooting</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">If the connection fails, a red panel at the top of the Invoice Ninja row names the reason and shows the raw error, and the full detail is written to your application log. Common causes for selfhosted installations are a firewall, Cloudflare or other bot protection blocking API requests from your Event Schedule server, an <code class="doc-inline-code">http</code> URL that redirects to <code class="doc-inline-code">https</code>, and a self-signed TLS certificate the server does not trust.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Disconnecting</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Click <strong class="text-gray-900 dark:text-white">Disconnect</strong> next to the company name in the Invoice Ninja row and confirm.</p>
            </div>
        </div>

        <h3 id="payment-url" class="doc-subheading">Payment Link</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The row is labelled <strong class="text-gray-900 dark:text-white">Payment Link</strong>. It points buyers at any external payment page you already have: a bank transfer page, a donation page, your own shop's checkout, anything with a URL. To take PayPal payments that confirm themselves, connect <a href="#paypal" class="doc-link">PayPal</a> in its own row instead.
        </p>
        <div class="doc-fields">
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">How it works</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Enter the URL where buyers should pay and click <strong class="text-gray-900 dark:text-white">Connect</strong>. When somebody buys a ticket for an event using this method, the sale is recorded and the buyer is redirected to your URL. Because the money moves outside Event Schedule, the sale stays <strong class="text-gray-900 dark:text-white">unpaid</strong> until the payment is confirmed.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Removing it</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Click <strong class="text-gray-900 dark:text-white">Disconnect</strong> beside the saved URL and confirm. The field is then empty and ready for a new URL.</p>
            </div>
        </div>

        <h3 id="payfast" class="doc-subheading">Payfast</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            <x-link href="https://payfast.io" target="_blank">Payfast</x-link> is a South African gateway, useful where Stripe is not available. Like Stripe it confirms the payment and releases the ticket on its own, with no manual step. It settles in South African rand only, so it appears as an option on events priced in ZAR and nowhere else.
        </p>
        <div class="doc-fields">
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">What to enter</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Your <strong class="text-gray-900 dark:text-white">Merchant ID</strong>, <strong class="text-gray-900 dark:text-white">Merchant key</strong> and <strong class="text-gray-900 dark:text-white">Passphrase</strong>, all three from <strong class="text-gray-900 dark:text-white">Settings</strong> in your Payfast dashboard. Set a passphrase there first if you have not already - it is required here, because it is what proves a payment notification genuinely came from Payfast.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Test mode</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Sends payments to Payfast's sandbox so nothing is really charged. Payfast's public sandbox credentials are merchant ID <code class="doc-inline-code">10000100</code> and merchant key <code class="doc-inline-code">46f0cd694581a</code>; set a passphrase in your own <x-link href="https://sandbox.payfast.co.za" target="_blank">Payfast sandbox account</x-link> and enter it with them, because all three are required either way. Payfast cannot reach a notification address on <code class="doc-inline-code">localhost</code>, so a sandbox purchase only completes on a site the internet can reach. While test mode is on, the payment method reads <strong class="text-gray-900 dark:text-white">(Test mode)</strong> on the event form and buyers see a notice on the payment page. Turn it off before you sell real tickets.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Payment methods</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">By default Payfast shows buyers everything your account supports - card, Instant EFT, Capitec Pay and the rest. Tick exactly one to send buyers straight to it; tick none, or several, and the choice stays with Payfast.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Removing it</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Click <strong class="text-gray-900 dark:text-white">Disconnect</strong> and confirm. Any event still set to Payfast keeps the setting but shows it as no longer available, so you can see it and pick something else. The exception is a site that provides its own Payfast account (below): there, disconnecting hands your events back to the site's account rather than stopping them selling, and the money goes there instead.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">"Provided by this installation"</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">On a selfhosted site, the administrator can set up one Payfast account for everyone. If you see this, you can start selling immediately and there is nothing to fill in - payments settle into the site's account. Enter your own details to be paid into your own account instead, and disconnect them again to go back.</p>
            </div>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-6">
            For the orders Payfast refuses (under R5.00, or not in ZAR) and how refunds work, see <a href="{{ route('marketing.docs.tickets') }}#payfast-refused" class="doc-link">Payfast in Selling Tickets</a>.
        </p>

        <h3 id="paypal" class="doc-subheading">PayPal</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            <x-link href="https://www.paypal.com" target="_blank">PayPal</x-link> confirms the payment and releases the ticket on its own, with no manual step. It is worth choosing where Stripe is not available, or where your buyers would rather pay from a PayPal balance than type a card into a page they have not seen before. It settles a fixed list of currencies - if your event is priced in something else, PayPal simply does not appear as an option.
        </p>
        <div class="doc-fields">
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">What to enter</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Your <strong class="text-gray-900 dark:text-white">Client ID</strong> and <strong class="text-gray-900 dark:text-white">Secret</strong>. Both come from an app you create at <x-link href="https://developer.paypal.com" target="_blank">developer.paypal.com</x-link> under <strong class="text-gray-900 dark:text-white">Apps &amp; Credentials</strong>. Make sure you are on the <strong class="text-gray-900 dark:text-white">Live</strong> tab unless you are testing - the Sandbox tab issues a different pair.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">They are checked when you save</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">We ask PayPal whether the details work before storing them, so a mistyped secret is caught here rather than by a buyer. If PayPal itself cannot be reached, the details are saved anyway and you are told they could not be checked - take a test payment before you sell.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Test mode</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Uses PayPal's sandbox so nothing is really charged. The sandbox has its own pair: copy the Client ID and Secret from the <strong class="text-gray-900 dark:text-white">Sandbox</strong> tab of Apps &amp; Credentials. The live pair does not work in test mode and the sandbox pair does not work outside it, so the tab you copied from must match the switch. To act as the buyer, sign in at checkout with the personal test account PayPal's sandbox creates beside your business one. A sandbox purchase completes on <code class="doc-inline-code">localhost</code> too. While test mode is on, the payment method reads <strong class="text-gray-900 dark:text-white">(Test mode)</strong> on the event form and the Tickets tab's Payment row shows a warning. Turn it off before you sell real tickets - test tickets look exactly like real ones.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Removing it</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Click <strong class="text-gray-900 dark:text-white">Disconnect</strong> and confirm. The listener we registered with PayPal is removed at the same time. Any event still set to PayPal keeps the setting but shows it as no longer available, so you can see it and pick something else. The exception is a site that provides its own PayPal account (below): there, disconnecting hands your events back to the site's account rather than stopping them selling, and the money goes there instead.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">"Provided by this installation"</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">On a selfhosted site, the administrator can set up one PayPal account for everyone, exactly as with Payfast. If you see this, you can start selling immediately and there is nothing to fill in - payments settle into the site's account. Enter your own details to be paid into your own account instead, and disconnect them again to go back.</p>
            </div>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-6">
            PayPal settles Australian, Canadian, Hong Kong, New Zealand, Singapore and US dollars, the euro, sterling, the Swiss franc, the Czech koruna, the Danish, Norwegian and Swedish krone, the Brazilian real, the Chinese yuan, the Israeli shekel, the Malaysian ringgit, the Mexican peso, the Philippine peso, the Polish zloty, the Russian rouble and the Thai baht. For the checkouts PayPal refuses and how refunds work, see <a href="{{ route('marketing.docs.tickets') }}#paypal-refused" class="doc-link">PayPal in Selling Tickets</a>.
        </p>

        <h3 id="razorpay" class="doc-subheading">Razorpay</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            <x-link href="https://razorpay.com" target="_blank">Razorpay</x-link> takes payment in Indian rupees by UPI, card, netbanking and wallets, and releases the ticket on its own once the buyer has paid. Buyers pay on a Razorpay payment page and come straight back, and we check every payment with Razorpay itself before marking a sale paid. It settles in INR only - if your event is priced in anything else, Razorpay does not appear as an option.
        </p>
        <div class="doc-fields">
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">What to enter</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Your <strong class="text-gray-900 dark:text-white">Key ID</strong> and <strong class="text-gray-900 dark:text-white">Key Secret</strong>, from the Razorpay Dashboard under <strong class="text-gray-900 dark:text-white">Account &amp; Settings &gt; API Keys</strong>. The Key ID starts with <code>rzp_live_</code>, or <code>rzp_test_</code> for test mode. Live keys exist only once Razorpay has activated your account. Razorpay shows the Key Secret only once, and regenerating it replaces the pair.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">They are checked when you save</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">We ask Razorpay whether the keys work before storing them, so a mistyped secret is caught here rather than by a buyer. If Razorpay itself cannot be reached, the keys are saved anyway and you are told they could not be checked - take a test payment before you sell.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Webhook Secret (recommended)</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">The Razorpay row shows a webhook URL, ending in <code class="doc-inline-code">/payments/razorpay/webhook</code>, with a <strong class="text-gray-900 dark:text-white">Copy</strong> button. In the Razorpay Dashboard, open <strong class="text-gray-900 dark:text-white">Account &amp; Settings &gt; Webhooks</strong>, add that URL, tick <code>payment_link.paid</code> and <code>payment_link.expired</code>, choose a secret and enter the same secret here. With it, a buyer who pays but never comes back from Razorpay (common when paying in a UPI app) still gets their ticket, and a checkout nobody finishes gives its seats back when its payment page expires. Test Mode and Live Mode each need their own webhook. While no secret is saved, the row reads <strong class="text-gray-900 dark:text-white">No webhook</strong>.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Test mode</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Use your Test Mode keys and nothing is really charged. While they are in use, the payment method reads <strong class="text-gray-900 dark:text-white">Razorpay (Test mode)</strong> wherever you pick it, the row reads <strong class="text-gray-900 dark:text-white">Test mode</strong> and the Tickets tab's Payment row shows a warning. Enter your live keys before you sell real tickets. Changing the Key ID from test to live, or back, clears a saved webhook secret, because the webhook belongs to the other mode.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">"Provided by this installation"</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">On a selfhosted site, the administrator can set up one Razorpay account for everyone, exactly as with Payfast and PayPal. If you see this, you can start selling immediately and there is nothing to fill in - payments settle into the site's account. Enter your own keys to be paid into your own account instead, and disconnect them again to go back.</p>
            </div>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-6">
            For why the webhook matters and what to do without one, see <a href="{{ route('marketing.docs.tickets') }}#razorpay-webhook" class="doc-link">Razorpay's webhook</a>; for the checkouts Razorpay refuses and how refunds work, see <a href="{{ route('marketing.docs.tickets') }}#razorpay-refused" class="doc-link">Razorpay in Selling Tickets</a>.
        </p>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Which method to choose</div>
            <p>One payment method is enough. Stripe, PayPal, Payfast and Razorpay all confirm payment and deliver the ticket without any manual step, so pick whichever of them works where you are. Invoice Ninja marks the sale paid once the invoice is paid, through the webhook it registers when you connect. With a payment link, you mark each sale paid yourself.</p>
            <p class="mt-3">Refunds differ too. A Stripe, PayPal or Razorpay sale can be refunded in full or in part from the Sales page, and the money goes back through the provider. For every other method, <strong class="text-gray-900 dark:text-white">Mark as Refunded</strong> records a refund you have made yourself. See <a href="{{ route('marketing.docs.tickets') }}#managing-sales" class="doc-link">Managing Sales</a>.</p>
        </div>

        <h3 id="payouts" class="doc-subheading">When you are paid</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Event Schedule never holds ticket money. A buyer pays your own account with the provider, and the provider pays it out to your bank on its own schedule, so that is where to look when you need to know when money will arrive, for example to pay the people working an event. Under its row in Payment Methods, each account you connect says where its money goes, with a link to the provider's payouts where it has a page for them.
        </p>
        <div class="doc-fields mb-6">
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Stripe</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Stripe pays out to your bank on a rolling basis, usually within a few business days of a sale, depending on your country. A new account's first payout often takes 7 to 14 days while Stripe checks it. Your payout dates and history are under <strong class="text-gray-900 dark:text-white">Balance &gt; Payouts</strong> in your Stripe dashboard.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">PayPal</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">A payment lands in your PayPal balance as soon as the buyer pays. Moving it to your bank is a transfer you make from PayPal.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Razorpay and Payfast</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Each settles to your bank on its own settlement schedule, which its dashboard shows.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Invoice Ninja, a payment link and cash</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">The money reaches you however that method pays you: the payment terms set in Invoice Ninja, the service behind your payment link, or in hand at the door.</p>
            </div>
        </div>
    </section>

    <!-- Update Password -->
    <section id="password" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />
            </svg>
            Update Password
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The first section of the <strong class="text-gray-900 dark:text-white">Security</strong> entry, whose line in the list says whether two-factor is on. Enter your current password, choose a new one and click <strong class="text-gray-900 dark:text-white">Update Password</strong>. The eye in each field shows what you typed. A password must be at least 8 characters long.
        </p>

        <x-doc-screenshot id="account-settings--security" alt="The Security tab of Settings: Update Password first, then Two-Factor Authentication" />
        <p class="text-gray-600 dark:text-gray-300 mb-4">
        @if ($guideFacebook)
            If your account was created by signing in with Google or Facebook it has no password yet, and the section is titled <strong class="text-gray-900 dark:text-white">Set Password</strong> instead. It first asks you to confirm who you are with that account, through <strong class="text-gray-900 dark:text-white">Verify with Google</strong> or <strong class="text-gray-900 dark:text-white">Verify with Facebook</strong>;
        @else
            If your account was created by signing in with Google it has no password yet, and the section is titled <strong class="text-gray-900 dark:text-white">Set Password</strong> instead. It first asks you to confirm who you are with that account, through <strong class="text-gray-900 dark:text-white">Verify with Google</strong>;
        @endif
            after that you have five minutes to choose a password, and only the new password field is shown.
        </p>
        <div class="doc-callout doc-callout-tip">
            <div class="doc-callout-title">Tip</div>
            <p>Setting a password is also what makes it possible to disconnect Google later, and it gives you a way in if you ever lose access to your Google account.</p>
        </div>
    </section>

    <!-- Two-Factor Authentication -->
    <section id="two-factor" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z" />
            </svg>
            Two-Factor Authentication
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The second section of the <strong class="text-gray-900 dark:text-white">Security</strong> entry. Two-factor authentication (2FA) adds a second step when you sign in with your password: a 6-digit code from an authenticator app such as Google Authenticator, Authy or 1Password.
        </p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The code belongs to the password sign-in only. Signing in with Google{{ $guideFacebook ? ' or Facebook' : '' }} does not ask for it, and the section says so wherever that is a way into your account. The section shows <strong class="text-gray-900 dark:text-white">Disabled</strong> while two-factor is off, and the line under Security in the list says the same.
        </p>

        <h3 class="doc-subheading">Turning it on</h3>
        <ol class="doc-list doc-list-numbered mb-6">
            <li>While two-factor is off, the section says so and lists what switching it on involves. Enter your current password and click <strong class="text-gray-900 dark:text-white">Enable Two-Factor Authentication</strong>. Accounts with no password, created by signing in with Google{{ $guideFacebook ? ' or Facebook' : '' }}, are not asked for one.</li>
            <li>Scan the QR code with your authenticator app. If you cannot scan, type the key printed under the code into the app by hand.</li>
            <li>Save the recovery codes shown on the same screen, somewhere other than the device holding the authenticator app.</li>
            <li>Type the 6-digit code from the app and click <strong class="text-gray-900 dark:text-white">Confirm</strong>. Two-factor authentication is not active until this step succeeds.</li>
        </ol>

        <h3 class="doc-subheading">Afterwards</h3>
        <div class="doc-fields">
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Recovery codes</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Each code works once and lets you sign in without the authenticator app. <strong class="text-gray-900 dark:text-white">Regenerate recovery codes</strong> asks you to confirm, then issues a fresh set and displays it once; every earlier code stops working at that moment.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Signing in</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Every way of signing in with your password asks for the code. The form for submitting an event to a schedule cannot ask, so it sends an account with two-factor to the login page instead. After five wrong codes the account waits up to five minutes before it can try again, however many times you sign in afresh.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Turning it off</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Click <strong class="text-gray-900 dark:text-white">Disable</strong> and type your password into the field that opens under it. An account with no password is asked to confirm instead. While a setup is waiting for its code, <strong class="text-gray-900 dark:text-white">Cancel</strong> backs out of it the same way. Disabling removes the authenticator secret and every remaining recovery code, so switching 2FA back on later starts from a new QR code.</p>
            </div>
        </div>

        <div class="doc-callout doc-callout-warning">
            <div class="doc-callout-title">Keep your recovery codes safe</div>
            <p>Store your recovery codes securely. If you lose the authenticator app and no longer have the codes, you will not be able to sign in with your password. A connected Google{{ $guideFacebook ? ' or Facebook' : '' }} account still gets you in, because that sign-in does not ask for the code.</p>
        </div>
    </section>

    <!-- Google Settings -->
    <section id="google" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" />
            </svg>
            Google Settings
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The first section of the <strong class="text-gray-900 dark:text-white">Integrations</strong> entry, whose line in the list names what is connected. Two separate Google connections live here. Connecting one does not connect the other, and each can be disconnected on its own. <strong class="text-gray-900 dark:text-white">Disconnect</strong> asks you to confirm and says what stops: signing in with Google for the first, calendar sync for the second. Your events are kept either way.
        </p>

        <div class="doc-fields">
            <div class="doc-field">
                <h3 class="font-semibold text-gray-900 dark:text-white mb-2">Google Account</h3>
                <p class="text-sm text-gray-500 dark:text-gray-400">Links your Google identity so you can sign in with Google. <strong class="text-gray-900 dark:text-white">Disconnect</strong> is only available while you have another way to log in (a password{{ $guideFacebook ? ', or a connected Facebook account' : '' }}), otherwise you would lock yourself out; set a password first under <a href="#password" class="doc-link">Update Password</a>.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Google Calendar</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Authorises sync between Event Schedule and your Google Calendar. Connecting here does nothing on its own: sync is switched on per schedule, under <a href="{{ route('marketing.docs.creating_schedules') }}#integrations-google" class="doc-link">Integrations</a> in the schedule's settings. The schedule-wide, two-way sync is the owner's to set, because it runs on the owner's Google account. Every other member connects their own Google account here to send the schedule's events to a calendar of their own, so one shared schedule can reach several personal calendars.</p>
            </div>
        </div>

        <div class="doc-callout doc-callout-info mb-6">
            <div class="doc-callout-title">A recurring event syncs as one entry</div>
            <p>A synced calendar gets one entry per event date that Event Schedule pushes, not a repeating series: a recurring event arrives as a single entry on the date the series starts. Subscribe to the schedule's <a href="{{ route('marketing.docs.sharing') }}#calendar-feeds" class="doc-link">calendar feed</a> instead if you want each date of a recurring event in your calendar: it lists every date for the next 90 days and updates itself when dates change.</p>
        </div>
    </section>

    @if ($guideOutlook)
    <!-- Outlook Calendar -->
    <section id="microsoft" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" />
            </svg>
            Outlook Calendar
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The second section of the <strong class="text-gray-900 dark:text-white">Integrations</strong> entry, titled <strong class="text-gray-900 dark:text-white">Outlook Calendar</strong>; the line under Integrations calls it Outlook once it is connected. It connects your Outlook or Microsoft 365 account through the Microsoft Graph API. Once connected, <strong class="text-gray-900 dark:text-white">Disconnect</strong> asks you to confirm first: your events are kept, and sync stops.
        </p>

        <div class="doc-fields">
            <div class="doc-field">
                <h3 class="font-semibold text-gray-900 dark:text-white mb-2">Connecting</h3>
                <p class="text-sm text-gray-500 dark:text-gray-400">Click <strong class="text-gray-900 dark:text-white">Connect Outlook Calendar</strong> and approve the permissions on Microsoft. Changes then flow both ways: Microsoft notifies Event Schedule as they happen, and a catch-up sync runs every 15 minutes in case a notification is missed. Once connected, switch sync on for each schedule under <a href="{{ route('marketing.docs.creating_schedules') }}#integrations-microsoft" class="doc-link">Integrations</a>.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Selfhosted installations</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">The integration needs Microsoft app credentials on the server. Without them the section reads "Outlook Calendar is not configured on this server" and there is no connect button. See the <x-link href="{{ route('marketing.docs.selfhost.microsoft_calendar') }}">selfhosted Outlook setup guide</x-link>.</p>
            </div>
        </div>

        <div class="doc-callout doc-callout-tip">
            <div class="doc-callout-title">Teams meetings for online events</div>
            <p>Turn on <strong>Create Teams meetings for online events</strong> in a schedule's <a href="{{ route('marketing.docs.creating_schedules') }}#integrations-microsoft" class="doc-link">Outlook Calendar settings</a> to have a Microsoft Teams meeting created, and its join link saved to the event, when an online event syncs to Outlook.</p>
        </div>
    </section>
    @endif

    @if ($guideFacebook)
    <!-- Facebook Settings -->
    <section id="facebook" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M14.25 8.25h-1.5a1.5 1.5 0 0 0-1.5 1.5v11.25M9 13.5h6M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
            </svg>
            Facebook Settings
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The last section of the <strong class="text-gray-900 dark:text-white">Integrations</strong> entry. It links your Facebook account so you can log in with <strong class="text-gray-900 dark:text-white">Continue with Facebook</strong>. The section only appears when Facebook login is enabled on the installation. It is only for logging in: your events are not imported from or published to Facebook.
        </p>

        <div class="doc-fields">
            <div class="doc-field">
                <h3 class="font-semibold text-gray-900 dark:text-white mb-2">Connecting</h3>
                <p class="text-sm text-gray-500 dark:text-gray-400">Click <strong class="text-gray-900 dark:text-white">Connect Facebook Account</strong> and approve on Facebook. If you use Continue with Facebook on the login page and an account with your email already exists, you are asked to log in once the usual way; your Facebook account is linked as soon as you do.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Disconnecting</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400"><strong class="text-gray-900 dark:text-white">Disconnect</strong> is only available while you still have another way to log in: a password, or a connected Google account. Set a password first under <a href="#password" class="doc-link">Update Password</a> if Facebook is your only one.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Setting it up</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">Facebook login needs a Facebook app configured by whoever runs the installation. Without it there is no Facebook button or settings section. See <x-link href="{{ route('marketing.docs.saas.facebook_login') }}">Facebook login setup</x-link>.</p>
            </div>
        </div>
    </section>
    @endif

    <!-- Boosts (boost partners only) -->
    <section id="boosts" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.34 15.84c-.688-.06-1.386-.09-2.09-.09H7.5a4.5 4.5 0 110-9h.75c.704 0 1.402-.03 2.09-.09m0 9.18c.253.962.584 1.892.985 2.783.247.55.06 1.21-.463 1.511l-.657.38c-.551.318-1.26.117-1.527-.461a20.845 20.845 0 01-1.44-4.282m3.102.069a18.03 18.03 0 01-.59-4.59c0-1.586.205-3.124.59-4.59m0 9.18a23.848 23.848 0 018.835 2.535M10.34 6.66a23.847 23.847 0 008.835-2.535" />
            </svg>
            Boosts
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Shown only to an account set up as a boost partner: a network whose schedules boost under its own Facebook Page and Meta ad account.{{ $guideFacebook ? ' It is separate from the Facebook sign-in under Integrations.' : '' }} How the boosts themselves work is in <x-link href="{{ route('marketing.docs.boost') }}#partners">Boosting under your own Page</x-link>.
        </p>

        <div class="doc-fields">
            <div class="doc-field" id="boosts-account">
                <h3 class="font-semibold text-gray-900 dark:text-white mb-2">Page and ad account</h3>
                <p class="text-sm text-gray-500 dark:text-gray-400">Your Page and ad account must both be in a Meta Business portfolio (business.facebook.com): an ad account that is only in a personal Facebook profile cannot be shared. Follow the numbered steps to share them with our Meta Business, giving it <strong class="text-gray-900 dark:text-white">Manage campaigns</strong> on the ad account and <strong class="text-gray-900 dark:text-white">Ads</strong> access on the Page, then enter the two IDs (a number, <code class="doc-inline-code">act_</code> followed by the number, or the address copied from Facebook), and press <strong class="text-gray-900 dark:text-white">Save and check</strong>. Each check is listed with its result, with the fix when one fails, and <strong class="text-gray-900 dark:text-white">Check again</strong> runs them again once you have fixed something on Facebook. The status reads Waiting for confirmation until we confirm the IDs once, and you are emailed when that is done; requests approved and paid in the meantime start then. Where it is offered, you can sign in with Facebook instead and pick the Page and ad account from your own. <strong class="text-gray-900 dark:text-white">Disconnect</strong> stops your running boosts first, then removes the connection. The same block holds <strong class="text-gray-900 dark:text-white">How businesses pay you</strong>: a link or a contact shown to a business once you approve its boost.</p>
            </div>
            <div class="doc-field" id="boosts-card">
                <h3 class="font-semibold text-gray-900 dark:text-white mb-2">Fee card</h3>
                <p class="text-sm text-gray-500 dark:text-gray-400">The card our monthly fee is charged to: 20% of the previous month's actual ad spend. When a charge is declined we try the card again automatically for 7 days. A payment your bank asks you to confirm is not tried again on its own: open the statement and press <strong class="text-gray-900 dark:text-white">Pay now</strong> to confirm it. After you update the card, a declined statement is tried on the new card at the next daily charge.</p>
            </div>
        </div>
    </section>

    <!-- API Settings -->
    <section id="api" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M17.25 6.75L22.5 12l-5.25 5.25m-10.5 0L1.5 12l5.25-5.25m7.5-3l-4.5 16.5" />
            </svg>
            API Settings
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The first section of the <strong class="text-gray-900 dark:text-white">Developers</strong> entry. It issues the key that authenticates REST API requests for your account, and <strong class="text-gray-900 dark:text-white">View API Documentation</strong> beside its title opens the reference. The endpoints themselves are a <strong class="text-gray-900 dark:text-white">Pro</strong> feature: the key can be generated on any plan, but every call is checked against the schedule it touches and a schedule below Pro is refused. See the <a href="{{ route('marketing.docs.developer.api') }}" class="doc-link">API Reference</a> for the full endpoint list.
        </p>

        <x-doc-screenshot id="account-settings--developers" alt="The Developers tab of Settings: API Settings with the Enable API Access switch, then Webhooks with the Add Webhook form" />

        <div class="doc-fields">
            <div class="doc-field">
                <h3 class="font-semibold text-gray-900 dark:text-white mb-2">Enable API Access</h3>
                <p class="text-sm text-gray-500 dark:text-gray-400">A single toggle. Saving it on generates a key straight away. Saving it off deletes the key, so anything using it stops working immediately; the save asks you to confirm first.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">API Key</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">The full key is displayed exactly once, right after it is generated, next to a copy button. From then on the field shows dots and there is no way to reveal the key again, so store it somewhere safe the moment you create it. Send it as the <code class="doc-inline-code">X-API-Key</code> request header.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Expiry</h4>
                <p class="text-sm text-gray-500 dark:text-gray-400">A key is valid for one year from the day it is issued, and the date it runs out is shown under the key. Once it has passed, the section says so and the line under Developers in the list reads "API: Expired". After that requests are rejected as expired, and you get a fresh key by turning the toggle off and on again.</p>
            </div>
        </div>

        <div class="doc-callout doc-callout-warning">
            <div class="doc-callout-title">Treat the key like a password</div>
            <p>The key grants the same access to your account that you have. If you suspect it has leaked, turn the API off and on again: that deletes the old key and issues a new one, and the old key stops working at once.</p>
        </div>
    </section>

    <!-- Webhooks -->
    <section id="webhooks" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21L3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />
            </svg>
            Webhooks
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The second section of the <strong class="text-gray-900 dark:text-white">Developers</strong> entry. A webhook POSTs a JSON payload to a URL of yours whenever something happens in your schedules, such as a sale, a refund, an event change or a check-in. Webhooks are a <strong class="text-gray-900 dark:text-white">Pro</strong> feature: if none of your schedules are on Pro the section shows an upgrade notice, and activity on a schedule below Pro is never delivered. See the <a href="{{ route('marketing.docs.developer.webhooks') }}" class="doc-link">Webhook documentation</a> for payload formats and signature verification.
        </p>

        <h3 class="doc-subheading">Adding a webhook</h3>
        <ol class="doc-list doc-list-numbered mb-6">
            <li>Enter the <strong class="text-gray-900 dark:text-white">Webhook URL</strong> that should receive the requests.</li>
            <li>Add an optional <strong class="text-gray-900 dark:text-white">Description</strong> so you can tell endpoints apart in the list.</li>
            <li>Under <strong class="text-gray-900 dark:text-white">Event types</strong>, leave <strong class="text-gray-900 dark:text-white">All events</strong> switched on to receive everything, or switch it off and untick the types you do not want. Saving with none ticked also sends everything.</li>
            <li>Click <strong class="text-gray-900 dark:text-white">Add Webhook</strong>. The signing secret appears once at the top of the section with a copy button, and is never shown again.</li>
        </ol>

        <h3 class="doc-subheading">Managing webhooks</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Each saved webhook is one line with its description, URL and subscribed event types, and its actions beside it. With at least one webhook saved, the form for another is behind <strong class="text-gray-900 dark:text-white">+ Add Webhook</strong>.
        </p>
        <ul class="doc-list mb-6">
            <li><strong class="text-gray-900 dark:text-white">Disable</strong> or <strong class="text-gray-900 dark:text-white">Enable</strong> the endpoint. A webhook is marked Enabled or Disabled beside its name, and a disabled one receives nothing.</li>
            <li><strong class="text-gray-900 dark:text-white">Test</strong> sends a test ping to check the endpoint answers.</li>
            <li><strong class="text-gray-900 dark:text-white">Edit</strong> opens a panel to change the URL, description and event types, and holds the <strong class="text-gray-900 dark:text-white">Regenerate secret</strong> and <strong class="text-gray-900 dark:text-white">View recent deliveries</strong> links.</li>
            <li><strong class="text-gray-900 dark:text-white">Delete</strong>, at the end of the Edit panel, removes the endpoint after a confirmation.</li>
        </ul>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            <strong class="text-gray-900 dark:text-white">View recent deliveries</strong>, in a webhook's Edit panel, expands a log of the latest attempts, with the event type, the response status (or <code class="doc-inline-code">timeout</code>), how long the request took and when it ran. The row also shows when the endpoint last fired.
        </p>
    </section>

    <!-- Backup & Restore -->
    <section id="backup" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 6.375c0 2.278-3.694 4.125-8.25 4.125S3.75 8.653 3.75 6.375m16.5 0c0-2.278-3.694-4.125-8.25-4.125S3.75 4.097 3.75 6.375m16.5 0v11.25c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125V6.375m16.5 0v3.75m-16.5-3.75v3.75m16.5 0v3.75C20.25 16.153 16.556 18 12 18s-8.25-1.847-8.25-4.125v-3.75m16.5 0c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125" />
            </svg>
            Backup &amp; Restore
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-6">
            Export your schedules as a portable <code class="doc-inline-code">.zip</code> file, or restore one you exported earlier. A backup carries the schedule itself and its sub-schedules, and every event with its ticket types, promo codes, sales (installment plans and refunds included), agenda, polls, fan content, feedback, waitlist and interest list. It also carries the schedule's gift cards, appointment types, seating plans and newsletters, the text, contacts and links of its <a href="{{ route('marketing.docs.managing_schedules') }}#participants" class="doc-link">booking details</a> (restored as not on an event yet; their files and photos are not included), and optionally the images. Curator event sources are not included: add them again on the restored schedule. The section is the first of the <strong class="text-gray-900 dark:text-white">Data</strong> entry and has two rows that open in place, <strong class="text-gray-900 dark:text-white">Export</strong> and <strong class="text-gray-900 dark:text-white">Import</strong>. A row reads "In progress" while a job is running in it.
        </p>

        <h3 id="backup-export" class="doc-subheading">Exporting</h3>
        <ol class="doc-list doc-list-numbered mb-6">
            <li>Open the <strong class="text-gray-900 dark:text-white">Export</strong> row and review the schedule list. Every schedule you can edit is listed and all are selected, so clear the ones you do not want.</li>
            <li>Turn on <strong class="text-gray-900 dark:text-white">Include images</strong> to bundle profile images, flyers and photos. It is off by default and makes the file considerably larger.</li>
            <li>Click <strong class="text-gray-900 dark:text-white">Export</strong>. Progress is reported in place, item by item, and you can cancel while it runs.</li>
            <li>When it finishes, a <strong class="text-gray-900 dark:text-white">Download</strong> link appears. The link expires after 7 days. On installations that run a queue worker you also get an email when the export is ready.</li>
        </ol>

        <h3 id="backup-import" class="doc-subheading">Importing</h3>
        <ol class="doc-list doc-list-numbered mb-6">
            <li>Open the <strong class="text-gray-900 dark:text-white">Import</strong> row, choose a <code class="doc-inline-code">.zip</code> export and click <strong class="text-gray-900 dark:text-white">Upload</strong>.</li>
            <li>A preview lists each schedule in the file with its type, its event, ticket and sale counts and its date range. All are selected, so clear any you do not want.</li>
            <li>Click <strong class="text-gray-900 dark:text-white">Start Import</strong>. Imported schedules are always created as new schedules, so nothing you already have is overwritten.</li>
            <li>When it finishes you get a report per schedule, counting what was imported for each kind of record and listing any warnings, with a link to the new schedule. A gift card keeps its code unless another card on the site has it, usually because the schedule you exported is still there; it then gets a new code, and the report lists each old code beside its new one. On installations that run a queue worker the detailed report is also emailed to you.</li>
        </ol>

        <p class="text-gray-600 dark:text-gray-300 mb-4">
            On the hosted platform, exports leave out your email subscribers, newsletter recipient addresses, segment contacts and unsubscribe lists, and the Export row says so before you start.
        </p>

        <div class="doc-callout doc-callout-warning">
            <div class="doc-callout-title">Exports contain personal data</div>
            <p>Every export contains personal data, such as your ticket buyers' names and email addresses and the addresses on each event's waitlist and interest list, so store the files securely. On a selfhosted installation it also carries your email subscribers and newsletter contacts. To move a whole installation to another server, <code class="doc-inline-code">mysqldump</code> is a better tool than export and import.</p>
        </div>
    </section>

    <!-- Your Data -->
    <section id="your-data" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
            </svg>
            Your Data
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The second section of the <strong class="text-gray-900 dark:text-white">Data</strong> entry, titled <strong class="text-gray-900 dark:text-white">Your data</strong>. <strong class="text-gray-900 dark:text-white">Download my data</strong> prepares a copy of the personal data held about your account and its email address in the background, and emails you a link to it, valid for seven days. It covers your profile, the schedules you belong to, tickets and bookings you made (including ones bought before you had an account), schedules you follow or get emails from, newsletters you received with whether you opened them, comments, photos and videos you posted, support chats, and the security log of your account. It is one JSON file, which a text editor can open and other services can import. Your schedules' own content and images are not in it: those are in each schedule's <a href="#backup" class="doc-link">backup</a>. The link is sent by email only, so the button is not offered on an install that cannot send email.
        </p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            It is not a backup of your schedules: for their events, settings and audience, use <a href="#backup" class="doc-link">Backup &amp; Restore</a>.
        </p>
    </section>

    <!-- Delete Account -->
    <section id="delete-account" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
            </svg>
            Delete Account
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The last section of the <strong class="text-gray-900 dark:text-white">Data</strong> entry. It permanently deletes your account and everything attached to it, and says so above the button. That means:
        </p>
        <ul class="doc-list mb-6">
            <li>Your user account, profile and profile image</li>
            <li>Every schedule you own, with its events, tickets and sales</li>
            <li>Comments, photos and videos you posted while signed in (on ones you posted without signing in, your email address is removed), your follows and email sign-ups, and any waitlist entry or request for event updates under your address</li>
            <li>Connections to linked services such as Stripe and Google, including any calendar sync they were running; Event Schedule also asks Google to revoke its access</li>
            <li>Any paid plan on those schedules, which is cancelled immediately rather than at the end of the billing period. The rest of the period is not refunded, and both the section and the confirmation dialog warn you when you have a paid plan</li>
        </ul>

        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Some records stay, because they belong to other people or are needed to honor your choices. Tickets, bookings and gift cards you bought stay in the organizer's records, under the name and email you used. Events and newsletters you created on a schedule someone else owns stay on that schedule, handed to its owner. A schedule keeps its record of the newsletters it sent you, with whether you opened them, and any mailing list an organizer imported your address into. An unsubscribe is kept, so that schedule cannot email you again. The security log keeps its entries for up to 90 days, no longer linked to the account.
        </p>

        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Clicking <strong class="text-gray-900 dark:text-white">Delete Account</strong> opens a confirmation dialog with an optional <strong class="text-gray-900 dark:text-white">Why are you leaving?</strong> box. On eventschedule.com, anything you write there is emailed to the Event Schedule team as feedback and helps us improve the platform. Before that, download anything you want to keep, for example with <a href="#your-data" class="doc-link">Download my data</a> and <a href="#backup" class="doc-link">Backup &amp; Restore</a>.
        </p>

        <div class="doc-callout doc-callout-warning mb-6">
            <div class="doc-callout-title">Deletion cannot be undone</div>
            <p>Deletion is permanent. If your account has a password you are asked to type it in the dialog to confirm; accounts that only sign in with Google{{ $guideFacebook ? ' or Facebook' : '' }} confirm without one.</p>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">
            On a selfhosted installation the section is hidden from administrators, so that the installation always keeps one. Every other user can delete their own account here.
        </p>
    </section>

    <!-- App Update (Selfhosted) -->
    <section id="app-update" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.324.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.24-.438.613-.431.992a6.759 6.759 0 010 .255c-.007.378.138.75.43.99l1.005.828c.424.35.534.954.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.57 6.57 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.28c-.09.543-.56.941-1.11.941h-2.594c-.55 0-1.02-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613.43-.992a6.932 6.932 0 010-.255c.007-.378-.138-.75-.43-.99l-1.004-.828a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.087.22-.128.332-.183.582-.495.644-.869l.214-1.281z" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
            </svg>
            App Update
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            <strong class="text-gray-900 dark:text-white">App Update</strong> is the last entry in the list, and only on a selfhosted installation, for its administrators. Its line says the installed version, or "Update available" with the version that is waiting. The section shows the <strong class="text-gray-900 dark:text-white">Installed Version</strong> next to the <strong class="text-gray-900 dark:text-white">Latest Version</strong> published on GitHub, and when that was last looked up; <strong class="text-gray-900 dark:text-white">Check for updates</strong> looks again. If they match it simply says you are up to date. If they differ, an <strong class="text-gray-900 dark:text-white">Update</strong> button downloads and applies the new release, after a confirmation. <strong class="text-gray-900 dark:text-white">What's new</strong> shows the release notes of the waiting version, and of each one between it and yours. If GitHub cannot be reached, the section says so and offers no button.
        </p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            An update can take a few minutes. The section shows each step as it happens, with how much has been downloaded, and then the version you are on now, or why the update stopped. It runs to the end even if you leave the page, and the section picks it up again when you come back; while one is running, no second update is offered. You can also run <code class="doc-inline-code">php artisan app:update</code> from the command line. If the website cannot write to every file of the app, the section says so before anything is downloaded and, in place of the button, gives an administrator two commands to copy: one hands the app's files to the user the website runs as, the other updates on the server as root and sets the file permissions again. The section checks the files again every five minutes, or straight away with <strong class="text-gray-900 dark:text-white">Check again</strong>. Anything else that would stop the update is said in the same place: a newer PHP than the server runs, too little disk space, or an install that is updated with git or Docker (see <a href="{{ route('marketing.docs.selfhost.installation') }}#updating" class="doc-link">Keeping the Install Up to Date</a>).
        </p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            <strong class="text-gray-900 dark:text-white">Email me when an update is available</strong>, at the end of the section, is on to begin with: you get one email for each new version, at your account's address. Each administrator has their own switch. It starts off for an account that has turned <strong class="text-gray-900 dark:text-white">Email updates</strong> off in its profile, and nothing is sent by an install whose <a href="{{ route('marketing.docs.selfhost.email') }}" class="doc-link">email</a> is not set up.
        </p>
        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Who sees it</div>
            <p>This section never appears on eventschedule.com, where everyone is always on the latest version automatically. On a selfhosted site it is for the site's administrators, so a user cannot update the whole installation. A very old install that has no administrator account at all still shows it to every signed-in user.</p>
            <p class="mt-3">Instance admins have the same panel at <strong class="text-gray-900 dark:text-white">Admin &rarr; System &rarr; App Update</strong> (the System tab, then App Update in the row under it), with a badge on the sidebar's Admin link and on the System tab when a release is waiting. Either way, <code class="doc-inline-code">php artisan app:update</code> does the same job from the command line and works even when neither screen is available.</p>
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
            <li><a href="{{ route('marketing.docs.getting_started') }}" class="doc-link">Getting Started</a> - Set up your first schedule</li>
            <li><a href="{{ route('marketing.docs.tickets') }}" class="doc-link">Selling Tickets</a> - Choose a payment method per event once one is connected</li>
            <li><a href="{{ route('marketing.docs.creating_schedules') }}" class="doc-link">Advanced Schedule Settings</a> - Per-schedule calendar sync, sending address and other integrations</li>
            <li><a href="{{ route('marketing.docs.developer.api') }}" class="doc-link">API Reference</a> - Full API documentation for developers</li>
            <li><a href="{{ route('marketing.docs.developer.webhooks') }}" class="doc-link">Webhooks</a> - Payload formats and signature verification</li>
        </ul>
    </section>


    <x-slot:schema>
        <script type="application/ld+json" {!! nonce_attr() !!}>
        {
            "@context": "https://schema.org",
            "@type": "HowTo",
            "name": "How to Configure Your Account Settings",
            "description": "Manage your profile, payment methods, API access, and connected services in Event Schedule.",
            "totalTime": "PT10M",
            "step": [
                {
                    "@type": "HowToStep",
                    "name": "Access Account Settings",
                    "text": "Navigate to Settings from the main navigation to access your account configuration.",
                    "url": "{{ url(route('marketing.docs.account_settings')) }}#profile"
                },
                {
                    "@type": "HowToStep",
                    "name": "Update Profile Information",
                    "text": "Configure your name, email, timezone, language, and profile image.",
                    "url": "{{ url(route('marketing.docs.account_settings')) }}#profile"
                },
                {
                    "@type": "HowToStep",
                    "name": "Configure Payment Methods",
                    "text": "Connect Stripe, PayPal, Invoice Ninja, Payfast or Razorpay, or set a payment link, to start selling tickets.",
                    "url": "{{ url(route('marketing.docs.account_settings')) }}#payments"
                },
                {
                    "@type": "HowToStep",
                    "name": "Connect Google Services",
                    "text": "Link your Google account and enable Google Calendar sync for two-way event synchronization.",
                    "url": "{{ url(route('marketing.docs.account_settings')) }}#google"
                }
            ]
        }
        </script>
    </x-slot:schema>
</x-docs-page>
