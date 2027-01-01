<x-docs-page
    key="selfhost/docker"
    title="Selfhost Event Schedule with Docker Compose - Event Schedule"
    description="Run Event Schedule from its ready Docker image: four commands to start, HTTPS behind a proxy, email and Stripe, backups and updates."
    lede="Run your own event calendar and ticketing from a ready Docker image: one container for the app, one for its database, and no PHP or cron to set up on the host."
>
    <x-slot:toc>
        <x-doc-nav-link href="#overview">Overview</x-doc-nav-link>
        <x-doc-nav-link href="#requirements">Requirements</x-doc-nav-link>
        <x-doc-nav-link href="#get-files">1. Get the Compose File</x-doc-nav-link>
        <x-doc-nav-link href="#start">2. Start It</x-doc-nav-link>
        <x-doc-nav-link href="#https">3. Serve It Over HTTPS</x-doc-nav-link>
        <x-doc-nav-link href="#email">4. Set Up Email</x-doc-nav-link>
        <x-doc-nav-link href="#payments">5. Sell Tickets</x-doc-nav-link>
        <x-doc-nav-link href="#app-key">The Application Key</x-doc-nav-link>
        <x-doc-nav-link href="#backups">Backups</x-doc-nav-link>
        <x-doc-nav-link href="#updating">Updating</x-doc-nav-link>
        <x-doc-nav-link href="#source">Build From the Source</x-doc-nav-link>
        <x-doc-nav-link href="#troubleshooting">Troubleshooting</x-doc-nav-link>
    </x-slot:toc>

    <section id="overview" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
            </svg>
            Overview
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-6">Event Schedule comes as a ready image, <code class="doc-inline-code">ghcr.io/eventschedule/eventschedule</code>, built and tested from each release for Intel/AMD and ARM machines. You download one Compose file and start it. Nothing is compiled on your machine.</p>

        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Service</th>
                        <th>What it does</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">app</span></td>
                        <td>The app, on port 8080 of the host: the web server, PHP and the scheduler in one container. The scheduler is the cron entry of a manual install, and runs reminders, scheduled newsletters, calendar sync and the queue. Uploads and the application key are in the <code class="doc-inline-code">storage</code> volume.</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">db</span></td>
                        <td>MariaDB 11.4, with its data in the <code class="doc-inline-code">db</code> volume.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">A Docker install is a full selfhosted install: every feature is on, with no plan or license key. The <a href="{{ route('marketing.docs.selfhost') }}#differences" class="doc-link">Selfhost overview</a> lists how it differs from the hosted service. To install without Docker, follow the <a href="{{ route('marketing.docs.selfhost.installation') }}" class="doc-link">manual installation guide</a>. On a Synology NAS, the <a href="{{ route('marketing.docs.selfhost.synology') }}" class="doc-link">Synology guide</a> walks through the same setup in Container Manager. To change the code, <a href="#source" class="doc-link">build it from the source</a>.</p>
    </section>

    <section id="requirements" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12c0 1.268-.63 2.39-1.593 3.068a3.745 3.745 0 01-1.043 3.296 3.745 3.745 0 01-3.296 1.043A3.745 3.745 0 0112 21c-1.268 0-2.39-.63-3.068-1.593a3.746 3.746 0 01-3.296-1.043 3.745 3.745 0 01-1.043-3.296A3.745 3.745 0 013 12c0-1.268.63-2.39 1.593-3.068a3.745 3.745 0 011.043-3.296 3.746 3.746 0 013.296-1.043A3.746 3.746 0 0112 3c1.268 0 2.39.63 3.068 1.593a3.746 3.746 0 013.296 1.043 3.745 3.745 0 011.043 3.296A3.745 3.745 0 0121 12z" />
            </svg>
            Requirements
        </h2>
        <ul class="doc-list">
            <li>Docker Engine 24 or newer, with the Compose v2 plugin (<code class="doc-inline-code">docker compose</code>, not <code class="doc-inline-code">docker-compose</code>)</li>
            <li>For anything beyond a local test, a domain name and a reverse proxy that serves HTTPS (<a href="#https" class="doc-link">step 3</a>)</li>
        </ul>
    </section>

    <section id="get-files" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 7.5l3 2.25-3 2.25m4.5 0h3m-9 8.25h13.5A2.25 2.25 0 0021 18V6a2.25 2.25 0 00-2.25-2.25H5.25A2.25 2.25 0 003 6v12a2.25 2.25 0 002.25 2.25z" />
            </svg>
            1. Get the Compose File
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Make a folder, download <code class="doc-inline-code">docker-compose.yml</code> into it, and put a database password in a file named <code class="doc-inline-code">.env</code> beside it. The third line makes up a long random password:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>bash</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>mkdir eventschedule &amp;&amp; cd eventschedule
curl -fsSLO https://raw.githubusercontent.com/eventschedule/dockerfiles/main/image/docker-compose.yml
echo "DB_PASSWORD=$(openssl rand -hex 24)" &gt; .env</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Every setting of the app goes in this <code class="doc-inline-code">.env</code>, one per line, and your <code class="doc-inline-code">docker-compose.yml</code> stays as it came. If something else already uses port 8080, add <code class="doc-inline-code">PORT=8090</code> and the address to match, <code class="doc-inline-code">APP_URL=http://localhost:8090</code>.</p>
    </section>

    <section id="start" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5.25 5.653c0-.856.917-1.398 1.667-.986l11.54 6.348a1.125 1.125 0 010 1.971l-11.54 6.347a1.125 1.125 0 01-1.667-.985V5.653z" />
            </svg>
            2. Start It
        </h2>
        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>bash</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>docker compose up -d</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">The first start waits for the database and makes its tables. If the page does not open yet, <code class="doc-inline-code">docker compose logs -f app</code> shows how far it is; it ends with "ready at" and your address.</p>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Then open <code class="doc-inline-code">http://localhost:8080/sign_up</code> and create your account. The first account on the install becomes its admin, whether it is made with a password or with Google or Facebook sign-in, and public sign-up closes once it exists: you add people from a schedule's Team tab, or reopen sign-up with <code class="doc-inline-code">ALLOW_REGISTRATION=true</code> in <code class="doc-inline-code">.env</code>.</p>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Crash reports to the developers stay off unless you tick <span class="font-semibold text-gray-900 dark:text-white">Report errors to the developers</span> on that page. The answer is kept in the storage volume; to change it later, set <code class="doc-inline-code">REPORT_ERRORS</code> to <code class="doc-inline-code">true</code> or <code class="doc-inline-code">false</code> in <code class="doc-inline-code">.env</code>.</p>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">No setup wizard</div>
            <p>A manual install opens on a browser setup wizard. The Docker install does not need it: the database is configured by Compose, and the migrations have already run, so you go straight to creating your account.</p>
        </div>
    </section>

    <section id="https" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />
            </svg>
            3. Serve It Over HTTPS
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Outside a local test, put the app behind a reverse proxy that serves HTTPS, and tell the app its address in <code class="doc-inline-code">.env</code>:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>.env</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>APP_URL=https://events.example.com</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">The container takes the rest from that address: with <code class="doc-inline-code">https://</code> it sends the session cookie over HTTPS only and believes the proxy when it says how the visit came in (<code class="doc-inline-code">APP_ENV=production</code>, <code class="doc-inline-code">SESSION_SECURE_COOKIE=true</code>, <code class="doc-inline-code">TRUSTED_PROXIES=*</code>). You can set any of the three yourself, for example <code class="doc-inline-code">TRUSTED_PROXIES</code> to the address of your proxy. <a href="{{ route('marketing.docs.selfhost.installation') }}#reverse-proxy" class="doc-link">Running behind a reverse proxy</a> has the details.</p>

        <p class="text-gray-600 dark:text-gray-300 mb-4">With Caddy, the whole proxy configuration is:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>Caddyfile</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>events.example.com {
    reverse_proxy localhost:8080
}</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Nginx Proxy Manager, Traefik and SWAG work the same way: point them at port 8080, and have them pass <code class="doc-inline-code">Host</code> and <code class="doc-inline-code">X-Forwarded-Proto</code> on. When the proxy runs on the same machine, outside Docker, add this line too, so that nobody reaches the app around the proxy:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>.env</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>PORT=127.0.0.1:8080</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">A container reads <code class="doc-inline-code">.env</code> when it is created, so apply any change to it with:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>bash</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>docker compose up -d</code></pre>
        </div>
    </section>

    <section id="email" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75" />
            </svg>
            4. Set Up Email
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Email carries ticket confirmations, password resets and team invites, so set it up before you sell anything. Sign in and open <strong class="text-gray-900 dark:text-white">Admin &gt; System &gt; Email</strong>: pick your provider, type the user name and password, and it sends you a test. Nothing has to be restarted.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Or add your SMTP server to <code class="doc-inline-code">.env</code>, which then goes before the page. A version without an Email page there is set up this way:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>.env</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=you@example.com
MAIL_PASSWORD=your-smtp-password
MAIL_FROM_ADDRESS=events@example.com
MAIL_FROM_NAME="Your Venue"</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Port 465 uses SSL and any other port upgrades with STARTTLS. Run <code class="doc-inline-code">docker compose up -d</code> to apply it. The <a href="{{ route('marketing.docs.selfhost.email') }}" class="doc-link">Email guide</a> covers both ways, the other drivers and what is sent when.</p>
    </section>

    <section id="payments" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5z" />
            </svg>
            5. Sell Tickets
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">On a selfhosted install, the money from every ticket sale goes to one Stripe account that you control, and event creators have nothing to connect. Add your keys and the webhook's signing secret to <code class="doc-inline-code">.env</code>:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>.env</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>STRIPE_PLATFORM_KEY=pk_live_...
STRIPE_PLATFORM_SECRET=sk_live_...
STRIPE_PLATFORM_WEBHOOK_SECRET=whsec_...</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">The webhook points at <code class="doc-inline-code">https://events.example.com/stripe/webhook</code> with the <code class="doc-inline-code">checkout.session.completed</code> event; until its secret is set, no sale is marked paid. After <code class="doc-inline-code">docker compose up -d</code>, edit an event, open its Tickets tab, choose Sell tickets and set the payment method to Stripe. The <a href="{{ route('marketing.docs.selfhost.stripe') }}#selfhosted-users" class="doc-link">Payments guide</a> walks through each step, and covers PayPal, Payfast, Razorpay and Invoice Ninja.</p>
    </section>

    <section id="app-key" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25a3 3 0 013 3m3 0a6 6 0 01-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1121.75 8.25z" />
            </svg>
            The Application Key
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4"><code class="doc-inline-code">APP_KEY</code> encrypts what the app saves and has to read back, such as payment and mail passwords. Each install makes its own on its first start and keeps it in the <code class="doc-inline-code">storage</code> volume, as <code class="doc-inline-code">app_key</code>, so updates and new containers go on using it. There is nothing to set.</p>

        <div class="doc-callout doc-callout-warning">
            <div class="doc-callout-title">Keep a copy of the key</div>
            <p>A database restored without the key it was encrypted with loses every saved credential. The <a href="#backups" class="doc-link">backup</a> of the <code class="doc-inline-code">storage</code> volume below holds it.</p>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">To bring a key from another install, put it in <code class="doc-inline-code">.env</code> as <code class="doc-inline-code">APP_KEY=base64:your-key-here</code> before the first start. It is used instead.</p>
    </section>

    <section id="backups" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z" />
            </svg>
            Backups
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Everything is in two volumes: <code class="doc-inline-code">db</code> (the database) and <code class="doc-inline-code">storage</code> (uploaded images and files, and the <a href="#app-key" class="doc-link">application key</a>). Compose prefixes them with the folder name, so in an <code class="doc-inline-code">eventschedule</code> folder they are <code class="doc-inline-code">eventschedule_db</code> and <code class="doc-inline-code">eventschedule_storage</code>.</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>bash</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code># The database
docker compose exec -T db sh -c 'mariadb-dump -ueventschedule -p"$MARIADB_PASSWORD" eventschedule' &gt; eventschedule-$(date +%F).sql

