<x-docs-page
    key="selfhost/synology"
    title="Selfhost Event Schedule on a Synology NAS - Event Schedule"
    description="Run Event Schedule on a Synology NAS with Container Manager: HTTPS from DSM's reverse proxy, nightly backups to Hyper Backup, and updates."
    lede="Run your own event calendar and ticketing on a Synology NAS: the Docker setup in Container Manager, HTTPS from DSM's own reverse proxy and certificate, and backups that Hyper Backup picks up."
>
    <x-slot:toc>
        <x-doc-nav-link href="#overview">Overview</x-doc-nav-link>
        <x-doc-nav-link href="#requirements">Requirements</x-doc-nav-link>
        <x-doc-nav-link href="#container-manager">1. Install Container Manager</x-doc-nav-link>
        <x-doc-nav-link href="#ssh">2. Turn On SSH</x-doc-nav-link>
        <x-doc-nav-link href="#get-files">3. Get the Compose File</x-doc-nav-link>
        <x-doc-nav-link href="#start">4. Start It</x-doc-nav-link>
        <x-doc-nav-link href="#https">5. Serve It Over HTTPS</x-doc-nav-link>
        <x-doc-nav-link href="#email-payments">6. Email and Tickets</x-doc-nav-link>
        <x-doc-nav-link href="#backups">Backups</x-doc-nav-link>
        <x-doc-nav-link href="#updating">Updating</x-doc-nav-link>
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
        <p class="text-gray-600 dark:text-gray-300 mb-4">A Synology NAS runs Event Schedule with the same ready Docker image as any other server: the <a href="{{ route('marketing.docs.selfhost.docker') }}" class="doc-link">Docker guide</a> explains its two containers, the app and its database. This page is the Synology way through it: Container Manager runs the containers, DSM's reverse proxy and Let's Encrypt certificate serve it over HTTPS, Task Scheduler takes the backups and Hyper Backup keeps them.</p>

        <p class="text-gray-600 dark:text-gray-300 mb-6">A few steps are commands typed over SSH: starting the app, and getting a new version. Everything else is done in DSM. The install is a full selfhosted install, with every feature on and no plan or license key.</p>
    </section>

    <section id="requirements" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12c0 1.268-.63 2.39-1.593 3.068a3.745 3.745 0 01-1.043 3.296 3.745 3.745 0 01-3.296 1.043A3.745 3.745 0 0112 21c-1.268 0-2.39-.63-3.068-1.593a3.746 3.746 0 01-3.296-1.043 3.745 3.745 0 01-1.043-3.296A3.745 3.745 0 013 12c0-1.268.63-2.39 1.593-3.068a3.745 3.745 0 011.043-3.296 3.746 3.746 0 013.296-1.043A3.746 3.746 0 0112 3c1.268 0 2.39.63 3.068 1.593a3.746 3.746 0 013.296 1.043 3.745 3.745 0 011.043 3.296A3.745 3.745 0 0121 12z" />
            </svg>
            Requirements
        </h2>
        <ul class="doc-list">
            <li>A Synology model that can install Container Manager, on DSM 7.2 or newer. Synology lists the models on the <a href="https://www.synology.com/en-global/dsm/packages/ContainerManager" target="_blank" rel="noopener noreferrer" class="doc-link">Container Manager package page</a>: the Plus, xs and rack models, and a few ARM models such as the DS223 and DS423.</li>
            <li>Container Manager 24.0.2 or newer, which brings the <code class="doc-inline-code">docker compose</code> command this page uses. Package Center keeps it up to date.</li>
            <li>An administrator account on the NAS, for SSH.</li>
            <li>Internet access on the NAS, to download the image.</li>
            <li>For anything beyond your own network, a domain name that points at your router (your own, or a free Synology DDNS name such as <code class="doc-inline-code">yourname.synology.me</code>), with ports 80 and 443 forwarded to the NAS.</li>
        </ul>
    </section>

    <section id="container-manager" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5.25 14.25h13.5m-13.5 0a3 3 0 01-3-3V6a3 3 0 013-3h13.5a3 3 0 013 3v5.25a3 3 0 01-3 3m-13.5 0a3 3 0 00-3 3V21h19.5v-3.75a3 3 0 00-3-3M6 8.25h.008v.008H6V8.25zm0 9h.008v.008H6v-.008z" />
            </svg>
            1. Install Container Manager
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Open <strong>Package Center</strong>, search for <strong>Container Manager</strong> and install it. Then make a shared folder for your containers if you do not have one: <strong>Control Panel &gt; Shared Folder &gt; Create</strong>, named <code class="doc-inline-code">docker</code>. This page assumes it is on the first volume, at <code class="doc-inline-code">/volume1/docker</code>; change the number in the commands if yours is elsewhere.</p>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Install the <strong>Text Editor</strong> package too. It edits the settings file from File Station later on.</p>
    </section>

    <section id="ssh" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 7.5l3 2.25-3 2.25m4.5 0h3m-9 8.25h13.5A2.25 2.25 0 0021 18V6a2.25 2.25 0 00-2.25-2.25H5.25A2.25 2.25 0 003 6v12a2.25 2.25 0 002.25 2.25z" />
            </svg>
            2. Turn On SSH
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Go to <strong>Control Panel &gt; Terminal &amp; SNMP</strong>, tick <strong>Enable SSH service</strong> and click <strong>Apply</strong>. Then connect from your computer with an administrator account, using the NAS's address (Terminal on a Mac or Linux, PowerShell on Windows):</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>bash</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>ssh your-admin-user@192.168.1.20</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Docker commands on DSM need <code class="doc-inline-code">sudo</code>, which asks for the same password. You can turn SSH off again once the install is running, and back on when you update.</p>
    </section>

    <section id="get-files" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
            </svg>
            3. Get the Compose File
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Make a folder for the app, download <code class="doc-inline-code">docker-compose.yml</code> into it, and write its settings file: a database password, and the address you will open the app at for now, which is the NAS's own address on port 8080. Put your NAS's address in the last line:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>bash</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>mkdir -p /volume1/docker/eventschedule
cd /volume1/docker/eventschedule
curl -fsSLO https://raw.githubusercontent.com/eventschedule/dockerfiles/main/image/docker-compose.yml
echo "DB_PASSWORD=$(openssl rand -hex 24)" &gt; .env
echo "APP_URL=http://192.168.1.20:8080" &gt;&gt; .env</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">The folder name matters a little: Docker names the data volumes after it (<code class="doc-inline-code">eventschedule_db</code> and <code class="doc-inline-code">eventschedule_storage</code>), and the backup commands below use those names.</p>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Every other setting of the app is a line in the same <code class="doc-inline-code">.env</code>. To change it later, open <strong>File Station</strong>, go to <code class="doc-inline-code">docker/eventschedule</code>, right-click <code class="doc-inline-code">.env</code> and choose <strong>Open with Text Editor</strong>. If File Station does not offer Text Editor for a file whose name starts with a dot, rename it to <code class="doc-inline-code">env.txt</code>, edit it, and rename it back to <code class="doc-inline-code">.env</code>.</p>
    </section>

    <section id="start" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5.25 5.653c0-.856.917-1.398 1.667-.986l11.54 6.348a1.125 1.125 0 010 1.971l-11.54 6.347a1.125 1.125 0 01-1.667-.985V5.653z" />
            </svg>
            4. Start It
        </h2>
        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>bash</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>sudo docker compose up -d</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">This downloads the image and starts the app, which makes its database tables the first time. <code class="doc-inline-code">sudo docker compose logs -f app</code> shows how far it is; it ends with "ready at" and your address. Then open <code class="doc-inline-code">http://192.168.1.20:8080/sign_up</code> (your NAS's address) and create your account. The first account becomes the install's admin, and public sign-up closes once it exists: you add people from a schedule's Team tab.</p>

        <p class="text-gray-600 dark:text-gray-300 mb-4">The two containers now show in Container Manager under <strong>Container</strong>, where you can read a container's log and stop or start it. They are set to start again on their own after the NAS restarts.</p>

        <div class="doc-callout doc-callout-warning">
            <div class="doc-callout-title">Keep your data out of Clean and Delete</div>
            <p>The database and uploaded files live in Docker volumes. If Container Manager lists the install under <strong>Project</strong>, do not use <strong>Clean</strong> or <strong>Delete</strong> there without a fresh <a href="#backups" class="doc-link">backup</a>: Synology describes both as removing a project's volumes along with its containers. Uninstalling Container Manager removes them too.</p>
        </div>
    </section>

    <section id="https" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />
            </svg>
            5. Serve It Over HTTPS
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">To open the app from outside your network, let DSM serve it over HTTPS. The examples use <code class="doc-inline-code">events.example.com</code>; with Synology DDNS, a name like <code class="doc-inline-code">events.yourname.synology.me</code> works too.</p>

        <h3 class="doc-subheading">The certificate</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Go to <strong>Control Panel &gt; Security &gt; Certificate</strong>, click <strong>Add</strong>, choose <strong>Add a new certificate</strong> and then <strong>Get a certificate from Let's Encrypt</strong>, and enter your domain name and email. Let's Encrypt checks the domain on port 80, so that port must reach the NAS. The certificate renews on its own.</p>

        <h3 class="doc-subheading">The reverse proxy</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Go to <strong>Control Panel &gt; Login Portal &gt; Advanced &gt; Reverse Proxy</strong> and click <strong>Create</strong>:</p>

        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th></th>
                        <th>Protocol</th>
                        <th>Hostname</th>
                        <th>Port</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Source</span></td>
                        <td>HTTPS</td>
                        <td><code class="doc-inline-code">events.example.com</code></td>
                        <td>443</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Destination</span></td>
                        <td>HTTP</td>
                        <td><code class="doc-inline-code">localhost</code></td>
                        <td>8080</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Save it, then go back to <strong>Control Panel &gt; Security &gt; Certificate</strong>, click <strong>Settings</strong>, and pick your new certificate for the <code class="doc-inline-code">events.example.com</code> entry.</p>

        <h3 class="doc-subheading">The app's settings</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Change <code class="doc-inline-code">APP_URL</code> in <code class="doc-inline-code">.env</code> to the new address, and add a second line so that nobody on your network reaches the app around the proxy:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>.env</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>APP_URL=https://events.example.com
