<x-docs-page
    key="developer/webhooks"
    title="Webhooks: Signed Sale and Event Alerts - Event Schedule"
    description="Signed POST notifications for sales, refunds, installments, events, requests, check-ins and followers: seventeen event types, HMAC-SHA256 signatures, a delivery log."
    lede="Receive real-time HTTP POST notifications when events happen in your schedules."
    article-description="Signed HTTP POST notifications for sales, refunds, installments, events, event requests, check-ins, feedback, followers and subscribers, with the payload format, signature checks and delivery rules."
    plan="pro"
>
    <x-slot:toc>
        <x-doc-nav-link href="#overview">Overview</x-doc-nav-link>
        <x-doc-nav-link href="#setup">Setup</x-doc-nav-link>
        <x-doc-nav-link href="#event-types">Event Types</x-doc-nav-link>
        <x-doc-nav-link href="#payload">Payload Format</x-doc-nav-link>
        <x-doc-nav-link href="#headers">Request Headers</x-doc-nav-link>
        <x-doc-nav-link href="#verification">Signature Verification</x-doc-nav-link>
        <x-doc-nav-link href="#best-practices">Best Practices</x-doc-nav-link>
        <x-doc-nav-link href="#testing">Testing</x-doc-nav-link>
        <x-doc-nav-link href="#see-also">See Also</x-doc-nav-link>
    </x-slot:toc>

    <!-- Overview -->
    <section class="doc-section" id="overview">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
            </svg>
            Overview <x-doc-badge plan="pro" />
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Webhooks let you receive automatic POST notifications on your own server when something happens in your schedules: a ticket is sold or refunded, an event changes, a ticket is scanned at the door. Instead of polling the API, your application is notified as it happens.
        </p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Each delivery carries an HMAC-SHA256 signature so you can verify the payload really came from Event Schedule, and every delivery is written to a delivery log you can open beside the webhook. Webhooks are added and managed in your account's <strong class="text-gray-900 dark:text-white">Settings</strong>, on the <strong class="text-gray-900 dark:text-white">Developers</strong> tab.
        </p>

        <div class="doc-callout doc-callout-plan">
            <div class="doc-callout-title">Webhooks are a Pro feature</div>
            <p><x-doc-badge plan="pro" /> A webhook only fires for events that belong to a schedule on the <strong class="text-gray-900 dark:text-white">Pro</strong> plan or above. You can add and test a webhook on any account, but if none of your schedules is Pro, nothing will ever be delivered. A <a href="{{ route('marketing.docs.selfhost') }}" class="doc-link">selfhosted</a> install counts as Enterprise, so webhooks are available there with no plan restriction.</p>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Webhooks belong to your <strong class="text-gray-900 dark:text-white">account</strong>, not to an individual schedule, and each delivery goes to the account the event belongs to, which is usually the account that created it. Events you create, in the app or through the API, reach your endpoints whichever schedule they sit on, along with every sale on them. An event a teammate created goes to their webhooks instead of yours, with two exceptions that make it the schedule owner's: an event a team member creates while the owner's <a href="{{ route('marketing.docs.creating_schedules') }}#ticket-presets" class="doc-link">ticket preset</a> switch binds them, and the events a team member made for the schedule once they leave its team or are made a viewer (unless the event has already taken money). A guest's submission counts as the schedule owner's too. The schedule is identifiable from the payload. Add more than one endpoint if you want to route different event types to different services.
        </p>

        <h3 class="doc-subheading">How a delivery works</h3>
        <div class="doc-table-wrap mb-6">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Behaviour</th>
                        <th>What to expect</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Method and body</td>
                        <td>A single <code class="doc-inline-code">POST</code> with a JSON body and the headers listed below.</td>
                    </tr>
                    <tr>
                        <td>Timeout</td>
                        <td>5 seconds. A slower endpoint is recorded as a failed delivery.</td>
                    </tr>
                    <tr>
                        <td>When it is sent</td>
                        <td>The first attempt goes out right after the request that caused it has finished and its changes are committed to the database. Any retry follows from the queue.</td>
                    </tr>
                    <tr>
                        <td>Retries</td>
                        <td>Up to three attempts in all. A timeout, a connection error or a <code class="doc-inline-code">5xx</code> is sent again after 30 seconds or more, and once more a minute or more after that. Retries wait for the queue, which the scheduler drains once a minute, so each one can land up to a minute later than its delay. A <code class="doc-inline-code">3xx</code> or <code class="doc-inline-code">4xx</code> is not retried, and neither is an address refused at send time. A retry is dropped if the webhook has been disabled or deleted in the meantime. An install on <code class="doc-inline-code">QUEUE_CONNECTION=sync</code>, the selfhost default, has no queue to retry from, so it makes one attempt. Reconcile against the API for anything you cannot afford to miss.</td>
                    </tr>
                    <tr>
                        <td>What counts as delivered</td>
                        <td>Any <code class="doc-inline-code">2xx</code>, on any attempt. Anything else, a timeout, a connection error, a <code class="doc-inline-code">3xx</code>, a <code class="doc-inline-code">4xx</code> or a <code class="doc-inline-code">5xx</code>, is logged as a failed attempt, and the retry rules above decide whether another one follows.</td>
                    </tr>
                    <tr>
                        <td>Redirects</td>
                        <td>Not followed. Return your <code class="doc-inline-code">2xx</code> at the exact URL you registered.</td>
                    </tr>
                    <tr>
                        <td>Allowed endpoints</td>
                        <td>Public <code class="doc-inline-code">http</code> or <code class="doc-inline-code">https</code> URLs only. Loopback, private, reserved and cloud metadata addresses are rejected, and so is a host name that does not resolve, both when you save the webhook and again at send time.</td>
                    </tr>
                    <tr>
                        <td>Delivery log</td>
                        <td>Every attempt is logged, so a retried delivery appears once per attempt. <strong class="text-gray-900 dark:text-white">View recent deliveries</strong> lists the 20 most recent with the event type, response status, duration and time, and entries are pruned after 30 days. The first 500 characters of your response are stored with each entry but are not shown in the list.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <!-- Setup -->
    <section class="doc-section" id="setup">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75a4.5 4.5 0 01-4.884 4.484c-1.076-.091-2.264.071-2.95.904l-7.152 8.684a2.548 2.548 0 11-3.586-3.586l8.684-7.152c.833-.686.995-1.874.904-2.95a4.5 4.5 0 016.336-4.486l-3.276 3.276a3.004 3.004 0 002.25 2.25l3.276-3.276c.256.565.398 1.192.398 1.852z" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M4.867 19.125h.008v.008h-.008v-.008z" />
            </svg>
            Setup
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Webhooks are set up in your account settings: open <strong class="text-gray-900 dark:text-white">Settings</strong>, choose the <strong class="text-gray-900 dark:text-white">Developers</strong> tab, and find <strong class="text-gray-900 dark:text-white">Webhooks</strong> under <strong class="text-gray-900 dark:text-white">API Settings</strong>. If none of your schedules is on Pro, the section says so at the top.
        </p>

        <x-doc-screenshot id="account-settings--developers" alt="The Developers tab of Settings: API Settings, then Webhooks with the Add Webhook form" />
        <ol class="doc-list doc-list-numbered mb-6">
            <li>With no webhook yet, the <strong class="text-gray-900 dark:text-white">Add Webhook</strong> form is already open. Once you have one, open it with <strong class="text-gray-900 dark:text-white">+ Add Webhook</strong> under the list.</li>
            <li>Enter the <strong class="text-gray-900 dark:text-white">Webhook URL</strong>, up to 2,048 characters. It has to be a publicly reachable address: <code class="doc-inline-code">localhost</code>, a private network address and a host name that does not resolve are all refused with "This URL is not allowed." under the field. Use HTTPS: the payload contains buyer names, email addresses and ticket links.</li>
            <li>Optionally add a <strong class="text-gray-900 dark:text-white">Description</strong> of up to 255 characters. It names the webhook in the list; without one the list shows the URL's host.</li>
            <li>Under <strong class="text-gray-900 dark:text-white">Event types</strong>, leave <strong class="text-gray-900 dark:text-white">All events</strong> switched on to receive everything, including any type added later. To receive less, switch it off and untick the types you do not want in the list that appears. Unticking every type saves the same thing as <strong class="text-gray-900 dark:text-white">All events</strong>, so use <strong class="text-gray-900 dark:text-white">Disable</strong> to silence a webhook instead.</li>
            <li>Click <strong class="text-gray-900 dark:text-white">Add Webhook</strong>. The signing secret, a 64-character hex string, is shown once at the top of the section with a copy button. Store it before you leave the page: it cannot be displayed again.</li>
            <li>Press <strong class="text-gray-900 dark:text-white">Test</strong> on the saved webhook and confirm your endpoint answers with a 2xx status. The result is reported as "Test webhook sent successfully (HTTP 200)." or, with the status it did get, "Test webhook failed (HTTP 500)."</li>
        </ol>

        <h3 class="doc-subheading" id="api-subscribe">Adding a webhook from code</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">An automation tool can add and remove its own webhooks with <a href="{{ route('marketing.docs.developer.api') }}#create-webhook" class="doc-link">Create Webhook</a> and <a href="{{ route('marketing.docs.developer.api') }}#delete-webhook" class="doc-link">Delete Webhook</a>. They are the same webhooks as on this page, so one made through the API is listed here too, where you can test it, turn it off or read its deliveries.</p>

        <h3 class="doc-subheading" id="managing">Managing a webhook</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Each saved webhook is one row: its description or, without one, the URL's host, marked <strong class="text-gray-900 dark:text-white">Enabled</strong> or <strong class="text-gray-900 dark:text-white">Disabled</strong>, then its URL, then the event types it receives (the first three and a count of the rest, or <strong class="text-gray-900 dark:text-white">All events</strong>) and when it was last triggered. Three actions sit at the end of the row.
        </p>
        <div class="doc-table-wrap mb-6">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Action</th>
                        <th>What it does</th>
                    </tr>
                </thead>
                <tbody>
                    <tr><td><strong class="text-gray-900 dark:text-white">Disable</strong> or <strong class="text-gray-900 dark:text-white">Enable</strong></td><td>Pauses or resumes the webhook. A disabled webhook receives nothing, not even a retry of a delivery that was already under way, but keeps its secret and its delivery history.</td></tr>
                    <tr><td><strong class="text-gray-900 dark:text-white">Test</strong></td><td>Sends the test payload described under <a href="#testing" class="doc-link">Testing</a>.</td></tr>
                    <tr><td><strong class="text-gray-900 dark:text-white">Edit</strong></td><td>Opens a panel under the row to change the URL, description and event types, with its own <strong class="text-gray-900 dark:text-white">Save</strong>. The three links below sit at the foot of that panel.</td></tr>
                    <tr><td><strong class="text-gray-900 dark:text-white">Regenerate secret</strong></td><td>After a confirmation, issues a new secret, shows it once, and invalidates the old one at once, so update your endpoint in the same sitting.</td></tr>
                    <tr><td><strong class="text-gray-900 dark:text-white">View recent deliveries</strong></td><td>Expands the last 20 attempts with the event type, the response status, the duration and the time. An attempt that got no response reads <code class="doc-inline-code">timeout</code>, whatever the cause.</td></tr>
                    <tr><td><strong class="text-gray-900 dark:text-white">Delete</strong></td><td>After a confirmation, removes the webhook and its delivery log.</td></tr>
                </tbody>
            </table>
        </div>
    </section>

    <!-- Event Types -->
    <section class="doc-section" id="event-types">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 6.75h12M8.25 12h12M8.25 17.25h12M3.75 6.75h.007v.008H3.75V6.75zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zM3.75 12h.007v.008H3.75V12zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm-.375 5.25h.007v.008H3.75v-.008zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z" />
            </svg>
            Event Types
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            These are the seventeen event types you can subscribe to. They are the same list, in the same order, as the boxes under <strong class="text-gray-900 dark:text-white">Event types</strong> on the Add Webhook form.
        </p>
        <div class="doc-table-wrap mb-6">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Event</th>
                        <th>Fires when</th>
                    </tr>
                </thead>
                <tbody>
                    <tr><td class="font-mono text-sm">sale.created</td><td>An order is created: a checkout, an RSVP, an appointment booking, or a sale created through the API. At this point the sale is normally still unpaid. A seat sold from the box office and an attendee added by import send nothing.</td></tr>
                    <tr><td class="font-mono text-sm">sale.paid</td><td>A sale becomes paid: Stripe, PayPal, Payfast, Razorpay or Invoice Ninja confirms the payment, the buyer comes back from a payment link, it is marked paid on the Sales page or through the API, an installment plan's first payment is collected, a platform admin approves a sale held for an amount mismatch, or straight after <code class="doc-inline-code">sale.created</code> for a free order or RSVP.</td></tr>
                    <tr><td class="font-mono text-sm">sale.refunded</td><td>A sale is fully refunded from the Sales page or the API: Refund sends a Stripe, PayPal or Razorpay sale's money back first, and Mark as Refunded records it for any other method. A partial refund leaves the sale paid and sends nothing. Neither does a platform admin's refund of a sale held for an amount mismatch, nor a refund made in the Stripe, PayPal or Razorpay dashboard, which is never reported back.</td></tr>
                    <tr><td class="font-mono text-sm">sale.cancelled</td><td>A sale is cancelled by the owner from the Sales page or the API, or a guest cancels their own free registration or free ticket from its ticket page. Deleting a sale, an abandoned checkout, an unpaid sale that expires and a cancelled appointment booking send nothing.</td></tr>
                    <tr><td class="font-mono text-sm">installment.paid</td><td>A payment of an installment plan is collected. Fires once per payment rather than once per installment, so a four-part plan paid monthly sends four of these, but a buyer who settles the balance in one go sends one that clears several rows. The payload is the sale, with an <code class="doc-inline-code">installment</code> object alongside it.</td></tr>
                    <tr><td class="font-mono text-sm">installment.failed</td><td>A scheduled payment could not be collected. Sent on each failed attempt, not only the final one. Read <code class="doc-inline-code">installment.outcome</code> to tell the two causes apart: <code class="doc-inline-code">declined</code> is a card the bank refused, while <code class="doc-inline-code">dead_plan</code>, <code class="doc-inline-code">duplicate</code>, <code class="doc-inline-code">amount_mismatch</code> and <code class="doc-inline-code">nothing_due</code> mean money arrived but could not be applied and is waiting on the organizer. A declined attempt also carries <code class="doc-inline-code">error</code>, <code class="doc-inline-code">attempt</code>, <code class="doc-inline-code">is_final</code> and <code class="doc-inline-code">next_attempt_at</code>. A payment parked for bank authentication is not a failure and sends nothing.</td></tr>
                    <tr><td class="font-mono text-sm">event.created</td><td>An event is published. Publishing an existing draft counts as a creation.</td></tr>
                    <tr><td class="font-mono text-sm">event.updated</td><td>A published event is saved, whether or not anything changed, an appointment is rescheduled, or a cancelled event is restored. Moving a published event back to draft sends nothing.</td></tr>
                    <tr><td class="font-mono text-sm">event.deleted</td><td>A published event is deleted. The payload is captured before the row is removed.</td></tr>
                    <tr><td class="font-mono text-sm">event.cancelled</td><td>An event is cancelled rather than deleted, in the app or through <a href="{{ route('marketing.docs.developer.api') }}#cancel-event" class="doc-link">Cancel Event</a>. Its payload has <code class="doc-inline-code">is_cancelled</code> set.</td></tr>
                    <tr><td class="font-mono text-sm">event.requested</td><td>Somebody asks to have an event listed on your schedule and it waits for your answer: the request form, an event another schedule adds you to, or an imported event at your venue. An event your schedule accepts by itself sends nothing, and neither does an appointment booking, which is a <code class="doc-inline-code">sale.created</code>.</td></tr>
                    <tr><td class="font-mono text-sm">ticket.scanned</td><td>A ticket or pass QR code is scanned and accepted at check-in.</td></tr>
                    <tr><td class="font-mono text-sm">ticket.booked</td><td>A pass holder reserves a place on a specific date in advance.</td></tr>
                    <tr><td class="font-mono text-sm">ticket.booking_cancelled</td><td>A pass holder releases a place they had reserved.</td></tr>
                    <tr><td class="font-mono text-sm">feedback.submitted</td><td>An attendee submits a rating, and optionally a comment, for an event they attended.</td></tr>
                    <tr><td class="font-mono text-sm">follower.created</td><td>A signed-in person follows your schedule, with its Follow button or by sending it an event where an account is required. Sent at most once a day for each person.</td></tr>
                    <tr><td class="font-mono text-sm">subscriber.confirmed</td><td>Somebody confirms their address for your schedule's email list, or ticks the box for future events when they buy a ticket or register. An address that was only typed in sends nothing. A new subscriber may also become a follower; you get this one delivery, not both.</td></tr>
                </tbody>
            </table>
        </div>

        <h3 class="doc-subheading" id="drafts">Drafts never fire an event webhook</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Saving, cancelling or deleting a draft event sends nothing. The first delivery for a draft is the <code class="doc-inline-code">event.created</code> you get when it is published. The schedule a draft asks to be listed on is told: its owner gets <code class="doc-inline-code">event.requested</code>, as they get the email.</p>

        <h3 class="doc-subheading" id="group-orders">Group orders send one delivery per ticket holder</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">When one buyer checks out for several named guests, each row in the order gets its own <code class="doc-inline-code">sale.*</code> delivery. The primary row carries the totals for the whole group; the guest rows report <code class="doc-inline-code">payment_amount</code> as <code class="doc-inline-code">0</code> so you do not count the money twice. Use <code class="doc-inline-code">is_primary</code> and <code class="doc-inline-code">group_id</code> in the payload to tell them apart.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">A purchase that covered several events carries <code class="doc-inline-code">order_id</code> as well, shared by every row in the order, with <code class="doc-inline-code">is_order_primary</code> set on the one row that anchors it. Money is still reported per group, not per order, so summing <code class="doc-inline-code">payment_amount</code> across an <code class="doc-inline-code">order_id</code> gives the order total without double-counting.</p>
    </section>

    <!-- Payload Format -->
    <section class="doc-section" id="payload">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
            </svg>
            Payload Format
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Every payload uses the same three-key envelope: the type in <code class="doc-inline-code">event</code>, an ISO 8601 <code class="doc-inline-code">timestamp</code>, and the record itself in <code class="doc-inline-code">data</code>. Abbreviated example of a <code class="doc-inline-code">sale.paid</code> delivery:</p>
        <div class="doc-code-block">
            <pre><code>{
    "event": "sale.paid",
    "timestamp": "2026-03-01T12:00:00+00:00",
    "data": {
        "id": "abc123",
        "event_id": "def456",
        "event_name": "Summer Concert",
        "name": "Jane Doe",
        "email": "jane@example.com",
        "status": "paid",
        "payment_amount": 25.00,
        "tickets": [
            { "ticket_id": "ghi789", "quantity": 2, "price": 12.50, "type": "General" }
        ]
    }
}</code></pre>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mt-4 mb-4">
            For <code class="doc-inline-code">sale.*</code>, <code class="doc-inline-code">installment.*</code> and <code class="doc-inline-code">ticket.*</code> the <code class="doc-inline-code">data</code> object is <a href="{{ route('marketing.docs.developer.api') }}#sale-object" class="doc-link">the sale object</a> the Sales API returns, and for <code class="doc-inline-code">event.*</code> it is <a href="{{ route('marketing.docs.developer.api') }}#event-object" class="doc-link">the event object</a> the Events API returns, so one parser can handle both. The real object carries more than the sample above: a sale also includes <code class="doc-inline-code">subdomain</code>, <code class="doc-inline-code">phone</code>, <code class="doc-inline-code">event_date</code>, <code class="doc-inline-code">payment_method</code>, <code class="doc-inline-code">transaction_reference</code>, discount and gift-card totals, <code class="doc-inline-code">total_quantity</code>, <code class="doc-inline-code">group_id</code>, <code class="doc-inline-code">is_primary</code>, <code class="doc-inline-code">order_id</code>, <code class="doc-inline-code">is_order_primary</code> and timestamps, and each ticket row carries <code class="doc-inline-code">is_addon</code>, <code class="doc-inline-code">is_pass</code>, for a pass its usage counters, and on an event with allocated seating the <code class="doc-inline-code">seats</code> it holds. There is no currency field: read the event's <code class="doc-inline-code">ticket_currency_code</code> from the Events API.
        </p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Record IDs are the same encoded strings the API uses, so an <code class="doc-inline-code">id</code> from a payload can go straight into an API path. Timestamps are ISO 8601 in UTC, and an event's <code class="doc-inline-code">starts_at</code> is UTC in <code class="doc-inline-code">Y-m-d H:i:s</code>, as in the API. Every event payload carries <code class="doc-inline-code">is_cancelled</code> and <code class="doc-inline-code">cancelled_at</code>, which is how an <code class="doc-inline-code">event.updated</code> sent when a cancelled event is restored can be told from any other update.
        </p>

        <div class="doc-callout doc-callout-warning">
            <div class="doc-callout-title">Sale payloads contain the ticket secret</div>
            <p>A <code class="doc-inline-code">sale.*</code> webhook always includes the sale's <code class="doc-inline-code">secret</code>, the token that opens the ticket page and its QR code, where the API returns it only to the account that created the event or placed the sale. Treat the whole payload as sensitive: use HTTPS, and do not log it or forward it somewhere public.</p>
        </div>

        <h3 class="doc-subheading">Types with extra fields</h3>
        <ul class="doc-list">
            <li><code class="doc-inline-code">installment.paid</code> and <code class="doc-inline-code">installment.failed</code> add an <code class="doc-inline-code">installment</code> object with <code class="doc-inline-code">sequence</code>, <code class="doc-inline-code">amount</code>, <code class="doc-inline-code">outcome</code>, <code class="doc-inline-code">reference</code> and a <code class="doc-inline-code">plan</code> summary: <code class="doc-inline-code">status</code>, <code class="doc-inline-code">currency</code>, <code class="doc-inline-code">total_amount</code>, <code class="doc-inline-code">amount_paid</code>, <code class="doc-inline-code">amount_remaining</code>, <code class="doc-inline-code">installment_count</code>, <code class="doc-inline-code">installments_paid</code>, <code class="doc-inline-code">next_due_at</code> (a <code class="doc-inline-code">Y-m-d</code> date) and <code class="doc-inline-code">next_amount</code>. A declined attempt has no <code class="doc-inline-code">reference</code>; it carries <code class="doc-inline-code">error</code>, <code class="doc-inline-code">attempt</code>, <code class="doc-inline-code">is_final</code> and <code class="doc-inline-code">next_attempt_at</code> in its place.</li>
            <li><code class="doc-inline-code">ticket.scanned</code> from a pass adds <code class="doc-inline-code">scanned_event_id</code> and <code class="doc-inline-code">scanned_event_date</code>, so you can tell which occurrence the pass was used on.</li>
            <li><code class="doc-inline-code">ticket.booked</code> adds <code class="doc-inline-code">booked_event_id</code> and <code class="doc-inline-code">booked_event_date</code>.</li>
            <li><code class="doc-inline-code">ticket.booking_cancelled</code> adds the same two fields plus <code class="doc-inline-code">forfeited</code>, which is <code class="doc-inline-code">true</code> when the release happened after the cancellation cutoff and the visit was used up.</li>
            <li><code class="doc-inline-code">feedback.submitted</code> does not follow the API shape. Its <code class="doc-inline-code">data</code> holds <code class="doc-inline-code">event_id</code>, <code class="doc-inline-code">event_name</code>, <code class="doc-inline-code">event_date</code>, <code class="doc-inline-code">attendee_name</code>, <code class="doc-inline-code">attendee_email</code>, <code class="doc-inline-code">rating</code> and <code class="doc-inline-code">comment</code>, and it has no <code class="doc-inline-code">id</code>.</li>
            <li><code class="doc-inline-code">event.requested</code>, <code class="doc-inline-code">follower.created</code> and <code class="doc-inline-code">subscriber.confirmed</code> have shapes of their own, each with a <code class="doc-inline-code">schedule</code> object (<code class="doc-inline-code">id</code>, <code class="doc-inline-code">subdomain</code>, <code class="doc-inline-code">name</code>, <code class="doc-inline-code">type</code>) saying which of your schedules it is about. <a href="#schedule-payloads" class="doc-link">See them below</a>.</li>
        </ul>

        <h3 class="doc-subheading" id="schedule-payloads">Requests, followers and subscribers</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">These three are about a schedule, so they go to the account that <strong class="text-gray-900 dark:text-white">owns</strong> it, whoever made the event, and only while the schedule is on Pro or above. An <code class="doc-inline-code">event.requested</code> delivery:</p>
        <div class="doc-code-block">
            <pre><code>{
    "event": "event.requested",
    "timestamp": "2026-03-01T12:00:00+00:00",
    "data": {
        "event_id": "def456",
        "name": "Summer Concert",
        "starts_at": "2026-06-20 23:00:00",
        "duration": 2,
        "timezone": "America/New_York",
        "venue_name": "The Blue Room",
        "sub_schedule": null,
        "requested_by": { "name": "Jane Doe", "email": "jane@example.com", "phone": null },
        "answers": [ { "label": "Expected crowd", "value": "150" } ],
        "message": "Two sets of forty minutes.",
        "review_url": "https://example.com/my-schedule/requests",
        "schedule": { "id": "abc123", "subdomain": "my-schedule", "name": "My Schedule", "type": "venue" }
    }
}</code></pre>
        </div>
        <ul class="doc-list mt-4">
            <li><code class="doc-inline-code">requested_by</code> names the person who filled in your request form. When another schedule adds your schedule to its event, it holds that schedule's name, and <code class="doc-inline-code">email</code> and <code class="doc-inline-code">phone</code> are <code class="doc-inline-code">null</code>.</li>
            <li><code class="doc-inline-code">follower.created</code> carries <code class="doc-inline-code">name</code>, <code class="doc-inline-code">email</code> and <code class="doc-inline-code">followed_at</code>.</li>
            <li><code class="doc-inline-code">subscriber.confirmed</code> carries <code class="doc-inline-code">name</code>, <code class="doc-inline-code">email</code>, <code class="doc-inline-code">language</code>, <code class="doc-inline-code">source</code> and <code class="doc-inline-code">confirmed_at</code>. <code class="doc-inline-code">source</code> is <code class="doc-inline-code">guest_panel</code> or <code class="doc-inline-code">guest_modal</code> for a sign-up on your schedule's page, <code class="doc-inline-code">embed</code> for the form on your own site and <code class="doc-inline-code">checkout</code> for a buyer who ticked the box.</li>
        </ul>
    </section>

    <!-- Headers -->
    <section class="doc-section" id="headers">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M17.25 6.75L22.5 12l-5.25 5.25m-10.5 0L1.5 12l5.25-5.25m7.5-3l-4.5 16.5" />
            </svg>
            Request Headers
        </h2>
        <div class="doc-table-wrap mb-6">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Header</th>
                        <th>Description</th>
                    </tr>
                </thead>
                <tbody>
                    <tr><td class="font-mono text-sm">X-Webhook-Signature</td><td>HMAC-SHA256 signature: <code class="doc-inline-code">sha256=&lt;hex&gt;</code></td></tr>
                    <tr><td class="font-mono text-sm">X-Webhook-Event</td><td>The event type (e.g. <code class="doc-inline-code">sale.paid</code>), matching <code class="doc-inline-code">event</code> in the body</td></tr>
                    <tr><td class="font-mono text-sm">X-Webhook-Timestamp</td><td>ISO 8601 time this attempt was sent. The <code class="doc-inline-code">timestamp</code> in the body is fixed when the payload is built and stays the same on every attempt, so this header can be a moment later than it, and on a retry a minute or more later.</td></tr>
                    <tr><td class="font-mono text-sm">Content-Type</td><td><code class="doc-inline-code">application/json</code></td></tr>
                    <tr><td class="font-mono text-sm">User-Agent</td><td><code class="doc-inline-code">EventSchedule-Webhook/1.0</code></td></tr>
                </tbody>
            </table>
        </div>
    </section>

    <!-- Signature Verification -->
    <section class="doc-section" id="verification">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25a3 3 0 013 3m3 0a6 6 0 01-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1121.75 8.25z" />
            </svg>
            Signature Verification
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Every webhook includes an <code class="doc-inline-code">X-Webhook-Signature</code> header containing an HMAC-SHA256 hash of the raw request body, signed with your webhook secret. Always verify this signature before processing the payload.
        </p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            The signature covers the request body exactly as sent and nothing else, so hash the raw bytes before any JSON parsing or re-encoding. Compare with a constant-time function, never with <code class="doc-inline-code">==</code>.
        </p>

        <h3 class="doc-subheading">PHP</h3>
        <div class="doc-code-block">
            <pre><code>$payload = file_get_contents('php://input');