# Uploaded files and the key
docker run --rm -v eventschedule_storage:/data -v "$PWD":/backup alpine \
  tar czf /backup/storage-$(date +%F).tar.gz -C /data .</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Keep <code class="doc-inline-code">.env</code> with them, and all three off the server: together they hold every password of the install.</p>
    </section>

    <section id="updating" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" />
            </svg>
            Updating
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Take a <a href="#backups" class="doc-link">backup</a>, then get the new image and start it:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>bash</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>docker compose pull
docker compose up -d</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">The app updates its database as it starts. App Update, in the app, says when a new version is out and gives the same commands; there is no Update button there, because the app's files belong to the image.</p>

        <p class="text-gray-600 dark:text-gray-300 mb-4">To stay on one release, add a line such as <code class="doc-inline-code">VERSION=1.0.164</code> to <code class="doc-inline-code">.env</code>, and change it when you want to move. The <a href="https://github.com/eventschedule/eventschedule/releases" target="_blank" rel="noopener noreferrer" class="doc-link">release notes</a> list what each one changes.</p>

        <p class="text-gray-600 dark:text-gray-300 mb-4">If you built the containers yourself, <a href="#source-updating" class="doc-link">update them from the source</a> instead.</p>
    </section>

    <section id="source" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 7.5l3 2.25-3 2.25m4.5 0h3m-9 8.25h13.5A2.25 2.25 0 0021 18V6a2.25 2.25 0 00-2.25-2.25H5.25A2.25 2.25 0 003 6v12a2.25 2.25 0 002.25 2.25z" />
            </svg>
            Build From the Source
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">The <a href="https://github.com/eventschedule/dockerfiles" target="_blank" rel="noopener noreferrer" class="doc-link">eventschedule/dockerfiles</a> repository also builds the app from its source, for people who change the code. It starts four containers: <code class="doc-inline-code">app</code> (PHP), <code class="doc-inline-code">web</code> (Nginx, on port 8080), <code class="doc-inline-code">db</code> (MariaDB 11) and <code class="doc-inline-code">scheduler</code>. An install that already runs this way goes on working and can stay as it is. Do not put the ready image's <code class="doc-inline-code">docker-compose.yml</code> into its folder: that one keeps its data in another volume and would start with an empty database.</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>bash</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>git clone https://github.com/eventschedule/dockerfiles.git eventschedule
cd eventschedule</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">The repository ships a working <code class="doc-inline-code">.env</code> for a local test. Set <code class="doc-inline-code">DB_PASSWORD</code> and <code class="doc-inline-code">APP_URL</code> in it. The image makes an application key when it is built, and a rebuild makes another one, which signs everybody out and loses saved passwords. So make one key and keep it in <code class="doc-inline-code">.env</code>:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>bash</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>docker compose run --rm app php artisan key:generate --show</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">This first command also builds the image, which takes several minutes. The last line it prints is the key: uncomment the <code class="doc-inline-code">APP_KEY=</code> line in <code class="doc-inline-code">.env</code> and paste it in, <code class="doc-inline-code">base64:</code> included. Then start it:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>bash</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>docker compose up -d</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Behind an HTTPS proxy this setup needs all four lines, not <code class="doc-inline-code">APP_URL</code> alone:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>.env</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>APP_ENV=production
APP_URL=https://events.example.com
SESSION_SECURE_COOKIE=true
TRUSTED_PROXIES=*</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">For SWAG, the repository has <code class="doc-inline-code">eventschedule.subdomain.conf.sample</code> for its proxy-confs folder. To keep the port to the machine itself, change the port of the <code class="doc-inline-code">web</code> service in <code class="doc-inline-code">docker-compose.yml</code> to <code class="doc-inline-code">"127.0.0.1:8080:80"</code>. The rest of this page holds here too, except for the backup: the database volume is <code class="doc-inline-code">eventschedule_dbdata</code> with its password in <code class="doc-inline-code">$MYSQL_PASSWORD</code>, and the application key is in <code class="doc-inline-code">.env</code>, not in the <code class="doc-inline-code">storage</code> volume.</p>

        <h3 id="source-updating" class="doc-subheading">Updating a build of your own</h3>

        <p class="text-gray-600 dark:text-gray-300 mb-4">The app's source is copied in when the image is built, so updating means building it again. Take a backup first. If your <code class="doc-inline-code">.env</code> has no <code class="doc-inline-code">APP_KEY</code>, save the key the install runs on before you build:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>bash</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>grep -q '^APP_KEY=.' .env || (echo; docker compose exec -T app grep '^APP_KEY=' .env) &gt;&gt; .env</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Docker caches the step that copies the source, so build without the cache, then recreate the containers:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>bash</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>git pull