PORT=127.0.0.1:8080</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">The container takes the rest from the address: with <code class="doc-inline-code">https://</code> it sends the session cookie over HTTPS only and believes DSM's proxy when it says how the visit came in. A container reads <code class="doc-inline-code">.env</code> when it is created, so apply the change with:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>bash</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>sudo docker compose up -d</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Container Manager's Stop and Start keep the old containers and the old settings, so use this command after any change to <code class="doc-inline-code">.env</code>.</p>
    </section>

    <section id="email-payments" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75" />
            </svg>
            6. Email and Tickets
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Email and payments are set up exactly as on any Docker install: see <a href="{{ route('marketing.docs.selfhost.docker') }}#email" class="doc-link">Set Up Email</a> and <a href="{{ route('marketing.docs.selfhost.docker') }}#payments" class="doc-link">Sell Tickets</a> in the Docker guide. A Stripe webhook has to reach the app from the internet, so selling tickets needs the HTTPS address from step 5. Apply a change to <code class="doc-inline-code">.env</code> with <code class="doc-inline-code">sudo docker compose up -d</code>.</p>
    </section>

    <section id="backups" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z" />
            </svg>
            Backups
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Hyper Backup backs up shared folders, and Docker keeps its volumes in a system folder that is not one. So let Task Scheduler copy the database and the uploaded files into the <code class="doc-inline-code">eventschedule</code> folder every night, and back that folder up.</p>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Go to <strong>Control Panel &gt; Task Scheduler &gt; Create &gt; Scheduled Task &gt; User-defined script</strong>. On <strong>General</strong> choose the user <strong>root</strong>, on <strong>Schedule</strong> pick a time at night, and on <strong>Task Settings</strong> paste this as the script:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>bash</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>export PATH="$PATH:/usr/local/bin"
cd /volume1/docker/eventschedule
mkdir -p backups

