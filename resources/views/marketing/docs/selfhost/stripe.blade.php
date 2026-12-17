<x-docs-page
    key="selfhost/stripe"
    title="Stripe, PayPal, Payfast, Razorpay on Selfhost - Event Schedule"
    heading="Stripe, PayPal, Payfast and Razorpay"
    description="Set up Stripe, PayPal, Payfast or Razorpay to sell tickets on a selfhosted Event Schedule install, refund from the Sales page, and run Connect and Cashier for SaaS."
    lede="A selfhosted install takes card payments through Stripe with one set of platform keys, and can switch PayPal, Payfast or Razorpay on for everyone the same way. A SaaS operator needs two Stripe integrations: Connect for ticket sales and Cashier for plan subscriptions."
>
    <x-slot:toc>
        <x-doc-nav-link href="#overview">Overview</x-doc-nav-link>
        <x-doc-nav-group label="Choose Your Setup" href="#choose-setup">
            <x-doc-nav-link href="#selfhosted-users">Selfhosted Users</x-doc-nav-link>
            <x-doc-nav-link href="#saas-operators">SaaS Operators</x-doc-nav-link>
        </x-doc-nav-group>
        <x-doc-nav-link href="#invoice-ninja">Invoice Ninja</x-doc-nav-link>
        <x-doc-nav-link href="#paypal">PayPal</x-doc-nav-link>
        <x-doc-nav-link href="#payfast">Payfast</x-doc-nav-link>
        <x-doc-nav-link href="#razorpay">Razorpay</x-doc-nav-link>
        <x-doc-nav-link href="#default-payment-method">Default payment method</x-doc-nav-link>
        <x-doc-nav-link href="#refunds">Refunds</x-doc-nav-link>
        <x-doc-nav-link href="#testing">Testing</x-doc-nav-link>
        <x-doc-nav-link href="#troubleshooting">Troubleshooting</x-doc-nav-link>
        <x-doc-nav-link href="#security">Security</x-doc-nav-link>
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
        <p class="text-gray-600 dark:text-gray-300 mb-4">Ticket payments in Event Schedule run through <strong class="text-gray-900 dark:text-white">Stripe Checkout</strong>: the buyer pays on Stripe's own hosted page, Stripe calls a webhook back, and the sale is marked paid. What you have to configure depends on who collects the money - one account for the whole install, or a separate account per event owner.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-6">The same keys and the same webhook endpoint also cover <a href="{{ route('marketing.docs.gift_cards') }}" class="doc-link">gift card</a> purchases, paid <a href="{{ route('marketing.docs.appointments') }}" class="doc-link">appointment bookings</a> and <a href="{{ route('marketing.docs.tickets') }}#installments" class="doc-link">installment plans</a>, so you only set this up once. <a href="#paypal" class="doc-link">PayPal</a>, <a href="#payfast" class="doc-link">Payfast</a> and <a href="#razorpay" class="doc-link">Razorpay</a>, further down, take ticket orders and paid appointments.</p>

        <p class="text-gray-600 dark:text-gray-300 mb-6"><strong class="text-gray-900 dark:text-white">There are no platform fees.</strong> Event Schedule never takes a cut of a ticket sale. The Checkout Session is created without an application fee or a transfer, so the full amount lands in the account that took the payment: the one named in your <code class="doc-inline-code">.env</code> on a selfhosted install, or the seller's own connected account under Connect. Stripe's own processing fee is the only deduction.</p>

        <div class="doc-callout doc-callout-tip">
            <div class="doc-callout-title">Recommended: Stripe behind Invoice Ninja</div>
            <p>Stripe is not the only option. If you want proper invoices, payment reminders and financial reporting on top of card processing, connect <a href="https://invoiceninja.com" target="_blank" rel="noopener noreferrer" class="doc-link">Invoice Ninja</a> instead and add Stripe as a gateway inside it. Buyers still pay by card; the paperwork lives in Invoice Ninja. See <a href="#invoice-ninja" class="doc-link">Invoice Ninja</a> below.</p>
        </div>

        <h3 class="doc-subheading">Where the payment method is chosen</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Server configuration only makes Stripe <em>available</em>. Each event still picks one payment method on the event form, in the <strong class="text-gray-900 dark:text-white">Payment</strong> row of its <strong class="text-gray-900 dark:text-white">Tickets</strong> tab: Cash, Stripe, Invoice Ninja, Payment Link, Payfast, PayPal or Razorpay. Only the methods that are connected, and that can settle the event's currency, are listed. The seven options are described on the <a href="{{ route('marketing.docs.tickets') }}#payment" class="doc-link">Tickets</a> page.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-6">Each person's own connections live in <strong class="text-gray-900 dark:text-white">Settings</strong>, on the <strong class="text-gray-900 dark:text-white">Payment Methods</strong> tab. It lists one row per method (Stripe, Invoice Ninja, Payment Link, Payfast, PayPal, Razorpay), each saying whether it is connected, and a row opens in place to show its details. Payment Link needs no server setup at all: each user enters the address of their own payment page in that row.</p>

        <div class="doc-callout doc-callout-plan">
            <div class="doc-callout-title">Plan requirement</div>
            <p>On eventschedule.com, a ticket that carries a price needs <strong>Pro</strong> or <strong>Enterprise</strong>. Free registration and a ticket type at no charge are unlimited on the <strong>Free</strong> plan, and scanning any ticket at the door is free there too. The rest of the selling kit is Pro as well: the live check-in dashboard, promo codes, add-ons, the ticket waitlist, installment plans, passes, gift cards and the ticket widget embed.</p>
            <p class="mt-2">A selfhosted install resolves to the Enterprise tier, so nothing on this page is plan-gated on your own server.</p>
        </div>
    </section>

    <!-- Choose Your Setup -->
    <section id="choose-setup" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 6.75h12M8.25 12h12M8.25 17.25h12M3.75 6.75h.007v.008H3.75V6.75zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zM3.75 12h.007v.008H3.75V12zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm-.375 5.25h.007v.008H3.75v-.008zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z" />
            </svg>
            Choose Your Setup
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-6">Find your setup type and follow the corresponding guide:</p>

        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>You are...</th>
                        <th>Money flows to...</th>
                        <th>Follow this guide</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Running your <strong class="text-gray-900 dark:text-white">own Event Schedule instance</strong> for your organization</td>
                        <td>The one Stripe account named in your <code class="doc-inline-code">.env</code></td>
                        <td><a href="#selfhosted-users" class="doc-link">Selfhosted Users</a></td>
                    </tr>
                    <tr>
                        <td>Running a <strong class="text-gray-900 dark:text-white">white-label SaaS</strong> platform</td>
                        <td>Each customer's own connected Stripe account, plus your account for plan subscriptions</td>
                        <td><a href="#saas-operators" class="doc-link">SaaS Operators</a></td>
                    </tr>
                    <tr>
                        <td>Using <strong class="text-gray-900 dark:text-white">eventschedule.com</strong> (nothing to install)</td>
                        <td>Your own connected Stripe account</td>
                        <td>No server setup. Connect Stripe in <a href="{{ route('marketing.docs.account_settings') }}#payments" class="doc-link">Settings &rarr; Payment Methods</a></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <h3 class="doc-subheading">Which one am I?</h3>
        <ul class="doc-list mb-6">
            <li>Will several people each need to be paid into <strong class="text-gray-900 dark:text-white">their own</strong> Stripe account? You are a SaaS operator.</li>
            <li>Should every ticket sold anywhere on the install settle into <strong class="text-gray-900 dark:text-white">one</strong> account you control? You are a selfhosted user.</li>
        </ul>
        <p class="text-gray-600 dark:text-gray-300 mb-6">On a selfhosted install you can skip <a href="#saas-operators" class="doc-link">For SaaS Operators</a>: after Stripe, go on to <a href="#invoice-ninja" class="doc-link">Invoice Ninja</a>, <a href="#paypal" class="doc-link">PayPal</a>, <a href="#payfast" class="doc-link">Payfast</a> or <a href="#razorpay" class="doc-link">Razorpay</a> if you need them.</p>

        <div class="doc-callout doc-callout-warning">
            <div class="doc-callout-title">Stripe Connect needs hosted mode</div>
            <p>Connect is only used when <code class="doc-inline-code">IS_HOSTED=true</code>. On a plain selfhosted install every ticket charge is created with your platform keys, even if a user has linked a Stripe account of their own, so per-owner payouts are a SaaS-operator setup rather than a selfhost one.</p>
        </div>
    </section>

    <!-- Selfhosted Users -->
    <section id="selfhosted-users" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 17.25v-.228a4.5 4.5 0 00-.12-1.03l-2.268-9.64a3.375 3.375 0 00-3.285-2.602H7.923a3.375 3.375 0 00-3.285 2.602l-2.268 9.64a4.5 4.5 0 00-.12 1.03v.228m19.5 0a3 3 0 01-3 3H5.25a3 3 0 01-3-3m19.5 0a3 3 0 00-3-3H5.25a3 3 0 00-3 3m16.5 0h.008v.008h-.008v-.008zm-3 0h.008v.008h-.008v-.008z" />
            </svg>
            For Selfhosted Users
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-6">If you're running your own Event Schedule instance for your organization, venue, or community, all ticket revenue from all events on the instance goes to a single Stripe account that you control. Event creators don't need Stripe accounts of their own, and there is nothing for them to connect.</p>

        <ol class="doc-steps">
            <li class="doc-step">
        <h4 class="doc-step-title">Get your Stripe API keys</h4>
        <ol class="doc-list doc-list-numbered">
            <li>Go to the <a href="https://dashboard.stripe.com/" target="_blank" rel="noopener noreferrer" class="doc-link">Stripe Dashboard</a></li>
            <li>Open <strong class="text-gray-900 dark:text-white">Developers</strong> &rarr; <strong class="text-gray-900 dark:text-white">API keys</strong></li>
            <li>Note your <strong class="text-gray-900 dark:text-white">Publishable key</strong> and <strong class="text-gray-900 dark:text-white">Secret key</strong></li>
        </ol>
            </li>
            <li class="doc-step">
        <h4 class="doc-step-title">Configure environment variables</h4>
        <p>Add these to your <code class="doc-inline-code">.env</code> file:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>.env</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code><span class="code-comment"># Stripe Direct Payments (selfhosted)</span>