docker compose build --no-cache
docker compose up -d</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">If <code class="doc-inline-code">git pull</code> refuses because you edited <code class="doc-inline-code">.env</code>, run all three of these instead, which keep your copy, then go on with the build. If it names <code class="doc-inline-code">docker-compose.yml</code> too, note your change, run <code class="doc-inline-code">git checkout docker-compose.yml</code> first, and make the change again after.</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>bash</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>cp .env my.env &amp;&amp; git checkout .env
git pull
cp my.env .env</code></pre>
        </div>

        <div class="doc-callout doc-callout-warning">
            <div class="doc-callout-title">Not the Update button</div>
            <p>Version 1.0.153 and earlier show an Update button in App Update on this setup. Do not use it: it would rewrite the files inside the running <code class="doc-inline-code">app</code> container, which are replaced by the image the next time the container is created, while the <code class="doc-inline-code">web</code> and <code class="doc-inline-code">scheduler</code> containers kept the old ones.</p>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">The image builds from the <code class="doc-inline-code">main</code> branch. To stay on a release instead, add a line such as <code class="doc-inline-code">APP_REF=v1.0.154</code> to <code class="doc-inline-code">.env</code>, and change it when you update: the <code class="doc-inline-code">app</code>, <code class="doc-inline-code">web</code> and <code class="doc-inline-code">scheduler</code> services all build from it. A <code class="doc-inline-code">docker-compose.yml</code> from before 2026-12-10 names <code class="doc-inline-code">APP_REF</code> on each service instead; <code class="doc-inline-code">git pull</code> brings the new one. The <a href="https://github.com/eventschedule/eventschedule/releases" target="_blank" rel="noopener noreferrer" class="doc-link">release notes</a> list what each one changes.</p>
    </section>

    <section id="troubleshooting" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
            </svg>
            Troubleshooting
        </h2>
        <h3 class="doc-subheading">Every page redirects to itself</h3>

        <p class="text-gray-600 dark:text-gray-300 mb-4">The app believes each visit came in over plain HTTP and sends it to HTTPS again. Your proxy has to pass <code class="doc-inline-code">X-Forwarded-Proto: https</code> on. If you set <code class="doc-inline-code">TRUSTED_PROXIES</code> yourself, it has to name that proxy.</p>

        <h3 class="doc-subheading">Page Expired when signing in</h3>

        <p class="text-gray-600 dark:text-gray-300 mb-4"><code class="doc-inline-code">APP_URL</code> starts with <code class="doc-inline-code">https://</code> and you opened a plain <code class="doc-inline-code">http://</code> address, where the browser does not send the cookie back. Open the address in <code class="doc-inline-code">APP_URL</code>. For a local test, set it to the <code class="doc-inline-code">http://</code> one.</p>

        <h3 class="doc-subheading">Links in emails point to localhost</h3>

        <p class="text-gray-600 dark:text-gray-300 mb-4"><code class="doc-inline-code">APP_URL</code> is still <code class="doc-inline-code">http://localhost:8080</code>. Set it to the address people use, then run <code class="doc-inline-code">docker compose up -d</code>.</p>

        <h3 class="doc-subheading">A setting in .env does nothing</h3>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Run <code class="doc-inline-code">docker compose up -d</code> after a change: a restart keeps the old settings. If it still does nothing, your <code class="doc-inline-code">docker-compose.yml</code> is from before January 2027 and hands over only the address, the database and the mail settings. Download it again as in <a href="#get-files" class="doc-link">step 1</a>, or add <code class="doc-inline-code">env_file: .env</code> to its <code class="doc-inline-code">app</code> service.</p>

        <h3 class="doc-subheading">Everybody was signed out after an update</h3>

        <p class="text-gray-600 dark:text-gray-300 mb-4">The application key changed. With the ready image that happens only when the <code class="doc-inline-code">storage</code> volume was deleted or left behind, for example because the folder was renamed. In a build of your own, the rebuilt image made a new one: see <a href="#source" class="doc-link">Build From the Source</a>. Credentials saved under a lost key have to be entered again.</p>

        <h3 class="doc-subheading">Reminders and scheduled newsletters are not sent</h3>

        <p class="text-gray-600 dark:text-gray-300 mb-4">The scheduler runs inside the <code class="doc-inline-code">app</code> container. Admin &gt; System &gt; Queue shows when it last ran, and <code class="doc-inline-code">docker compose logs app</code> what it said.</p>
    </section>
</x-docs-page>