$signature = $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? '';

$expected = 'sha256=' . hash_hmac('sha256', $payload, $webhookSecret);

if (!hash_equals($expected, $signature)) {
    http_response_code(401);
    exit('Invalid signature');
}

$data = json_decode($payload, true);</code></pre>
        </div>

        <h3 class="doc-subheading">Node.js</h3>
        <div class="doc-code-block">
            <pre><code>const crypto = require('crypto');

function verifyWebhook(body, signature, secret) {
    const expected = Buffer.from('sha256=' +
        crypto.createHmac('sha256', secret).update(body).digest('hex'));
    const received = Buffer.from(signature || '');
    // timingSafeEqual throws when the lengths differ
    return expected.length === received.length &&
        crypto.timingSafeEqual(expected, received);
}</code></pre>
        </div>

        <h3 class="doc-subheading">Python</h3>
        <div class="doc-code-block">
            <pre><code>import hmac, hashlib

def verify_webhook(body: bytes, signature: str, secret: str) -> bool:
    expected = 'sha256=' + hmac.new(
        secret.encode(), body, hashlib.sha256
    ).hexdigest()
    return hmac.compare_digest(expected, signature)</code></pre>
        </div>
    </section>

    <!-- Best Practices -->
    <section class="doc-section" id="best-practices">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M11.35 3.836c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15a2.25 2.25 0 012.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m8.9-4.414c.376.023.75.05 1.124.08 1.131.094 1.976 1.057 1.976 2.192V16.5A2.25 2.25 0 0118 18.75h-2.25m-7.5-10.5H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V18.75m-7.5-10.5h6.375c.621 0 1.125.504 1.125 1.125v9.375m-8.25-3l1.5 1.5 3-3.75" />
            </svg>
            Best Practices
        </h2>
        <ul class="doc-list">
            <li><strong class="text-gray-900 dark:text-white">Respond quickly.</strong> Return a 2xx status within 5 seconds. Queue the real work and acknowledge receipt first: a slower reply is recorded as a timeout and retried, so work that finished after the deadline can reach you twice.</li>
            <li><strong class="text-gray-900 dark:text-white">Verify signatures.</strong> Always validate the <code class="doc-inline-code">X-Webhook-Signature</code> header before processing any payload, and reject anything that does not match.</li>
            <li><strong class="text-gray-900 dark:text-white">Treat each delivery as the latest state.</strong> One record can be reported many times in ordinary use: <code class="doc-inline-code">event.updated</code> fires on every save of a published event, and a retry repeats the same body when your endpoint handled it but answered late or with a <code class="doc-inline-code">5xx</code>. Key on <code class="doc-inline-code">data.id</code> together with <code class="doc-inline-code">event</code>, and fall back to the event and attendee for <code class="doc-inline-code">feedback.submitted</code>, which has no id.</li>
            <li><strong class="text-gray-900 dark:text-white">Answer at the registered URL.</strong> Redirects are not followed, so a 301 from <code class="doc-inline-code">http</code> to <code class="doc-inline-code">https</code> or from a bare domain to <code class="doc-inline-code">www</code> is recorded as a failure, and a <code class="doc-inline-code">3xx</code> is not retried. Register the final URL.</li>
            <li><strong class="text-gray-900 dark:text-white">Use HTTPS.</strong> Payloads carry buyer names, email addresses and ticket secrets, so they should never cross the network in the clear.</li>
            <li><strong class="text-gray-900 dark:text-white">Reconcile what you cannot miss.</strong> Retries cover a blip of a minute or two, not an outage: after the third attempt, or after a <code class="doc-inline-code">3xx</code> or <code class="doc-inline-code">4xx</code>, a delivery is not tried again, and an install on the sync queue makes only the one attempt. After an outage on your side, catch up from the <a href="{{ route('marketing.docs.developer.api') }}#list-sales" class="doc-link">Sales API</a>, for example with <code class="doc-inline-code">GET /api/sales?status=refunded</code>.</li>
            <li><strong class="text-gray-900 dark:text-white">Monitor deliveries.</strong> Open <strong class="text-gray-900 dark:text-white">Edit</strong> on a webhook and then <strong class="text-gray-900 dark:text-white">View recent deliveries</strong> to see what each attempt got back. The list shows the status your endpoint returned and how long it took, not the response body, so return a status code that tells the failures apart.</li>
        </ul>
    </section>

    <!-- Test Ping -->
    <section class="doc-section" id="testing">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9.75 3.104v5.714a2.25 2.25 0 01-.659 1.591L5 14.5M9.75 3.104c-.251.023-.501.05-.75.082m.75-.082a24.301 24.301 0 014.5 0m0 0v5.714c0 .597.237 1.17.659 1.591L19.8 15.3M14.25 3.104c.251.023.501.05.75.082M19.8 15.3l-1.57.393A9.065 9.065 0 0112 15a9.065 9.065 0 00-6.23.693L5 14.5m14.8.8l1.402 1.402c1.232 1.232.65 3.318-1.067 3.611A48.309 48.309 0 0112 21c-2.773 0-5.491-.235-8.135-.687-1.718-.293-2.3-2.379-1.067-3.61L5 14.5" />
            </svg>
            Testing
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">
            Use the <strong class="text-gray-900 dark:text-white">Test</strong> button in your webhook settings to send a test payload. The test event uses the type <code class="doc-inline-code">webhook.test</code> with an empty data object:
        </p>
        <div class="doc-code-block">
            <pre><code>{
    "event": "webhook.test",
    "timestamp": "2026-03-01T12:00:00+00:00",
    "data": {}
}</code></pre>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mt-4">
            The test is signed and sent exactly like a real delivery, with the same headers and the same 5 second timeout, so it verifies your signature check as well as your URL. It ignores the event types you subscribed to, it is sent even to a disabled webhook, and it works whatever plan your schedules are on, which makes it the quickest way to prove the endpoint itself before you wait for real activity. It is sent once, so a failed test is not retried, and the result is written to the delivery log alongside everything else.
        </p>
    </section>

    <!-- See Also -->
    <section class="doc-section" id="see-also">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 003 8.25v10.5A2.25 2.25 0 005.25 21h10.5A2.25 2.25 0 0018 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" />
            </svg>
            See Also
        </h2>
        <ul class="doc-list">
            <li><a href="{{ route('marketing.docs.developer.api') }}" class="doc-link">REST API Reference</a> - The same records over HTTP, for anything you need to pull rather than be pushed</li>
            <li><a href="{{ route('marketing.docs.account_settings') }}#webhooks" class="doc-link">Account Settings</a> - Where webhooks, API keys and connected services are configured</li>
            <li><a href="{{ route('marketing.docs.tickets') }}" class="doc-link">Selling Tickets</a> - The ticketing and check-in features behind the sale and scan events</li>
        </ul>
    </section>
</x-docs-page>