<span class="code-variable">STRIPE_PLATFORM_KEY</span>=<span class="code-string">pk_live_your_publishable_key</span>
<span class="code-variable">STRIPE_PLATFORM_SECRET</span>=<span class="code-string">sk_live_your_secret_key</span>
<span class="code-variable">STRIPE_PLATFORM_WEBHOOK_SECRET</span>=<span class="code-string">whsec_your_webhook_secret</span></code></pre>
        </div>

        <ul class="doc-list mb-6">
            <li><code class="doc-inline-code">STRIPE_PLATFORM_SECRET</code>: Your secret key (starts with <code class="doc-inline-code">sk_live_</code> or <code class="doc-inline-code">sk_test_</code>). This is the value that switches Stripe on: with it set, Stripe becomes an available payment method for every event owner on the install.</li>
            <li><code class="doc-inline-code">STRIPE_PLATFORM_KEY</code>: Your publishable key (starts with <code class="doc-inline-code">pk_live_</code> or <code class="doc-inline-code">pk_test_</code>). Ticket checkout happens on Stripe's hosted page and does not need it. The in-app card forms that read it, for plan subscriptions, paid boosts and on-network promotions, all belong to a <a href="#saas-operators" class="doc-link">SaaS setup</a>. Set it anyway: the Stripe row in Settings asks for both keys.</li>
            <li><code class="doc-inline-code">STRIPE_PLATFORM_WEBHOOK_SECRET</code>: Webhook signing secret (next step)</li>
        </ul>

        <p>If you cache your configuration, run <code class="doc-inline-code">php artisan config:clear</code> after editing <code class="doc-inline-code">.env</code> so the new values are picked up.</p>
            </li>
            <li class="doc-step">
        <h4 class="doc-step-title">Set up the webhook</h4>
        <ol class="doc-list doc-list-numbered">
            <li>In Stripe Dashboard, go to <strong class="text-gray-900 dark:text-white">Developers</strong> &rarr; <strong class="text-gray-900 dark:text-white">Webhooks</strong></li>
            <li>Click <strong class="text-gray-900 dark:text-white">Add endpoint</strong></li>
            <li>Set URL to: <code class="doc-inline-code">https://yourdomain.com/stripe/webhook</code></li>
            <li>Select event: <code class="doc-inline-code">checkout.session.completed</code></li>
            <li>Save and copy the <strong class="text-gray-900 dark:text-white">Signing secret</strong> to <code class="doc-inline-code">STRIPE_PLATFORM_WEBHOOK_SECRET</code></li>
        </ol>

        <div class="doc-callout doc-callout-warning">
            <div class="doc-callout-title">Important: webhook event and secret</div>
            <p>Select <code class="doc-inline-code">checkout.session.completed</code>. That is different from a SaaS Connect setup, which uses <code class="doc-inline-code">payment_intent.succeeded</code>.</p>
            <p class="mt-2">The signing secret is not optional. Until <code class="doc-inline-code">STRIPE_PLATFORM_WEBHOOK_SECRET</code> is set, every call to <code class="doc-inline-code">/stripe/webhook</code> is rejected with <code class="doc-inline-code">400 Invalid signature</code> and no sale is ever marked paid.</p>
        </div>
            </li>
            <li class="doc-step">
        <h4 class="doc-step-title">Sell an event's tickets through Stripe</h4>
        <ol class="doc-list doc-list-numbered">
            <li>Open <strong class="text-gray-900 dark:text-white">Settings</strong> and its <strong class="text-gray-900 dark:text-white">Payment Methods</strong> tab. The <strong class="text-gray-900 dark:text-white">Stripe</strong> row should say <strong class="text-gray-900 dark:text-white">Connected</strong>, and reads "Stripe is configured" when you open it. There is nothing to press: the row only reports what is in <code class="doc-inline-code">.env</code>.</li>
            <li>Edit an event and open its <strong class="text-gray-900 dark:text-white">Tickets</strong> tab, then press <strong class="text-gray-900 dark:text-white">Sell tickets</strong> rather than Free registration or Tickets elsewhere.</li>
            <li>Open the <strong class="text-gray-900 dark:text-white">Payment</strong> row, set <strong class="text-gray-900 dark:text-white">Payment Method</strong> to <strong class="text-gray-900 dark:text-white">Stripe</strong> and pick the <strong class="text-gray-900 dark:text-white">Currency</strong> the tickets are priced in.</li>
            <li>Add your ticket types and save. Payments automatically use your platform Stripe account.</li>
        </ol>
            </li>
        </ol>

        <h3 id="how-checkout-works" class="doc-subheading">How Checkout Works</h3>
        <ol class="doc-list doc-list-numbered mb-6">
            <li>The buyer selects tickets and fills out the checkout form</li>
            <li>Event Schedule creates a Stripe Checkout Session on your platform account, tagged with the sale ID</li>
            <li>The buyer completes payment on Stripe's hosted page</li>
            <li>Stripe calls <code class="doc-inline-code">/stripe/webhook</code>; Event Schedule verifies the signature, checks the amount charged against the amount owed, and marks the sale paid</li>
            <li>The buyer is emailed their tickets, with a QR code for check-in</li>
        </ol>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Amounts are verified, not trusted</div>
            <p>If the amount Stripe reports differs from the order total by more than one cent, the sale is <strong>not</strong> marked paid. It is flagged <code class="doc-inline-code">amount_mismatch</code> instead, and the mismatch is written to your application log for you to reconcile by hand.</p>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-6">Gift card purchases, paid appointment bookings and installment plans use exactly the same keys and the same endpoint, so none of them needs extra configuration. An installment plan takes its first payment at checkout and charges the rest to the saved card from an hourly scheduled job, so it depends on the <a href="{{ route('marketing.docs.selfhost.installation') }}#cron" class="doc-link">cron entry</a>.</p>
    </section>

    <!-- SaaS Operators -->
    <section id="saas-operators" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 21a9.004 9.004 0 008.716-6.747M12 21a9.004 9.004 0 01-8.716-6.747M12 21c2.485 0 4.5-4.03 4.5-9S14.485 3 12 3m0 18c-2.485 0-4.5-4.03-4.5-9S9.515 3 12 3m0 0a8.997 8.997 0 017.843 4.582M12 3a8.997 8.997 0 00-7.843 4.582m15.686 0A11.953 11.953 0 0112 10.5c-2.998 0-5.74-1.1-7.843-2.918m15.686 0A8.959 8.959 0 0121 12c0 .778-.099 1.533-.284 2.253m0 0A17.919 17.919 0 0112 16.5c-3.162 0-6.133-.815-8.716-2.247m0 0A9.015 9.015 0 013 12c0-1.605.42-3.113 1.157-4.418" />
            </svg>
            For SaaS Operators
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-6">If you're running your own white-label SaaS platform (like eventschedule.com but with your own branding), you need two Stripe integrations, and both require <code class="doc-inline-code">IS_HOSTED=true</code>. The rest of the SaaS setup, including domains and plan limits, is covered in the <a href="{{ route('marketing.docs.saas.setup') }}#stripe" class="doc-link">SaaS setup guide</a>.</p>

        <div class="doc-fields doc-fields--2">
            <div class="doc-field">
                <h3 class="font-semibold text-gray-900 dark:text-white mb-2">Stripe Connect</h3>
                <p class="text-gray-600 dark:text-gray-400 text-sm">So your event creator customers can connect their Stripe accounts and receive ticket payments directly. You never hold their ticket money.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Laravel Cashier</h4>
                <p class="text-gray-600 dark:text-gray-400 text-sm">To charge your customers for Pro and Enterprise plans (the money you make as the platform operator), billed to your own account.</p>
            </div>
        </div>

        <!-- Part A: Stripe Connect -->
        <h3 id="stripe-connect" class="doc-subheading">Part A: Stripe Connect (ticket sales)</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-6">Lets your event creators receive payments for their own ticket sales.</p>

        <ol class="doc-steps">
            <li class="doc-step">
        <h4 class="doc-step-title">Enable Stripe Connect</h4>
        <ol class="doc-list doc-list-numbered">
            <li>Go to the <a href="https://dashboard.stripe.com/" target="_blank" rel="noopener noreferrer" class="doc-link">Stripe Dashboard</a></li>
            <li>Open <strong class="text-gray-900 dark:text-white">Settings</strong> &rarr; <strong class="text-gray-900 dark:text-white">Connect</strong></li>
            <li>Enable Connect for your platform</li>
            <li>Configure your branding and platform profile. Event Schedule creates the connected account for the user and sends them through Stripe's own hosted onboarding, so your branding is what they see.</li>
            <li>Get your API keys from <strong class="text-gray-900 dark:text-white">Developers</strong> &rarr; <strong class="text-gray-900 dark:text-white">API keys</strong></li>
        </ol>
            </li>
            <li class="doc-step">
        <h4 class="doc-step-title">Set the environment variables</h4>
        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>.env</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code><span class="code-comment"># Stripe Connect (for event creators to receive ticket payments)</span>