# The database
docker compose exec -T db sh -c 'mariadb-dump -ueventschedule -p"$MARIADB_PASSWORD" eventschedule' &gt; backups/eventschedule-$(date +%F).sql

# Uploaded files and the application key
docker run --rm -v eventschedule_storage:/data -v "$PWD/backups":/backup alpine \
  tar czf /backup/storage-$(date +%F).tar.gz -C /data .

# Keep two weeks
find backups -type f -mtime +14 -delete</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Select the task and click <strong>Run</strong> once to check that files appear in <code class="doc-inline-code">docker/eventschedule/backups</code>. Then add the <code class="doc-inline-code">docker</code> shared folder to a Hyper Backup task. The archive of uploaded files also holds the <a href="{{ route('marketing.docs.selfhost.docker') }}#app-key" class="doc-link">application key</a>: a database restored without its key loses every saved credential.</p>
    </section>

    <section id="updating" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" />
            </svg>
            Updating
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Run the backup task first, then get the new image over SSH and start it:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>bash</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>cd /volume1/docker/eventschedule
sudo docker compose pull
sudo docker compose up -d</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">The app updates its database as it starts. App Update, in the app, says when a new version is out. The <a href="{{ route('marketing.docs.selfhost.docker') }}#updating" class="doc-link">Docker guide</a> says how to stay on one release.</p>

        <p class="text-gray-600 dark:text-gray-300 mb-4">An install with four containers, from before this page used the ready image, is <a href="{{ route('marketing.docs.selfhost.docker') }}#source-updating" class="doc-link">updated from the source</a> instead. Run those commands with <code class="doc-inline-code">sudo</code>, and since DSM has no Git, download the Docker files again in place of <code class="doc-inline-code">git pull</code>, leaving your <code class="doc-inline-code">.env</code> out:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>bash</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>curl -L https://github.com/eventschedule/dockerfiles/archive/refs/heads/main.tar.gz | tar xz --strip-components=1 --exclude='*/.env'</code></pre>
        </div>
    </section>

    <section id="troubleshooting" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
            </svg>
            Troubleshooting
        </h2>