<span class="code-variable">STRIPE_KEY</span>=<span class="code-string">sk_live_your_stripe_secret_key</span>
<span class="code-variable">STRIPE_WEBHOOK_SECRET</span>=<span class="code-string">whsec_your_connect_webhook_secret</span></code></pre>
        </div>

        <ul class="doc-list">
            <li><code class="doc-inline-code">STRIPE_KEY</code>: Your platform's Stripe <strong class="text-gray-900 dark:text-white">secret</strong> key, despite the name. It is the key every Connect call is made with.</li>
            <li><code class="doc-inline-code">STRIPE_WEBHOOK_SECRET</code>: Signing secret of the Connect webhook endpoint (next step)</li>
        </ul>
            </li>
            <li class="doc-step">
        <h4 class="doc-step-title">Add the Connect webhook</h4>
        <ol class="doc-list doc-list-numbered">
            <li>Go to <strong class="text-gray-900 dark:text-white">Developers</strong> &rarr; <strong class="text-gray-900 dark:text-white">Webhooks</strong></li>
            <li>Click <strong class="text-gray-900 dark:text-white">Add endpoint</strong> and choose to listen to events on <strong class="text-gray-900 dark:text-white">connected accounts</strong>, since the charges are created on your customers' accounts rather than yours</li>
            <li>Set URL to: <code class="doc-inline-code">https://yourdomain.com/stripe/webhook</code></li>
            <li>Select event: <code class="doc-inline-code">payment_intent.succeeded</code></li>
            <li>Save and copy the signing secret to <code class="doc-inline-code">STRIPE_WEBHOOK_SECRET</code></li>
        </ol>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">One endpoint, two secrets</div>
            <p><code class="doc-inline-code">/stripe/webhook</code> tries the Connect secret first and the platform secret second, so the same URL serves both. Event Schedule then checks that the secret matches the kind of sale: a Connect sale confirmed with the platform key, or a direct sale confirmed with the Connect key, is logged and ignored rather than marked paid.</p>
        </div>
            </li>
        </ol>

        <h3 id="connect-creators" class="doc-subheading">What your event creators do</h3>
        <ol class="doc-list doc-list-numbered mb-6">
            <li>Open <strong class="text-gray-900 dark:text-white">Settings</strong>, go to the <strong class="text-gray-900 dark:text-white">Payment Methods</strong> tab and open the <strong class="text-gray-900 dark:text-white">Stripe</strong> row</li>
            <li>Click <strong class="text-gray-900 dark:text-white">Connect Stripe</strong></li>
            <li>Complete Stripe's onboarding</li>
            <li>They return to your platform. The row shows their Stripe business name marked <strong class="text-gray-900 dark:text-white">Connected</strong>, with a <strong class="text-gray-900 dark:text-white">Disconnect</strong> link, and Stripe becomes selectable as an event payment method</li>
        </ol>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Stripe only becomes selectable once Stripe reports that charges are enabled, and the app asks Stripe that question at one moment: when the user returns from onboarding. If Stripe is still verifying them then, the row shows the account ID marked <strong class="text-gray-900 dark:text-white">Setup not finished</strong> with <strong class="text-gray-900 dark:text-white">Connect Stripe</strong> still under it, and the <strong class="text-gray-900 dark:text-white">Payment</strong> row of the event's Tickets tab shows a "Stripe is verifying your details" notice. Nothing checks again in the background, so once Stripe has finished they press <strong class="text-gray-900 dark:text-white">Connect Stripe</strong> a second time to be sent through Stripe and back.</p>

        <h3 class="doc-subheading">Connect API Endpoints</h3>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Endpoint</th>
                        <th>Description</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><code class="doc-inline-code">GET /stripe/link</code></td>
                        <td>Start Stripe Connect onboarding (signed in)</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">GET /stripe/complete</code></td>
                        <td>Complete onboarding callback (signed in)</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">POST /stripe/unlink</code></td>
                        <td>Disconnect Stripe account (signed in)</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">POST /stripe/webhook</code></td>
                        <td>Handle <code class="doc-inline-code">payment_intent.succeeded</code> and <code class="doc-inline-code">checkout.session.completed</code></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Part B: Laravel Cashier -->
        <h3 id="cashier" class="doc-subheading">Part B: Laravel Cashier (subscription billing)</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-6">Charges your customers for Pro and Enterprise plans on your own Stripe account. They subscribe from the <strong class="text-gray-900 dark:text-white">Plan</strong> tab of a schedule, which exists only in hosted mode: <strong class="text-gray-900 dark:text-white">Upgrade to Pro</strong> appears there once <code class="doc-inline-code">STRIPE_PLATFORM_KEY</code> is set, and <strong class="text-gray-900 dark:text-white">Manage Subscription</strong> opens Stripe's customer portal.</p>

        <ol class="doc-steps">
            <li class="doc-step">
        <h4 class="doc-step-title">Create the subscription products</h4>
        <ol class="doc-list doc-list-numbered">
            <li>In Stripe Dashboard, go to <strong class="text-gray-900 dark:text-white">Products</strong> &rarr; <strong class="text-gray-900 dark:text-white">Add product</strong></li>
            <li>Create a <strong class="text-gray-900 dark:text-white">Pro</strong> product with two recurring prices, one monthly and one yearly</li>
            <li>Optionally create an <strong class="text-gray-900 dark:text-white">Enterprise</strong> product the same way. The Enterprise tier is hidden from the subscribe page unless both of its price IDs are configured.</li>
            <li>Note each <strong class="text-gray-900 dark:text-white">Price ID</strong> (starts with <code class="doc-inline-code">price_</code>)</li>
        </ol>
            </li>
            <li class="doc-step">
        <h4 class="doc-step-title">Set the environment variables</h4>
        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>.env</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code><span class="code-comment"># Laravel Cashier (for subscription billing)</span>
<span class="code-variable">STRIPE_PLATFORM_KEY</span>=<span class="code-string">pk_live_your_publishable_key</span>
<span class="code-variable">STRIPE_PLATFORM_SECRET</span>=<span class="code-string">sk_live_your_secret_key</span>
<span class="code-variable">STRIPE_PLATFORM_WEBHOOK_SECRET</span>=<span class="code-string">whsec_your_subscription_webhook_secret</span>
<span class="code-variable">STRIPE_PRICE_MONTHLY</span>=<span class="code-string">price_monthly_price_id</span>
<span class="code-variable">STRIPE_PRICE_YEARLY</span>=<span class="code-string">price_yearly_price_id</span></code></pre>
        </div>

        <ul class="doc-list">
            <li><code class="doc-inline-code">STRIPE_PLATFORM_KEY</code>: Publishable key for your platform, used by the card form on the subscribe page</li>
            <li><code class="doc-inline-code">STRIPE_PLATFORM_SECRET</code>: Secret key for your platform</li>
            <li><code class="doc-inline-code">STRIPE_PLATFORM_WEBHOOK_SECRET</code>: Signing secret of the subscription webhook endpoint</li>
            <li><code class="doc-inline-code">STRIPE_PRICE_MONTHLY</code> and <code class="doc-inline-code">STRIPE_PRICE_YEARLY</code>: Pro price IDs</li>
            <li><code class="doc-inline-code">STRIPE_ENTERPRISE_PRICE_MONTHLY</code> and <code class="doc-inline-code">STRIPE_ENTERPRISE_PRICE_YEARLY</code>: Enterprise price IDs. Leave both unset to sell Pro only.</li>
            <li><code class="doc-inline-code">STRIPE_PRICE_MONTHLY_AMOUNT</code>, <code class="doc-inline-code">STRIPE_PRICE_YEARLY_AMOUNT</code>, <code class="doc-inline-code">STRIPE_ENTERPRISE_PRICE_MONTHLY_AMOUNT</code> and <code class="doc-inline-code">STRIPE_ENTERPRISE_PRICE_YEARLY_AMOUNT</code>: the amounts <em>displayed</em> in the app. They are labels only, so set them to match your Stripe prices or your pages will show the defaults of 5, 50, 15 and 150. A site admin can override all four in the <strong class="text-gray-900 dark:text-white">Plan pricing</strong> card of the admin panel's <a href="{{ route('marketing.docs.selfhost.admin') }}#system-settings" class="doc-link">Settings</a> page (<code class="doc-inline-code">/admin/settings</code>) without touching <code class="doc-inline-code">.env</code>; keep these set anyway, because revenue reporting and renewal emails read the values here rather than the admin panel.</li>
            <li><code class="doc-inline-code">PLATFORM_CURRENCY</code>: the currency the platform quotes its own price in. It is a label there, like the amounts, so set it to match the currency of your Stripe prices. It does one real job beyond that: it is the currency a new event starts in when its schedule has no country set, or a country outside the built-in currency map. Defaults to <code class="doc-inline-code">USD</code>, and a site admin can change it in the <strong class="text-gray-900 dark:text-white">Platform currency</strong> card of the same page without touching <code class="doc-inline-code">.env</code>.</li>
        </ul>
            </li>
            <li class="doc-step">
        <h4 class="doc-step-title">Add the subscription webhook</h4>
        <ol class="doc-list doc-list-numbered">
            <li>Go to <strong class="text-gray-900 dark:text-white">Developers</strong> &rarr; <strong class="text-gray-900 dark:text-white">Webhooks</strong></li>
            <li>Click <strong class="text-gray-900 dark:text-white">Add endpoint</strong> (this is a second webhook, separate from Connect, listening on your own account)</li>
            <li>Set URL to: <code class="doc-inline-code">https://yourdomain.com/stripe/subscription-webhook</code></li>
            <li>Select events:
                <ul class="doc-list mt-2 mb-2">
                    <li><code class="doc-inline-code">customer.subscription.created</code></li>
                    <li><code class="doc-inline-code">customer.subscription.updated</code></li>
                    <li><code class="doc-inline-code">customer.subscription.deleted</code></li>
                    <li><code class="doc-inline-code">customer.subscription.trial_will_end</code></li>
                    <li><code class="doc-inline-code">customer.updated</code></li>
                    <li><code class="doc-inline-code">customer.deleted</code></li>
                    <li><code class="doc-inline-code">invoice.payment_succeeded</code></li>
                    <li><code class="doc-inline-code">invoice.payment_failed</code></li>
                    <li><code class="doc-inline-code">invoice.payment_action_required</code></li>
                    <li><code class="doc-inline-code">payment_method.automatically_updated</code></li>
                </ul>
            </li>
            <li>Save and copy signing secret to <code class="doc-inline-code">STRIPE_PLATFORM_WEBHOOK_SECRET</code></li>
        </ol>

        <p>These events are what keep a schedule's plan in step with Stripe: a successful invoice sets the plan and term, a deleted subscription drops the schedule back to Free, and a failed payment emails the owner and sends them a push notification.</p>

        <div class="doc-callout doc-callout-warning">
            <div class="doc-callout-title">A price ID you no longer list costs a customer their plan</div>
            <p>The plan tier is decided by matching the subscription's price ID against the four configured in your <code class="doc-inline-code">.env</code>, and Stripe keeps billing an old price for as long as a subscription is on it. A price ID that matches none of the four is not guessed at: the webhook leaves the schedule's stored plan alone and logs "Unrecognized Stripe price". The schedule stops counting as Enterprise all the same, so an Enterprise customer left on a price you no longer list drops to Pro features while still paying the Enterprise rate, and counts as zero in your revenue figures.</p>
            <p class="mt-2">The admin dashboard flags it as "subscriptions on an unrecognized price", and the <a href="{{ route('marketing.docs.selfhost.admin') }}#insights-revenue" class="doc-link">Revenue</a> page lists them under <strong>Subscriptions on an Unrecognized Price</strong>. Whenever you change your Stripe products, point the four variables at the prices your subscribers are actually billed on, or move those subscriptions to a current price in Stripe.</p>
        </div>
            </li>
            <li class="doc-step">
        <h4 class="doc-step-title">Set up the customer portal</h4>
        <ol class="doc-list doc-list-numbered">
            <li>Go to <strong class="text-gray-900 dark:text-white">Settings</strong> &rarr; <strong class="text-gray-900 dark:text-white">Billing</strong> &rarr; <strong class="text-gray-900 dark:text-white">Customer portal</strong></li>
            <li>Enable subscription management features:
                <ul class="doc-list mt-2 mb-2">
                    <li>Subscription cancellation</li>
                    <li>Plan switching</li>
                    <li>Payment method updates</li>
                </ul>
            </li>
            <li>Customize branding to match your platform</li>
        </ol>
            </li>
        </ol>

        <h3 class="doc-subheading">Subscription API Endpoints</h3>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Endpoint</th>
                        <th>Description</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><code class="doc-inline-code">GET /{subdomain}/subscribe</code></td>
                        <td>Show subscription page</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">POST /{subdomain}/subscribe</code></td>
                        <td>Create new subscription</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">GET /{subdomain}/subscription/portal</code></td>
                        <td>Redirect to Stripe Customer Portal</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">POST /{subdomain}/subscription/cancel</code></td>
                        <td>Cancel subscription</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">POST /{subdomain}/subscription/resume</code></td>
                        <td>Resume cancelled subscription</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">POST /{subdomain}/subscription/swap</code></td>
                        <td>Switch between monthly and yearly, or move from Pro to Enterprise</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">POST /stripe/subscription-webhook</code></td>
                        <td>Handle subscription events</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Architecture note</div>
            <p>Cashier bills the <strong>schedule</strong>, not the user account. Each schedule carries its own Stripe customer and subscription, so one person can own several schedules on different plans, and cancelling one leaves the others alone.</p>
        </div>
    </section>

    <!-- Invoice Ninja -->
    <section id="invoice-ninja" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5z" />
            </svg>
            Invoice Ninja (Alternative Payment Method)
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-6">In addition to Stripe, Event Schedule supports <a href="https://invoiceninja.com" target="_blank" rel="noopener noreferrer" class="doc-link">Invoice Ninja</a> as an alternative payment method for ticket sales and gift cards. Invoice Ninja is a source-available invoicing and payments platform that supports many payment gateways, Stripe among them.</p>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">No server configuration required</div>
            <p>Unlike Stripe, Invoice Ninja needs no <code class="doc-inline-code">.env</code> configuration at all. Each user connects their own Invoice Ninja company from the <strong>Invoice Ninja</strong> row of the <strong>Payment Methods</strong> tab in <strong>Settings</strong>, so different event owners on the same install can use different Invoice Ninja accounts.</p>
        </div>

        <h3 class="doc-subheading">Prerequisites</h3>
        <ul class="doc-list mb-6">
            <li>An <a href="https://invoiceninja.com" target="_blank" rel="noopener noreferrer" class="doc-link">Invoice Ninja</a> company, either selfhosted or on invoicing.co</li>
            <li>An API token from that company</li>
            <li>At least one payment gateway configured in Invoice Ninja</li>
        </ul>

        <h3 class="doc-subheading">Setup Steps</h3>
        <ol class="doc-list doc-list-numbered mb-6">
            <li>In Invoice Ninja, go to <strong class="text-gray-900 dark:text-white">Settings &rarr; Account Management</strong> and create an API token</li>
            <li>In Event Schedule, open <strong class="text-gray-900 dark:text-white">Settings</strong>, go to the <strong class="text-gray-900 dark:text-white">Payment Methods</strong> tab and open the <strong class="text-gray-900 dark:text-white">Invoice Ninja</strong> row</li>
            <li>Paste the token into <strong class="text-gray-900 dark:text-white">API Token</strong></li>
            <li>Fill in <strong class="text-gray-900 dark:text-white">API URL</strong> with the base address of your instance, for example <code class="doc-inline-code">https://invoicing.yourdomain.com</code>, without a trailing <code class="doc-inline-code">/api/v1</code>. Leave it blank to use invoicing.co.</li>
            <li>Press <strong class="text-gray-900 dark:text-white">Connect</strong>. Event Schedule verifies the credentials and registers a webhook in your Invoice Ninja company, so the connection either works or fails outright rather than saving a broken one. A failed attempt comes back with the reason and Invoice Ninja's own error text.</li>
        </ol>

        <p class="text-gray-600 dark:text-gray-300 mb-6">Once connected, the row shows the company name marked <strong class="text-gray-900 dark:text-white">Connected</strong>, with <strong class="text-gray-900 dark:text-white">Edit</strong> and <strong class="text-gray-900 dark:text-white">Disconnect</strong> links. Editing the credentials replaces the old webhook rather than adding a second one, and leaving the token blank there means "keep the current token", so you can correct just the URL.</p>

        <h3 class="doc-subheading">How It Works</h3>
        <ol class="doc-list doc-list-numbered mb-6">
            <li>Edit an event, open the <strong class="text-gray-900 dark:text-white">Payment</strong> row of its <strong class="text-gray-900 dark:text-white">Tickets</strong> tab and choose <strong class="text-gray-900 dark:text-white">Invoice Ninja</strong> as the payment method</li>
            <li>At checkout the buyer is sent to Invoice Ninja: to an invoice they can pay, or to an Invoice Ninja purchase page, depending on the mode below</li>
            <li>Invoice Ninja processes the card through whichever gateway you configured there</li>
            <li>Invoice Ninja calls the webhook back so Event Schedule can mark the sale paid and email the tickets</li>
        </ol>

        <h3 class="doc-subheading">Invoice Ninja Modes</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Once the company is connected, a <strong class="text-gray-900 dark:text-white">Checkout mode</strong> choice appears in the same Invoice Ninja row, with its own <strong class="text-gray-900 dark:text-white">Save</strong> button. It applies to every event this user sells through Invoice Ninja. The full comparison lives on the <a href="{{ route('marketing.docs.tickets') }}#invoiceninja-modes" class="doc-link">Tickets</a> page.</p>
        <div class="doc-fields doc-fields--2">
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Invoice</h4>
                <p class="text-gray-600 dark:text-gray-400 text-sm">Ticket selection and promo codes are handled in Event Schedule, and an invoice is created in Invoice Ninja for each purchase. Supports several promo codes.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Payment link</h4>
                <p class="text-gray-600 dark:text-gray-400 text-sm">Buyers select tickets and enter promo codes on the Invoice Ninja purchase page, and invoices are grouped there. Event Schedule creates one Invoice Ninja product per ticket type and add-on the first time an event is bought, and passes one active promo code.</p>
            </div>
        </div>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Payment link mode falls back</div>
            <p>If building the Invoice Ninja purchase page fails, that checkout quietly falls back to Invoice mode so the buyer can still pay. If your buyers keep landing on an invoice instead of the purchase page, check your application log for the Invoice Ninja warning.</p>
        </div>
    </section>

    <!-- PayPal -->
    <section id="paypal" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5z" />
            </svg>
            PayPal (Alternative Payment Method)
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-6"><a href="https://www.paypal.com" target="_blank" rel="noopener noreferrer" class="doc-link">PayPal</a> is useful where Stripe is not available, and where buyers would rather pay from a PayPal balance than enter a card. It takes ticket orders, including a checkout that spans several events, and paid appointments, but not gift cards or installment plans. Setup is documented in the <a href="{{ route('marketing.docs.tickets') }}#paypal" class="doc-link">user guide</a>; the notes below are the parts specific to running your own install.</p>

        <h3 class="doc-subheading">Two ways to set it up</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">The same two as Payfast, and you can mix them on one install:</p>

        <div class="doc-fields doc-fields--2 mb-6">
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">One account for the whole install</h4>
                <p class="text-gray-600 dark:text-gray-400 text-sm">Put your app credentials in <code class="doc-inline-code">.env</code>. Every schedule can then sell straight away with no setup of their own, and all the money reaches your account.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Each user brings their own</h4>
                <p class="text-gray-600 dark:text-gray-400 text-sm">Leave <code class="doc-inline-code">.env</code> alone and each user connects an account from the <strong>PayPal</strong> row of the <strong>Payment Methods</strong> tab in <strong>Settings</strong>, so different event owners on the same install are paid into different PayPal accounts.</p>
            </div>
        </div>

        <h3 class="doc-subheading">Install-wide configuration</h3>
        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>.env</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code><span class="code-variable">PAYPAL_CLIENT_ID</span>=<span class="code-string">your-client-id</span>