<h3 class="doc-subheading">docker: 'compose' is not a docker command</h3>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Container Manager is older than 24.0.2, which only had <code class="doc-inline-code">docker-compose</code> with a hyphen. Update it in Package Center.</p>

<h3 class="doc-subheading">Port 8080 is already in use</h3>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Another package or container has it. Add a line such as <code class="doc-inline-code">PORT=8090</code> to <code class="doc-inline-code">.env</code>, and use that port in <code class="doc-inline-code">APP_URL</code> and the reverse proxy's destination.</p>

<h3 class="doc-subheading">The app cannot be reached from another computer</h3>

        <p class="text-gray-600 dark:text-gray-300 mb-4">If the DSM firewall is on, allow the port in <strong>Control Panel &gt; Security &gt; Firewall &gt; Edit Rules</strong>: 8080 for your own network, and 80 and 443 for the reverse proxy.</p>

<h3 class="doc-subheading">Every page redirects to itself</h3>

        <p class="text-gray-600 dark:text-gray-300 mb-4">The app thinks each visit came over plain HTTP. Edit the reverse proxy rule, and on its <strong>Custom Header</strong> tab add <code class="doc-inline-code">X-Forwarded-Proto</code> with the value <code class="doc-inline-code">https</code>.</p>

<h3 class="doc-subheading">Anything else</h3>

        <p class="text-gray-600 dark:text-gray-300 mb-4">The Docker guide's <a href="{{ route('marketing.docs.selfhost.docker') }}#troubleshooting" class="doc-link">Troubleshooting</a> covers links that point to localhost, Page Expired when signing in, and reminders that are not sent. Run its <code class="doc-inline-code">docker compose</code> commands with <code class="doc-inline-code">sudo</code> on the NAS.</p>
    </section>
</x-docs-page>