<span class="code-variable">PAYPAL_CLIENT_SECRET</span>=<span class="code-string">your-secret</span>
<span class="code-variable">PAYPAL_SANDBOX</span>=<span class="code-string">false</span>
<span class="code-variable">PAYPAL_WEBHOOK_ID</span>=</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-6">Both credentials come from an app at <a href="https://developer.paypal.com" target="_blank" rel="noopener noreferrer" class="doc-link">developer.paypal.com</a>, under Apps &amp; Credentials.</p>

        <ul class="doc-list mb-6">
            <li><code class="doc-inline-code">PAYPAL_CLIENT_ID</code> and <code class="doc-inline-code">PAYPAL_CLIENT_SECRET</code> - required together. Set one without the other and PayPal is not offered.</li>
            <li><code class="doc-inline-code">PAYPAL_SANDBOX</code> - sends payments to PayPal's sandbox. The sandbox has its OWN client id and secret, so switching this on means swapping both values too. Sandbox tickets look completely normal, so leave it <code class="doc-inline-code">false</code> unless you are testing.</li>
            <li><code class="doc-inline-code">PAYPAL_WEBHOOK_ID</code> - optional. See <a href="#paypal-webhook" class="doc-link">A webhook for the install-wide account</a> for when you want it.</li>
        </ul>

        <p class="text-gray-600 dark:text-gray-300 mb-6">Run <code class="doc-inline-code">php artisan config:clear</code> after editing, and note that these are <strong class="text-gray-900 dark:text-white">a default rather than an override</strong>, exactly as with Payfast: a user who connects their own PayPal account keeps being paid into it, so adding an install-wide account cannot quietly re-route anybody's money. Users who have connected nothing see <strong class="text-gray-900 dark:text-white">Provided by this installation</strong> on their PayPal row. Ignored entirely in hosted mode, where every owner connects their own.</p>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Unlike Payfast, this works on localhost</div>
            <p>A PayPal payment is confirmed by a call <em>we</em> make to PayPal, not by a notification PayPal has to reach us with, so a purchase completes end to end on a laptop with no tunnel and no public hostname. That is why <code class="doc-inline-code">PAYPAL_WEBHOOK_ID</code> is optional where Payfast's passphrase is mandatory, and why you can test the whole flow before your site is reachable.</p>
            <p>You will see <code class="doc-inline-code">PayPal webhook registration failed</code> in the log when a user connects an account on such an install. That is expected, since PayPal cannot register a listener it cannot reach, and it does not stop anyone selling.</p>
        </div>

        <h3 id="paypal-webhook" class="doc-subheading">A webhook for the install-wide account</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">When a user connects their <em>own</em> PayPal account, a listener is registered for them automatically. That does not happen for the install-wide account in <code class="doc-inline-code">.env</code>, so add one in PayPal yourself:</p>
        <ol class="doc-list doc-list-numbered mb-6">
            <li>In your PayPal app under <strong class="text-gray-900 dark:text-white">Apps &amp; Credentials</strong>, add a webhook pointing at <code class="doc-inline-code">https://your-site/payments/paypal/webhook</code></li>
            <li>Subscribe it to <code class="doc-inline-code">PAYMENT.CAPTURE.COMPLETED</code> and <code class="doc-inline-code">PAYMENT.CAPTURE.DENIED</code></li>
            <li>Copy the webhook id PayPal gives you into <code class="doc-inline-code">PAYPAL_WEBHOOK_ID</code> and run <code class="doc-inline-code">php artisan config:clear</code></li>
        </ol>

        <div class="doc-callout doc-callout-warning">
            <div class="doc-callout-title">Without it, a payment that settles late is lost</div>
            <p>Ordinary payments settle without the webhook: that is the return from PayPal, not a notification. What you lose are the two cases that finish later: a payment PayPal holds for review, and a payment PayPal took whose reply never reached the app. Without a listener those sales stay unpaid, and an unpaid sale is eventually expired and its seats resold, so set it up on a site taking real money.</p>
        </div>

        <h3 id="paypal-currencies" class="doc-subheading">Three currencies are deliberately not offered</h3>
        <p class="text-gray-600 dark:text-gray-300">PayPal settles the Hungarian forint, the Japanese yen and the New Taiwan dollar, but will not accept an amount with decimals in any of them, and this app can produce one, because the discount arithmetic rounds to two decimals whatever the currency. Rather than take money and then withhold the ticket, PayPal is not offered on events priced in those three. The reasoning, and the underlying rounding bug it works around, are recorded in <code class="doc-inline-code">config/payments.php</code>.</p>
    </section>

    <!-- Payfast -->
    <section id="payfast" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5z" />
            </svg>
            Payfast (Alternative Payment Method)
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-6"><a href="https://payfast.io" target="_blank" rel="noopener noreferrer" class="doc-link">Payfast</a> is a South African gateway, useful where Stripe is not available. It settles in South African rand only, and like PayPal it takes ticket orders and paid appointments but not gift cards or installment plans. Setup is documented in the <a href="{{ route('marketing.docs.tickets') }}#payfast" class="doc-link">user guide</a>; the notes below are the parts specific to running your own install.</p>

        <h3 class="doc-subheading">Two ways to set it up</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Payfast works either way round, and you can mix the two on one install:</p>

        <div class="doc-fields doc-fields--2 mb-6">
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">One account for the whole install</h4>
                <p class="text-gray-600 dark:text-gray-400 text-sm">Put your merchant details in <code class="doc-inline-code">.env</code>, exactly as you would <code class="doc-inline-code">STRIPE_PLATFORM_SECRET</code>. Every schedule can then sell tickets straight away, with no setup of their own, and all the money reaches your account.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Each user brings their own</h4>
                <p class="text-gray-600 dark:text-gray-400 text-sm">Leave <code class="doc-inline-code">.env</code> alone and each user connects a merchant account from the <strong>Payfast</strong> row of the <strong>Payment Methods</strong> tab in <strong>Settings</strong>, so different event owners on the same install are paid into different Payfast accounts.</p>
            </div>
        </div>

        <h3 class="doc-subheading">Install-wide configuration</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Take these from your Payfast dashboard, under <strong>Settings</strong>, and add them to your <code class="doc-inline-code">.env</code> file:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>.env</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code><span class="code-comment"># Payfast for every schedule on this install</span>
<span class="code-variable">PAYFAST_MERCHANT_ID</span>=<span class="code-string">your_merchant_id</span>
<span class="code-variable">PAYFAST_MERCHANT_KEY</span>=<span class="code-string">your_merchant_key</span>
<span class="code-variable">PAYFAST_PASSPHRASE</span>=<span class="code-string">your_passphrase</span>
<span class="code-variable">PAYFAST_SANDBOX</span>=<span class="code-string">false</span></code></pre>
        </div>

        <ul class="doc-list mb-6">
            <li><code class="doc-inline-code">PAYFAST_PASSPHRASE</code> is optional at Payfast, but required here. Without one, the payment notification signature is a plain MD5 that anyone could reproduce, so Payfast is not offered until all three values are set.</li>
            <li><code class="doc-inline-code">PAYFAST_SANDBOX</code> sends payments to Payfast's sandbox instead of taking real money. Sandbox tickets look completely normal, so leave it <code class="doc-inline-code">false</code> outside of testing. When it is on, "Test mode" is shown next to Payfast wherever an owner picks it.</li>
            <li><code class="doc-inline-code">PAYFAST_PAYMENT_TYPES</code> (optional) pins the checkout to a single instrument, for example <code class="doc-inline-code">ef</code> for Instant EFT. Leave it empty to let Payfast offer everything your account supports.</li>
        </ul>

        <p class="text-gray-600 dark:text-gray-300 mb-6">If you cache your configuration, run <code class="doc-inline-code">php artisan config:clear</code> after editing <code class="doc-inline-code">.env</code> so the new values are picked up.</p>

        <div class="doc-callout doc-callout-info mb-6">
            <div class="doc-callout-title">A user's own account always wins</div>
            <p>The values above are a default, never an override. A user who has connected their own Payfast account in <strong>Settings</strong>, on the <strong>Payment Methods</strong> tab, keeps using it, and their sales keep reaching them, so adding these to an install that has been running for a while cannot quietly re-route anybody's money. Users who have connected nothing see <strong>Provided by this installation</strong> on their Payfast row instead, and can still enter their own account there to opt out. Ignored entirely in hosted mode, where every owner must connect their own.</p>
        </div>

        <h3 id="payfast-currency" class="doc-subheading">Rand only, with a R5.00 minimum</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-6">Payfast is offered only on events priced in ZAR. Separately, a single payment below R5.00 is refused at checkout rather than hidden from the list, because Payfast will not process it. If Payfast is missing from the <strong class="text-gray-900 dark:text-white">Payment Method</strong> list in an event's <strong class="text-gray-900 dark:text-white">Payment</strong> row, check the event's <strong class="text-gray-900 dark:text-white">Currency</strong> first: a schedule whose country is blank, or not in the built-in currency map, starts its events in your installation currency, which defaults to USD. That is <code class="doc-inline-code">PLATFORM_CURRENCY</code>, or whatever is chosen in the <strong class="text-gray-900 dark:text-white">Platform currency</strong> card of the admin panel's <a href="{{ route('marketing.docs.selfhost.admin') }}#system-settings" class="doc-link">Settings</a> page.</p>

        <p class="text-gray-600 dark:text-gray-300 mb-6">New events start on <strong>Cash</strong>. On an install where Payfast is the only way to take money, set <code class="doc-inline-code">DEFAULT_PAYMENT_METHOD=payfast</code> so nobody has to pick it by hand. See <a href="#default-payment-method" class="doc-link">Default payment method</a>.</p>

        <div class="doc-callout doc-callout-warning mb-6">
            <div class="doc-callout-title">Your install must be publicly reachable</div>
            <p>Payfast confirms a payment by POSTing a notification to your server. It cannot reach <code class="doc-inline-code">localhost</code> or a private address, so on a laptop or an internal-only host a payment will be taken and the ticket will never be issued. Use a public hostname, or a tunnel, before taking any payment, including a sandbox one.</p>
        </div>

        <h3 id="payfast-itn-log" class="doc-subheading">A log warning you can safely ignore</h3>
        <p class="text-gray-600 dark:text-gray-300">You may see <code class="doc-inline-code">Payfast ITN from an unrecognised source address - continuing, see confirmsPayment</code> in your logs on every successful payment. That is expected behind Cloudflare, a reverse proxy or Docker: the app sees your proxy's address rather than Payfast's, and the address check is advisory for exactly that reason. The notification is authenticated by its signature and by asking Payfast to confirm it, so no <code class="doc-inline-code">TRUSTED_PROXIES</code> configuration is needed for payments to work.</p>
    </section>

    <!-- Razorpay -->
    <section id="razorpay" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5z" />
            </svg>
            Razorpay (Alternative Payment Method)
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-6"><a href="https://razorpay.com" target="_blank" rel="noopener noreferrer" class="doc-link">Razorpay</a> is the gateway for events in India: buyers pay by UPI, card, netbanking or wallet on a Razorpay payment page. It settles in Indian rupees (INR) only, from ₹1.00, and takes ticket orders, including a checkout that spans several events, and paid appointments, but not gift cards or installment plans. Setup is documented in the <a href="{{ route('marketing.docs.tickets') }}#razorpay" class="doc-link">user guide</a>; the notes below are the parts specific to running your own install.</p>

        <h3 class="doc-subheading">Two ways to set it up</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">The same two as PayPal and Payfast, and you can mix them on one install:</p>

        <div class="doc-fields doc-fields--2 mb-6">
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">One account for the whole install</h4>
                <p class="text-gray-600 dark:text-gray-400 text-sm">Put your API keys in <code class="doc-inline-code">.env</code>. Every schedule can then sell in Indian rupees straight away with no setup of their own, and all the money reaches your account.</p>
            </div>
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Each user brings their own</h4>
                <p class="text-gray-600 dark:text-gray-400 text-sm">Leave <code class="doc-inline-code">.env</code> alone and each user connects an account from the <strong>Razorpay</strong> row of the <strong>Payment Methods</strong> tab in <strong>Settings</strong>, so different event owners on the same install are paid into different Razorpay accounts.</p>
            </div>
        </div>

        <h3 class="doc-subheading">Install-wide configuration</h3>
        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>.env</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code><span class="code-variable">RAZORPAY_KEY_ID</span>=<span class="code-string">rzp_live_your-key-id</span>
<span class="code-variable">RAZORPAY_KEY_SECRET</span>=<span class="code-string">your-key-secret</span>
<span class="code-variable">RAZORPAY_WEBHOOK_SECRET</span>=</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-6">Both keys come from the <a href="https://dashboard.razorpay.com" target="_blank" rel="noopener noreferrer" class="doc-link">Razorpay Dashboard</a>, under Account &amp; Settings &gt; API Keys. Live keys exist only once Razorpay has activated the account.</p>

        <ul class="doc-list mb-6">
            <li><code class="doc-inline-code">RAZORPAY_KEY_ID</code> and <code class="doc-inline-code">RAZORPAY_KEY_SECRET</code> - required together. Set one without the other and Razorpay is not offered. Razorpay has no separate sandbox switch: a Key ID starting <code class="doc-inline-code">rzp_test_</code> is Test Mode, and the payment method is then labelled <strong class="text-gray-900 dark:text-white">Razorpay (Test mode)</strong> wherever it is picked. Test tickets look completely normal, so use live keys on a site taking real money.</li>
            <li><code class="doc-inline-code">RAZORPAY_WEBHOOK_SECRET</code> - optional, but recommended. See <a href="#razorpay-webhook" class="doc-link">A webhook for the install-wide account</a>.</li>
        </ul>

        <p class="text-gray-600 dark:text-gray-300 mb-6">Run <code class="doc-inline-code">php artisan config:clear</code> after editing, and note that these are <strong class="text-gray-900 dark:text-white">a default rather than an override</strong>, exactly as with PayPal and Payfast: a user who connects their own Razorpay account keeps being paid into it. Users who have connected nothing see <strong class="text-gray-900 dark:text-white">Provided by this installation</strong> on their Razorpay row. Ignored entirely in hosted mode, where every owner connects their own.</p>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Like PayPal, this works on localhost</div>
            <p>When the buyer comes back from Razorpay, the app confirms the payment with a call <em>we</em> make to Razorpay, so a purchase completes end to end on a laptop with no tunnel and no public hostname. Only the webhook needs a reachable site.</p>
        </div>

        <h3 id="razorpay-webhook" class="doc-subheading">A webhook for the install-wide account</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Razorpay has no API for registering a webhook, so add it yourself in the Razorpay Dashboard. Do it for the install-wide account; each user who connects their own account adds their own the same way:</p>
        <ol class="doc-list doc-list-numbered mb-6">
            <li>In the Razorpay Dashboard under <strong class="text-gray-900 dark:text-white">Account &amp; Settings &gt; Webhooks</strong>, add a webhook pointing at <code class="doc-inline-code">https://your-site/payments/razorpay/webhook</code></li>
            <li>Tick <code class="doc-inline-code">payment_link.paid</code>, <code class="doc-inline-code">payment_link.expired</code> and <code class="doc-inline-code">payment_link.cancelled</code>. The last gives the seats back at once when a link is cancelled in the Razorpay Dashboard</li>
            <li>Choose a secret, put the same value in <code class="doc-inline-code">RAZORPAY_WEBHOOK_SECRET</code> and run <code class="doc-inline-code">php artisan config:clear</code></li>
        </ol>
        <p class="text-gray-600 dark:text-gray-300 mb-6">Test Mode and Live Mode each have their own webhooks, so add it in the mode your keys are from.</p>

        <div class="doc-callout doc-callout-warning">
            <div class="doc-callout-title">Without it, two things are lost</div>
            <p>A buyer who pays but never comes back from Razorpay (common when paying in a UPI app on a phone) is not issued a ticket, because the app never hears of the payment. And a checkout nobody finishes keeps its seats, since Razorpay's payment page has no cancel button to tell us; with the webhook, the seats go back when the page expires, about half an hour later. Without it, turn on <strong class="text-gray-900 dark:text-white">Expire unpaid tickets</strong> on your events, and set the webhook up on a site taking real money.</p>
        </div>
    </section>

    <!-- Default payment method -->
    <section id="default-payment-method" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-9.75 0h9.75" />
            </svg>
            Default Payment Method for New Events
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">New events start on <strong>Cash</strong> unless you say otherwise. On an install that takes money through one gateway, name it once so owners are not choosing it by hand every time:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>.env</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code><span class="code-variable">DEFAULT_PAYMENT_METHOD</span>=<span class="code-string">payfast</span></code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-6">Accepts any gateway key - <code class="doc-inline-code">cash</code>, <code class="doc-inline-code">stripe</code>, <code class="doc-inline-code">invoiceninja</code>, <code class="doc-inline-code">payment_url</code>, <code class="doc-inline-code">payfast</code>, <code class="doc-inline-code">paypal</code> or <code class="doc-inline-code">razorpay</code> - and applies to events created through the API as well as the form. It only takes effect where the gateway can actually be used: an owner who has not connected it, or an event in a currency it cannot settle, still starts on Cash. On the event form a schedule's default <a href="{{ route('marketing.docs.tickets') }}#ticket-presets" class="doc-link">ticket preset</a> takes priority over it when the preset names a payment method; through the API it applies whenever <code class="doc-inline-code">payment_method</code> is omitted and no preset is used (one is always used for a team member the schedule's preset switch binds).</p>
    </section>

    <!-- Refunds -->
    <section id="refunds" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 15L3 9m0 0l6-6M3 9h12a6 6 0 010 12h-3" />
            </svg>
            Refunds
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Refund a sale from the <strong class="text-gray-900 dark:text-white">Sales</strong> page rather than from your provider's dashboard. Open the actions menu at the end of the sale's row (the three dots). On a Stripe, PayPal or Razorpay sale, <strong class="text-gray-900 dark:text-white">Refund Ticket</strong> opens a dialog showing what is <strong class="text-gray-900 dark:text-white">Available to refund</strong>. Lower the <strong class="text-gray-900 dark:text-white">Refund Amount</strong> for a partial refund, then press <strong class="text-gray-900 dark:text-white">Refund</strong>. The money goes back through the provider first, and only then does the sale change. The screen itself is covered in the <a href="{{ route('marketing.docs.tickets') }}#refunds" class="doc-link">user guide</a>; these are the parts that depend on how you set up the install.</p>

        <ul class="doc-list mb-6">
            <li><strong class="text-gray-900 dark:text-white">Stripe</strong> refunds are issued with the keys in your <code class="doc-inline-code">.env</code> at the moment you refund, not the keys the sale was taken with. Keep <code class="doc-inline-code">STRIPE_PLATFORM_SECRET</code> on the account that took the money: after a move to a different Stripe account, older sales can no longer be refunded from the app.</li>
            <li><strong class="text-gray-900 dark:text-white">PayPal</strong> refunds try the schedule owner's own PayPal account first and then the install-wide one, so a sale taken on the install-wide account before the owner connected their own can still be refunded.</li>
            <li><strong class="text-gray-900 dark:text-white">Razorpay</strong> refunds work the same way: the owner's own keys first, then the install-wide ones.</li>
            <li><strong class="text-gray-900 dark:text-white">A partial refund</strong> leaves the sale paid and its tickets valid, and the Sales page shows <strong class="text-gray-900 dark:text-white">Refunded so far</strong>. Once the whole charge is back, the sale is marked refunded, its tickets stop scanning, and its seats and stock are released.</li>
            <li><strong class="text-gray-900 dark:text-white">An installment plan</strong> is refunded one payment at a time, and only in full.</li>
            <li><strong class="text-gray-900 dark:text-white">Every other method</strong> (Payfast, Invoice Ninja, a payment link, cash, or a sale marked paid by hand) shows <strong class="text-gray-900 dark:text-white">Mark as Refunded</strong> instead. That records the refund and moves no money, so return it through the provider yourself.</li>
        </ul>

        <div class="doc-callout doc-callout-warning mb-6">
            <div class="doc-callout-title">Refunds made in the Stripe, PayPal or Razorpay dashboard are not reported back</div>
            <p>The app only listens for payments and for payment links that expire or are cancelled, never for refunds: <code class="doc-inline-code">checkout.session.completed</code> and <code class="doc-inline-code">payment_intent.succeeded</code> from Stripe, <code class="doc-inline-code">PAYMENT.CAPTURE.COMPLETED</code> and <code class="doc-inline-code">PAYMENT.CAPTURE.DENIED</code> from PayPal, <code class="doc-inline-code">payment_link.paid</code>, <code class="doc-inline-code">payment_link.expired</code> and <code class="doc-inline-code">payment_link.cancelled</code> from Razorpay. A refund issued in any of those dashboards therefore leaves the sale paid and its tickets scanning at the door. Refund from the Sales page instead.</p>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-6">A refund needs no webhook of its own, because the app calls the provider directly. The app sends no refund email, so tell the buyer yourself. The one message a refund can set off is for a paid appointment booking: refunding it in full cancels the booking, and the guest gets the usual cancellation email.</p>
    </section>

    <!-- Testing -->
    <section id="testing" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9.75 3.104v5.714a2.25 2.25 0 01-.659 1.591L5 14.5M9.75 3.104c-.251.023-.501.05-.75.082m.75-.082a24.301 24.301 0 014.5 0m0 0v5.714c0 .597.237 1.17.659 1.591L19.8 15.3M14.25 3.104c.251.023.501.05.75.082M19.8 15.3l-1.57.393A9.065 9.065 0 0112 15a9.065 9.065 0 00-6.23.693L5 14.5m14.8.8l1.402 1.402c1.232 1.232.65 3.318-1.067 3.611A48.309 48.309 0 0112 21c-2.773 0-5.491-.235-8.135-.687-1.718-.293-2.3-2.379-1.067-3.61L5 14.5" />
            </svg>
            Testing
        </h2>

        <h3 class="doc-subheading">Test Mode Setup</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">For development and testing:</p>
        <ol class="doc-list doc-list-numbered mb-6">
            <li>Toggle to <strong class="text-gray-900 dark:text-white">Test mode</strong> in the Stripe Dashboard</li>
            <li>Use test API keys (starting with <code class="doc-inline-code">pk_test_</code> and <code class="doc-inline-code">sk_test_</code>)</li>
            <li>Create test webhook endpoints pointing to your development environment</li>
            <li>Keep keys, prices and webhooks in one mode. Test keys with live price IDs, or the reverse, fail with a "No such price" error.</li>
        </ol>

        <h3 class="doc-subheading">Test Card Numbers</h3>
        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Card Number</th>
                        <th>Result</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><code class="doc-inline-code">4242 4242 4242 4242</code></td>
                        <td>Successful payment</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">4000 0000 0000 3220</code></td>
                        <td>3D Secure required</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">4000 0000 0000 9995</code></td>
                        <td>Declined (insufficient funds)</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">4000 0000 0000 0002</code></td>
                        <td>Declined (generic)</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p class="text-gray-600 dark:text-gray-400 text-sm mb-6">Use any future expiration date and any 3-digit CVC.</p>

        <h3 class="doc-subheading">Testing Webhooks Locally</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Use the <a href="https://stripe.com/docs/stripe-cli" target="_blank" rel="noopener noreferrer" class="doc-link">Stripe CLI</a> to forward webhooks:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>bash</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code><span class="code-comment"># Install Stripe CLI</span>
brew install stripe/stripe-cli/stripe

<span class="code-comment"># Login to your Stripe account</span>
stripe login

<span class="code-comment"># Forward webhooks (selfhosted or Connect)</span>
stripe listen --forward-to localhost:8000/stripe/webhook

<span class="code-comment"># For SaaS: Forward subscription webhooks (separate terminal)</span>
stripe listen --forward-to localhost:8000/stripe/subscription-webhook</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">The CLI prints a webhook signing secret for each listener. Put it in the variable that endpoint reads:</p>
        <ul class="doc-list mb-6">
            <li><code class="doc-inline-code">/stripe/webhook</code> on a selfhosted install: <code class="doc-inline-code">STRIPE_PLATFORM_WEBHOOK_SECRET</code></li>
            <li><code class="doc-inline-code">/stripe/webhook</code> for Connect: <code class="doc-inline-code">STRIPE_WEBHOOK_SECRET</code></li>
            <li><code class="doc-inline-code">/stripe/subscription-webhook</code>: <code class="doc-inline-code">STRIPE_PLATFORM_WEBHOOK_SECRET</code></li>
        </ul>

        <h3 class="doc-subheading">Trigger Test Events</h3>
        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>bash</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code><span class="code-comment"># Test checkout completion (selfhosted)</span>
stripe trigger checkout.session.completed

<span class="code-comment"># Test payment success (Connect)</span>
stripe trigger payment_intent.succeeded

<span class="code-comment"># Test subscription creation</span>
stripe trigger customer.subscription.created</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">A triggered event proves the endpoint is reachable and the signature verifies, but it carries no sale ID in its metadata, so no sale changes state. To test the full path, buy a ticket with a test card.</p>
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

        <h3 class="doc-subheading">Common Issues</h3>

        <div class="doc-fields doc-fields--grouped mb-8">
            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Stripe is missing from the payment method list</h4>
                <p class="text-gray-600 dark:text-gray-400 text-sm mb-2"><strong class="text-gray-900 dark:text-white">Applies to:</strong> All setups</p>
                <ul class="doc-list text-sm">
                    <li>Selfhosted: <code class="doc-inline-code">STRIPE_PLATFORM_SECRET</code> is not set, or the config cache is stale. The <strong class="text-gray-900 dark:text-white">Stripe</strong> row on the <strong class="text-gray-900 dark:text-white">Payment Methods</strong> tab of <strong class="text-gray-900 dark:text-white">Settings</strong> tells you which: it says <strong class="text-gray-900 dark:text-white">Connected</strong>, and "Stripe is configured" when opened, only while the secret is readable. Otherwise it says <strong class="text-gray-900 dark:text-white">Not set up</strong> and "Stripe is not configured".</li>
                    <li>SaaS: the user has not finished Connect onboarding, so Stripe is not offered yet.</li>
                    <li>Either setup: the <strong class="text-gray-900 dark:text-white">Payment</strong> row only appears once the event's <strong class="text-gray-900 dark:text-white">Tickets</strong> tab is set to <strong class="text-gray-900 dark:text-white">Sell tickets</strong>.</li>
                </ul>
            </div>

            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">The Stripe row says "Setup not finished"</h4>
                <p class="text-gray-600 dark:text-gray-400 text-sm mb-2"><strong class="text-gray-900 dark:text-white">Applies to:</strong> SaaS operators (Connect)</p>
                <ul class="doc-list text-sm">
                    <li>The user started Stripe Connect onboarding, and Stripe had not enabled charges when they came back. Until it has, Stripe is not offered on their events.</li>
                    <li>The app does not check again by itself. Once Stripe has finished verifying them, they press <strong class="text-gray-900 dark:text-white">Connect Stripe</strong> in that row again.</li>
                    <li>In the database this is a user with <code class="doc-inline-code">stripe_account_id</code> set and <code class="doc-inline-code">stripe_completed_at</code> empty.</li>
                </ul>
            </div>

            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">"Invalid signature" webhook error</h4>
                <p class="text-gray-600 dark:text-gray-400 text-sm mb-2"><strong class="text-gray-900 dark:text-white">Applies to:</strong> All setups</p>
                <ul class="doc-list text-sm">
                    <li>Verify the webhook secret matches the one in Stripe Dashboard</li>
                    <li>A missing secret produces the same error: with neither variable set, every webhook is rejected</li>
                    <li>Make sure you're using the correct secret for each endpoint:
                        <ul class="doc-list mt-2">
                            <li><code class="doc-inline-code">STRIPE_WEBHOOK_SECRET</code> for Connect webhooks</li>
                            <li><code class="doc-inline-code">STRIPE_PLATFORM_WEBHOOK_SECRET</code> for selfhosted/subscription webhooks</li>
                        </ul>
                    </li>
                </ul>
            </div>

            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Payments not being recorded</h4>
                <p class="text-gray-600 dark:text-gray-400 text-sm mb-2"><strong class="text-gray-900 dark:text-white">Applies to:</strong> Selfhosted users, SaaS operators</p>
                <ul class="doc-list text-sm">
                    <li>Check webhook logs in Stripe Dashboard &rarr; Webhooks &rarr; View logs</li>
                    <li>Verify the webhook endpoint is accessible (not blocked by firewall)</li>
                    <li>Confirm the endpoint listens to the right event: <code class="doc-inline-code">checkout.session.completed</code> for direct payments, <code class="doc-inline-code">payment_intent.succeeded</code> for Connect</li>
                    <li>For Connect, confirm the endpoint listens on connected accounts, not only on your own</li>
                    <li>Check <code class="doc-inline-code">storage/logs/laravel.log</code> for errors, including a "webhook key mismatch" warning, which means the sale and the secret belong to different payment contexts</li>
                </ul>
            </div>

            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">A sale is stuck as "amount mismatch"</h4>
                <p class="text-gray-600 dark:text-gray-400 text-sm mb-2"><strong class="text-gray-900 dark:text-white">Applies to:</strong> Selfhosted users, SaaS operators</p>
                <ul class="doc-list text-sm">
                    <li>Stripe reported a total more than a cent away from the order total, so the sale was deliberately not marked paid</li>
                    <li><code class="doc-inline-code">storage/logs/laravel.log</code> records the expected and received amounts side by side</li>
                    <li>Usual causes are a currency mismatch between the event and the Stripe account, or ticket prices edited after the buyer reached Stripe</li>
                    <li>A site admin can send the whole charge back with <strong class="text-gray-900 dark:text-white">Refund</strong> on the admin panel's <a href="{{ route('marketing.docs.selfhost.admin') }}#insights-revenue" class="doc-link">Revenue</a> page, which refunds through the provider exactly as the Sales page does</li>
                </ul>
            </div>

            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Subscription not updating after payment</h4>
                <p class="text-gray-600 dark:text-gray-400 text-sm mb-2"><strong class="text-gray-900 dark:text-white">Applies to:</strong> SaaS operators</p>
                <ul class="doc-list text-sm">
                    <li>Verify webhook events are being received</li>
                    <li>Check that all required subscription events are selected in Stripe</li>
                    <li>Confirm the subscribed price ID is one of the four configured in your <code class="doc-inline-code">.env</code>. For an unrecognized price ID the webhook leaves the schedule's plan as it was, and an Enterprise customer on one is given Pro features only. The admin panel's <a href="{{ route('marketing.docs.selfhost.admin') }}#insights-revenue" class="doc-link">Revenue</a> page lists these under <strong class="text-gray-900 dark:text-white">Subscriptions on an Unrecognized Price</strong></li>
                    <li>Review <code class="doc-inline-code">storage/logs/laravel.log</code> for errors</li>
                </ul>
            </div>

            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">"No such price" error</h4>
                <p class="text-gray-600 dark:text-gray-400 text-sm mb-2"><strong class="text-gray-900 dark:text-white">Applies to:</strong> SaaS operators</p>
                <ul class="doc-list text-sm">
                    <li>Verify <code class="doc-inline-code">STRIPE_PRICE_MONTHLY</code> and <code class="doc-inline-code">STRIPE_PRICE_YEARLY</code> contain valid Price IDs</li>
                    <li>Ensure the prices exist in the same Stripe mode (test vs live)</li>
                </ul>
            </div>

            <div class="doc-field">
                <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Enterprise is missing from the subscribe page</h4>
                <p class="text-gray-600 dark:text-gray-400 text-sm mb-2"><strong class="text-gray-900 dark:text-white">Applies to:</strong> SaaS operators</p>
                <ul class="doc-list text-sm">
                    <li>Both <code class="doc-inline-code">STRIPE_ENTERPRISE_PRICE_MONTHLY</code> and <code class="doc-inline-code">STRIPE_ENTERPRISE_PRICE_YEARLY</code> must be set. With one missing, the request is served as Pro.</li>
                </ul>
            </div>
        </div>

        <h3 class="doc-subheading">Debugging Logs</h3>
        <ul class="doc-list mb-6">
            <li><strong class="text-gray-900 dark:text-white">Application:</strong> <code class="doc-inline-code">storage/logs/laravel.log</code></li>
            <li><strong class="text-gray-900 dark:text-white">Stripe API:</strong> Dashboard &rarr; Developers &rarr; Logs</li>
            <li><strong class="text-gray-900 dark:text-white">Webhooks:</strong> Dashboard &rarr; Developers &rarr; Webhooks &rarr; Select endpoint &rarr; View logs</li>
        </ul>
    </section>

    <!-- Security -->
    <section id="security" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z" />
            </svg>
            Security
        </h2>
        <ol class="doc-list doc-list-numbered">
            <li><span class="font-semibold text-gray-900 dark:text-white">API key security:</span> Secret keys belong in <code class="doc-inline-code">.env</code> only. Never put them in client-side code or commit them to version control.</li>
            <li><span class="font-semibold text-gray-900 dark:text-white">Webhook verification:</span> Both endpoints are public URLs, so both signing secrets matter. <code class="doc-inline-code">/stripe/webhook</code> fails closed: a signature it cannot verify, and any request at all when no secret is configured, is rejected with a 400. <code class="doc-inline-code">/stripe/subscription-webhook</code> fails open: the signature check is only installed once <code class="doc-inline-code">STRIPE_PLATFORM_WEBHOOK_SECRET</code> is set, so leaving it blank leaves an unauthenticated endpoint that can move a schedule between plans.</li>
            <li><span class="font-semibold text-gray-900 dark:text-white">Amount and account checks:</span> A confirmed payment is also checked against the amount owed, and on Connect against the account that took the money, before anything is marked paid.</li>
            <li><span class="font-semibold text-gray-900 dark:text-white">HTTPS required:</span> Stripe requires HTTPS for webhook endpoints in production.</li>
            <li><span class="font-semibold text-gray-900 dark:text-white">PCI compliance:</span> Using Stripe Checkout and Elements keeps you out of PCI scope. Card data never touches your server.</li>
        </ol>
    </section>
</x-docs-page>
