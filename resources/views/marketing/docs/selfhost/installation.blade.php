<x-docs-page
    key="selfhost/installation"
    title="Selfhost Installation: PHP, MySQL and Cron - Event Schedule"
    description="Install Event Schedule on your own server: PHP 8.2 and MySQL, the browser setup wizard, file permissions and the cron entry that runs the scheduler."
    lede="Set up Event Schedule on your own server with this step-by-step guide. The ready Docker image and Softaculous are quicker, if you can use one of them."
>
    <x-slot:toc>
        <x-doc-nav-link href="#overview">Overview</x-doc-nav-link>
        <x-doc-nav-link href="#requirements">Requirements</x-doc-nav-link>
        <x-doc-nav-link href="#database">1. Set Up Database</x-doc-nav-link>
        <x-doc-nav-link href="#download">2. Download Application</x-doc-nav-link>
        <x-doc-nav-link href="#permissions">3. Set File Permissions</x-doc-nav-link>
        <x-doc-nav-link href="#environment">4. Run the Setup Wizard</x-doc-nav-link>
        <x-doc-nav-link href="#cron">5. Set Up Cron Job</x-doc-nav-link>
        <x-doc-nav-link href="#verification">Verification</x-doc-nav-link>
        <x-doc-nav-link href="#updating">Updating</x-doc-nav-link>
        <x-doc-nav-link href="#push-notifications">Push notifications</x-doc-nav-link>
        <x-doc-nav-link href="#spam-protection">Spam protection</x-doc-nav-link>
        <x-doc-nav-link href="#google-keys">Google keys</x-doc-nav-link>
        <x-doc-nav-link href="#troubleshooting">Troubleshooting</x-doc-nav-link>
        <x-doc-nav-link href="#translations">Custom translations</x-doc-nav-link>
        <x-doc-nav-link href="#custom-links">Custom dashboard links</x-doc-nav-link>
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
        <p class="text-gray-600 dark:text-gray-300 mb-6">This guide walks you through manually installing Event Schedule on your own server. There are five steps: create an empty MySQL database, extract the release files, set file permissions, run the browser-based setup wizard, and add the cron job. The wizard writes your configuration to <code class="doc-inline-code">.env</code> and creates the database tables for you, so there is nothing to import by hand.</p>

        <p class="text-gray-600 dark:text-gray-300 mb-6">These steps describe a plain selfhosted install, where you own every schedule on the server. If you want to run a multi-tenant service where other people sign up and get their own subdomain and plan, follow the <a href="{{ route('marketing.docs.saas.setup') }}" class="doc-link">SaaS setup guide</a> instead.</p>

        <p class="text-gray-600 dark:text-gray-300 mb-6">A selfhosted install is not a reduced edition. It resolves to the Enterprise feature set, so everything the hosted service keeps for Pro and Enterprise comes with no plan to buy: unlimited paid ticket sales, the check-in dashboard, passes, gift cards, custom fields, webhooks, custom CSS, team members, unlimited newsletters, and the AI features once you add a key. A few controls only make sense on the hosted service (per-schedule email settings, subscription billing) and are hidden here. The <a href="{{ route('marketing.docs.selfhost') }}#differences" class="doc-link">Selfhost overview</a> lists every difference.</p>

        <div class="doc-callout doc-callout-tip">
            <div class="doc-callout-title">Quicker ways to install</div>
            <p>These need none of the steps below:</p>
            <ul class="doc-list mt-2">
                <li><a href="{{ route('marketing.docs.selfhost.docker') }}" class="doc-link">Docker</a> - The ready image: one Compose file and one command, on any server with Docker</li>
                <li><a href="https://www.softaculous.com/apps/calendars/Event_Schedule" target="_blank" rel="noopener noreferrer" class="doc-link">Softaculous</a> - One-click installation on cPanel hosts</li>
                <li><a href="{{ route('marketing.docs.selfhost.synology') }}" class="doc-link">Synology NAS</a> - The same image in Container Manager</li>
            </ul>
        </div>
    </section>

    <!-- Requirements -->
    <section id="requirements" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12c0 1.268-.63 2.39-1.593 3.068a3.745 3.745 0 01-1.043 3.296 3.745 3.745 0 01-3.296 1.043A3.745 3.745 0 0112 21c-1.268 0-2.39-.63-3.068-1.593a3.746 3.746 0 01-3.296-1.043 3.745 3.745 0 01-1.043-3.296A3.745 3.745 0 013 12c0-1.268.63-2.39 1.593-3.068a3.745 3.745 0 011.043-3.296 3.746 3.746 0 013.296-1.043A3.746 3.746 0 0112 3c1.268 0 2.39.63 3.068 1.593a3.746 3.746 0 013.296 1.043 3.745 3.745 0 011.043 3.296A3.745 3.745 0 0121 12z" />
            </svg>
            Requirements
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-6">Before you begin, ensure your server meets the following requirements:</p>

        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Requirement</th>
                        <th>Minimum Version</th>
                        <th>Notes</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">PHP</span></td>
                        <td>8.2+</td>
                        <td>With required extensions (see below), on a current patch release: 8.2.35, 8.3.36, 8.4.27, 8.5.12 or newer, which fix the PHP2Shell flaws (CVE-2026-109618 and CVE-2026-109619)</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">MySQL</span></td>
                        <td>5.7+ or MariaDB 10.3+</td>
                        <td>The only supported database; the setup wizard configures the MySQL connection</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Web Server</span></td>
                        <td>Apache or Nginx</td>
                        <td>With mod_rewrite or equivalent, and its document root on the <code class="doc-inline-code">public</code> directory</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">SSL Certificate</span></td>
                        <td>Required</td>
                        <td>Session cookies are secure-only by default, so signing in needs HTTPS</td>
                    </tr>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Cron</span></td>
                        <td>Every minute</td>
                        <td>Runs scheduled tasks and the queue (<a href="#cron" class="doc-link">step 5</a>); reminders, scheduled newsletters and calendar sync stop without it</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <h3 class="doc-subheading">Required PHP Extensions</h3>
        <ul class="doc-list">
            <li>BCMath</li>
            <li>Ctype</li>
            <li>Fileinfo</li>
            <li>Intl</li>
            <li>JSON</li>
            <li>Mbstring</li>
            <li>OpenSSL</li>
            <li>PDO (with MySQL driver)</li>
            <li>Tokenizer</li>
            <li>XML</li>
            <li>cURL</li>
            <li>GD</li>
            <li>Zip - used by backup export and import, and by <code class="doc-inline-code">php artisan app:update</code></li>
        </ul>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">GD, not Imagick</div>
            <p>Image work (thumbnails, social images, event graphics) is done with GD, and generating an event graphic fails outright if GD is missing. Imagick is not used anywhere, so installing it is not a substitute.</p>
        </div>

        <h3 id="php-settings" class="doc-subheading">PHP settings that ship with the app</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">The release carries <code class="doc-inline-code">public/.user.ini</code>, which PHP-FPM and other CGI setups read. It sets these limits:</p>
        <ul class="doc-list mb-4">
            <li><code class="doc-inline-code">upload_max_filesize=5M</code> and <code class="doc-inline-code">post_max_size=20M</code>: the largest image a person can upload</li>
            <li><code class="doc-inline-code">max_execution_time=90</code>: how long one web request may run, which is what can cut short the <a href="#updating" class="doc-link">Update button</a></li>
            <li><code class="doc-inline-code">max_input_vars=5000</code>: how many fields one form may have when it is saved. PHP's own limit is 1000, which an event with many ticket types and a long agenda passes. A form with more fields than the limit is refused, and nothing is saved</li>
            <li><code class="doc-inline-code">session.upload_progress.enabled=0</code> and <code class="doc-inline-code">fatal_error_backtraces=0</code>: stopgaps for the PHP2Shell flaws on an unpatched PHP</li>
        </ul>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Apache with mod_php does not read <code class="doc-inline-code">.user.ini</code>. There, <code class="doc-inline-code">public/.htaccess</code> sets <code class="doc-inline-code">max_input_vars</code> and the two PHP2Shell stopgaps, and the upload and time limits come from your <code class="doc-inline-code">php.ini</code>, so set them there.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">You can change these two files, and the <code class="doc-inline-code">.htaccess</code> at the top of the app's folder: an update keeps your edits (see <a href="#edited-files" class="doc-link">files you edited</a>).</p>
    </section>

    <!-- 1. Set Up Database -->
    <section id="database" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 6.375c0 2.278-3.694 4.125-8.25 4.125S3.75 8.653 3.75 6.375m16.5 0c0-2.278-3.694-4.125-8.25-4.125S3.75 4.097 3.75 6.375m16.5 0v11.25c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125V6.375m16.5 0v3.75m-16.5-3.75v3.75m16.5 0v3.75C20.25 16.153 16.556 18 12 18s-8.25-1.847-8.25-4.125v-3.75m16.5 0c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125" />
            </svg>
            1. Set Up the Database
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-6">Create a MySQL database and user for Event Schedule. Run the following commands in your MySQL client:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>SQL</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code><span class="code-keyword">CREATE DATABASE</span> eventschedule;
<span class="code-keyword">CREATE USER</span> <span class="code-string">'eventschedule'</span>@<span class="code-string">'localhost'</span> <span class="code-keyword">IDENTIFIED BY</span> <span class="code-string">'change_me'</span>;
<span class="code-keyword">GRANT ALL PRIVILEGES ON</span> eventschedule.* <span class="code-keyword">TO</span> <span class="code-string">'eventschedule'</span>@<span class="code-string">'localhost'</span>;</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Leave the database completely empty. There is no schema to import: the setup wizard in step 4 runs the migrations and creates every table. The user needs full privileges on that database, because migrations create, alter and index tables.</p>

        <div class="doc-callout doc-callout-warning">
            <div class="doc-callout-title">Security Note</div>
            <p>Replace <code class="doc-inline-code">change_me</code> with a strong, unique password. Never use default or weak passwords in production. The setup wizard asks for that password, so a user with a blank password will not be accepted.</p>
        </div>
    </section>

    <!-- 2. Download Application -->
    <section id="download" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
            </svg>
            2. Download the Application
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-6">Download the latest release and extract it into the directory that will hold the install.</p>

        <ol class="doc-list doc-list-numbered mb-6">
            <li>Download <a href="https://github.com/eventschedule/eventschedule/releases/latest" target="_blank" rel="noopener noreferrer" class="doc-link">eventschedule.zip</a> from the latest GitHub release</li>
            <li>Upload the zip file to your server</li>
            <li>Extract the contents to your web root directory</li>
        </ol>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>bash</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code><span class="code-comment"># Example: Extract to web root</span>
<span class="code-keyword">cd</span> /var/www
<span class="code-keyword">unzip</span> eventschedule.zip</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">The archive has no wrapping folder inside it: <code class="doc-inline-code">app</code>, <code class="doc-inline-code">public</code>, <code class="doc-inline-code">storage</code> and the rest land directly in whatever directory you unzip into. So <code class="doc-inline-code">cd</code> into the directory you want the install to live in before extracting.</p>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Point your web server's document root at the <code class="doc-inline-code">public</code> directory inside the install directory, not at the install directory itself. Getting this wrong is the single most common cause of a broken install, and its symptoms are described under <a href="#troubleshooting" class="doc-link">troubleshooting</a>.</p>

        <div class="doc-callout doc-callout-tip">
            <div class="doc-callout-title">No Composer or Node needed on the server</div>
            <p>The release zip is built with dependencies already installed and the frontend assets already compiled, so you do not run <code class="doc-inline-code">composer install</code> or <code class="doc-inline-code">npm run build</code> after extracting. Those are only needed if you install from a <code class="doc-inline-code">git clone</code> instead.</p>
        </div>

    </section>

    <!-- 3. Set File Permissions -->
    <section id="permissions" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />
            </svg>
            3. Set File Permissions
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-6">Ensure the web server has proper permissions to write to storage and cache directories.</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>bash</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code><span class="code-keyword">cd</span> /path/to/eventschedule
<span class="code-keyword">chmod</span> -R 755 storage
<span class="code-keyword">sudo chown</span> -R www-data:www-data storage bootstrap public</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">All three directories are needed: <code class="doc-inline-code">storage</code> holds logs, uploads and caches, <code class="doc-inline-code">bootstrap</code> holds the compiled config and route caches, and <code class="doc-inline-code">public</code> has to be writable because setup creates the <code class="doc-inline-code">public/storage</code> symlink that serves uploaded images.</p>

        <p class="text-gray-600 dark:text-gray-300 mb-4">The web-server user must also be able to write to the <code class="doc-inline-code">.env</code> file you create in the next step. Step 4 gives it the right owner as soon as it exists.</p>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Which user?</div>
            <p>The user <code class="doc-inline-code">www-data</code> is typical for Apache on Debian/Ubuntu. Your web server may run under a different user (e.g., <code class="doc-inline-code">nginx</code>, <code class="doc-inline-code">apache</code>, or <code class="doc-inline-code">http</code>). Check your server configuration. Docker images based on Alpine often have no <code class="doc-inline-code">www-data</code> name at all, only the numeric UID <code class="doc-inline-code">82</code>, so use <code class="doc-inline-code">chown -R 82:82 ...</code> there instead.</p>
        </div>

    </section>

    <!-- 4. Configure Environment -->
    <section id="environment" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.24-.438.613-.431.992a6.759 6.759 0 010 .255c-.007.378.138.75.43.99l1.005.828c.424.35.534.954.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.57 6.57 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.28c-.09.543-.56.941-1.11.941h-2.594c-.55 0-1.02-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613.43-.992a6.932 6.932 0 010-.255c.007-.378-.138-.75-.43-.99l-1.004-.828a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.087.22-.128.332-.183.582-.495.644-.869l.214-1.281z" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
            </svg>
            4. Run the Setup Wizard
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-6">Copy the example environment file to create your configuration, and give it to the web-server user:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>bash</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code><span class="code-keyword">cp</span> .env.example .env
<span class="code-keyword">sudo chown</span> www-data:www-data .env</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-6">Use the same user as in step 3. The app writes its <code class="doc-inline-code">APP_KEY</code> to this file on the first request, and the wizard saves your database settings to it. If the web-server user cannot write to this file, or to a folder from step 3, the page says which one instead of starting, so you are never left half configured.</p>

        <div class="doc-callout doc-callout-tip">
            <div class="doc-callout-title">Leave APP_URL blank</div>
            <p>Do not set <code class="doc-inline-code">APP_URL</code> in <code class="doc-inline-code">.env</code> yourself. The setup wizard appears while it is blank (or if the database has no tables), and it writes the correct value for you once setup succeeds. You also do not need to fill in the database credentials by hand; just create the empty database from step 1 and enter its details in the wizard, which creates all the tables.</p>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-6">Now access your application at <code class="doc-inline-code">https://your-domain.com</code> in your browser. Because <code class="doc-inline-code">APP_URL</code> is still blank, every request is redirected to the setup wizard, which has two steps:</p>

        <ol class="doc-list doc-list-numbered mb-6">
            <li><span class="font-semibold text-gray-900 dark:text-white">Connect your database.</span> Enter the database name, user and password you made in step 1. They are filled in from the <code class="doc-inline-code">DB_*</code> values in your <code class="doc-inline-code">.env</code> where it has any, and the password is required. The server and the port are behind <span class="font-semibold text-gray-900 dark:text-white">The database is on another server</span>: most hosts use the ones that are already there. Press <span class="font-semibold text-gray-900 dark:text-white">Continue</span>. If something is wrong, the page says which value it is, and nothing you typed is lost. A database that already holds another app's tables, or another Event Schedule, is pointed out here, before anything is written to it.</li>
            <li><span class="font-semibold text-gray-900 dark:text-white">Create your account.</span> Enter your name, your email and a password of at least 8 characters, and accept the selfhosting terms. This first account runs the whole site. You can also tick <span class="font-semibold text-gray-900 dark:text-white">Report errors to the developers to help us improve the app (optional)</span>, which sets <code class="doc-inline-code">REPORT_ERRORS=true</code> so crashes are sent to the developers. Press <span class="font-semibold text-gray-900 dark:text-white">Create my site</span>.</li>
        </ol>

        <p class="text-gray-600 dark:text-gray-300 mb-6">The wizard then makes the database tables, which takes a minute or two, and only writes to <code class="doc-inline-code">.env</code> once that has worked, so a bad database never leaves you with a half-configured install. If it is cut off, press the button again and it carries on where it stopped. It sets <code class="doc-inline-code">APP_URL</code> to the address you loaded the wizard on and <code class="doc-inline-code">APP_ENV=production</code>, saves the <code class="doc-inline-code">DB_*</code> values, and creates the <code class="doc-inline-code">public/storage</code> symlink.</p>

        <p class="text-gray-600 dark:text-gray-300 mb-6">An install whose database and address are already set, such as the Docker image, has no first step: it opens on the account.</p>

        <div class="doc-callout doc-callout-warning">
            <div class="doc-callout-title">The wizard does not configure email</div>
            <p>Nothing on this screen sets up mail. <code class="doc-inline-code">MAIL_MAILER</code> ships as <code class="doc-inline-code">log</code>, which writes messages to <code class="doc-inline-code">storage/logs/laravel.log</code> and delivers nothing, so no ticket confirmation or password link reaches anybody yet. Once you are signed in, set it up under <strong class="text-gray-900 dark:text-white">Admin &gt; System &gt; Email</strong>, which sends you a test. The <strong class="text-gray-900 dark:text-white">Your site</strong> card on the dashboard leads there. See <a href="{{ route('marketing.docs.selfhost.email') }}" class="doc-link">Email Setup</a>.</p>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-6">Everything else is configured by editing <code class="doc-inline-code">.env</code> directly. If you ever run <code class="doc-inline-code">php artisan config:cache</code>, re-run it (or <code class="doc-inline-code">php artisan config:clear</code>) after each change, or the old values stay live.</p>

        <h3 id="user-accounts" class="doc-subheading">User Accounts and Registration</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">A selfhosted install is single user by default. The first account you create in the setup wizard becomes the instance admin, and after that the sign-up page is closed: visiting it sends you to the login page instead. On an install that skipped the wizard (its database and address were set up by hand) and has Google or Facebook sign-in set up, the first account may be made with either of them, and becomes the admin the same way. An account made through the API's <code class="doc-inline-code">/api/register</code> never does.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Most people never need to change this. Your audience does not need accounts to use the site: they can buy tickets, RSVP, leave post-event feedback, and submit fan photos, videos and comments as guests.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">If you do want other people to be able to register on your server, enable it in <code class="doc-inline-code">.env</code>:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>.env</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>ALLOW_REGISTRATION=<span class="code-value">true</span></code></pre>
        </div>

        <div class="doc-callout doc-callout-tip">
            <div class="doc-callout-title">Anyone who registers can create schedules</div>
            <p>There is no separate attendee-only role: a registered user can create their own schedules and events on your server. Only turn this on for a server you control access to, such as one on a private network or behind an authenticating proxy. If you want to host separate, independent tenants, run in SaaS mode with <code class="doc-inline-code">IS_HOSTED=true</code> instead, which gives each schedule its own plan and settings.</p>
        </div>

        <h3 class="doc-subheading">HTTPS and Session Cookies</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Once <code class="doc-inline-code">APP_ENV</code> is <code class="doc-inline-code">production</code>, which is what the wizard writes, links follow <code class="doc-inline-code">APP_URL</code>: when it starts with <code class="doc-inline-code">https://</code>, so does every link the app prints or emails. If you add a certificate later, change <code class="doc-inline-code">APP_URL</code> to match; until you do, emails and other links built in the background use whichever of the two an admin last opened the site with. <code class="doc-inline-code">SESSION_SECURE_COOKIE</code> ships as <code class="doc-inline-code">true</code>, so the session cookie is only sent over HTTPS, and on a server reached over plain HTTP that looks like a broken login: the sign-in form accepts your password and returns you to the login page, because the browser never stored the session. Install a certificate, or for a local test install only, set <code class="doc-inline-code">SESSION_SECURE_COOKIE=false</code>.</p>

        <h3 id="reverse-proxy" class="doc-subheading">Running Behind a Reverse Proxy</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">If Event Schedule sits behind a reverse proxy or CDN (Nginx, Apache, Cloudflare, or a control panel such as HestiaCP), tell it which proxies to trust so it reads the <code class="doc-inline-code">X-Forwarded-Proto</code> and <code class="doc-inline-code">X-Forwarded-For</code> headers those proxies set:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>.env</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>TRUSTED_PROXIES=*</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Use <code class="doc-inline-code">*</code> to trust any proxy, or a comma-separated list of proxy IPs or CIDR ranges (for example <code class="doc-inline-code">10.0.0.0/8,192.168.1.1</code>) when the origin server is reachable directly from the internet.</p>

        <div class="doc-callout doc-callout-tip">
            <div class="doc-callout-title">Symptoms of a missing value</div>
            <p>Without this setting the application treats every request as plain HTTP even when the browser is on HTTPS, which can produce redirect loops, and it records the proxy's IP address as the visitor's IP in analytics and rate limiting.</p>
        </div>
    </section>

    <!-- 5. Set Up Cron Job -->
    <section id="cron" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            5. Set Up the Cron Job
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-6">This step is not optional. One cron entry drives everything that happens on a timer rather than because somebody clicked: scheduled newsletters, reminder and feedback emails, calendar sync, and releasing unpaid ticket reservations back into stock. Email sent during a page request, such as a ticket confirmation, still goes out without it, so an install missing this line looks perfectly healthy while every timed job silently never runs.</p>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Add the following line to your server's crontab:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>crontab</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>* * * * * php /path/to/eventschedule/artisan schedule:run &gt; /dev/null 2&gt;&amp;1</code></pre>
        </div>

        <h3 id="cron-add" class="doc-subheading">Adding the Cron Job</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">To edit your crontab, run:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>bash</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code><span class="code-keyword">crontab</span> -e</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Add the cron line at the end of the file, making sure to replace <code class="doc-inline-code">/path/to/eventschedule</code> with your actual installation path.</p>

        <div class="doc-callout doc-callout-tip">
            <div class="doc-callout-title">cPanel and other hosting panels</div>
            <p>You can add the job in your control panel without using the command line, in cPanel under "Cron Jobs". A panel asks for the time and the command apart: choose every minute, and paste the line without its five stars. The admin's dashboard has both, with your own paths filled in, until the tasks run.</p>
        </div>

        <h3 id="cron-url" class="doc-subheading">No crontab? Request a URL instead</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Shared hosting that cannot run a command every minute can drive the same schedule over HTTP. Set <code class="doc-inline-code">APP_CRON_SECRET</code> in <code class="doc-inline-code">.env</code> to a long random string, then have your control panel or any outside cron service request this address once a minute:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>http</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>GET https://your-domain.com/translate_data?secret=YOUR_SECRET</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-6">Use one or the other, never both: each is a complete copy of the schedule, and two runners do some work twice. While <code class="doc-inline-code">APP_CRON_SECRET</code> is empty, which is how it ships, the address refuses every request. An install driven this way reports a single heartbeat on the admin panel's <a href="{{ route('marketing.docs.selfhost.admin') }}#system-queue" class="doc-link">Queue</a> page rather than a result for each task.</p>

        <h3 id="scheduler-tasks" class="doc-subheading">What the Scheduler Runs</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-6">A single minutely cron entry is enough because the scheduler decides internally what is due. The main jobs:</p>

        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Task</th>
                        <th>How often</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><span class="font-semibold text-gray-900 dark:text-white">Queue worker</span>, which drains queued email, push and webhook jobs. It has nothing to do on the shipped <code class="doc-inline-code">QUEUE_CONNECTION=sync</code> setting, where that work runs inside the web request instead</td>
                        <td>Every minute</td>
                    </tr>
                    <tr>
                        <td>Start an <a href="#updating" class="doc-link">app update</a> asked for with the Update button, send scheduled newsletters, read the <a href="{{ route('marketing.docs.managing_schedules') }}#feeds" class="doc-link">feeds</a> that are due, and look up venue addresses for the <a href="{{ route('marketing.docs.selfhost.admin') }}#venue-map" class="doc-link">venue map</a> when it is set up</td>
                        <td>Every minute</td>
                    </tr>
                    <tr>
                        <td>Retry failed jobs, link the events a curator's source schedules publish onto that curator, and delete expired <a href="{{ route('marketing.docs.selfhost.admin') }}#realtime" class="doc-link">Realtime</a> records</td>
                        <td>Every 5 minutes</td>
                    </tr>
                    <tr>
                        <td>Google, Outlook and CalDAV calendar sync, AI translation, and the check for schedules that publish a private calendar</td>
                        <td>Every 15 minutes</td>
                    </tr>
                    <tr>
                        <td>Release unpaid ticket reservations, expire waitlist offers, charge installment payments, send feedback requests, ticket, appointment and carpool reminders, event graphic emails, the new-event digest to confirmed subscribers, interest-list emails (tickets on sale, and the reminder before the event), send your events to the Event Schedule network when <a href="{{ route('marketing.docs.selfhost.federation') }}" class="doc-link">federation</a> is on, and, with <code class="doc-inline-code">CACHE_STORE=database</code>, delete expired cache entries</td>
                        <td>Hourly</td>
                    </tr>
                    <tr>
                        <td>Renew calendar webhooks, prune old logs and backups, delete personal data past its retention period, notify owners about new event requests, fan content and poll options, run auto imports, and check GitHub for a new release</td>
                        <td>Daily</td>
                    </tr>
                    <tr>
                        <td>Refresh the GeoIP database used for visitor-location analytics</td>
                        <td>Monthly</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Confirming it works</div>
            <p>Run <code class="doc-inline-code">php /path/to/eventschedule/artisan schedule:run</code> by hand first. It prints the tasks it ran, or "No scheduled commands are ready to run", and any error it prints is what cron would have hit silently. To then prove cron itself is firing, change the end of the crontab line (<code class="doc-inline-code">&gt;&gt; /path/to/cron.log 2&gt;&amp;1</code>) and check that file a couple of minutes later. If it stays empty, cron is not running the command: make sure the <code class="doc-inline-code">php</code> in your crontab is the same binary the site uses, and that the path to <code class="doc-inline-code">artisan</code> is absolute.</p>
        </div>
    </section>

    <!-- Verification -->
    <section id="verification" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12c0 1.268-.63 2.39-1.593 3.068a3.745 3.745 0 01-1.043 3.296 3.745 3.745 0 01-3.296 1.043A3.745 3.745 0 0112 21c-1.268 0-2.39-.63-3.068-1.593a3.746 3.746 0 01-3.296-1.043 3.745 3.745 0 01-1.043-3.296A3.745 3.745 0 013 12c0-1.268.63-2.39 1.593-3.068a3.745 3.745 0 011.043-3.296 3.746 3.746 0 013.296-1.043A3.746 3.746 0 0112 3c1.268 0 2.39.63 3.068 1.593a3.746 3.746 0 013.296 1.043 3.745 3.745 0 011.043 3.296A3.745 3.745 0 0121 12z" />
            </svg>
            Verification
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-6">After completing the installation, verify everything is working correctly:</p>

        <ol class="doc-list doc-list-numbered mb-6">
            <li><span class="font-semibold text-gray-900 dark:text-white">Access the application:</span> Visit <code class="doc-inline-code">https://your-domain.com</code> and confirm the homepage loads</li>
            <li><span class="font-semibold text-gray-900 dark:text-white">Sign in:</span> Log in with the admin account you created in the wizard. There is no second registration step: sign-up is closed once that account exists, unless you set <a href="#user-accounts" class="doc-link"><code class="doc-inline-code">ALLOW_REGISTRATION=true</code></a></li>
            <li><span class="font-semibold text-gray-900 dark:text-white">Create a schedule:</span> Create a test schedule and add an event, then open its public page to confirm images load</li>
            <li><span class="font-semibold text-gray-900 dark:text-white">Check the cron job:</span> Run <code class="doc-inline-code">php artisan schedule:run</code> once by hand and confirm it completes without an error, then check the redirect file from <a href="#cron" class="doc-link">step 5</a> to confirm cron is calling it too</li>
            <li><span class="font-semibold text-gray-900 dark:text-white">Look at the "Your site" card:</span> Once you have a schedule, your dashboard shows admins what is left: whether <code class="doc-inline-code">APP_URL</code> is the address in your browser, whether the site can send email, and whether the scheduled tasks run, with the exact cron line to copy. Each row ticks itself, and the card goes away when all three are done</li>
            <li><span class="font-semibold text-gray-900 dark:text-white">Check logs:</span> Review <code class="doc-inline-code">storage/logs/laravel.log</code> for any errors</li>
        </ol>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Need Help?</div>
            <p>If you encounter any issues during installation, check the <a href="https://github.com/eventschedule/eventschedule/issues" target="_blank" rel="noopener noreferrer" class="doc-link">GitHub Issues</a> or open a new one. Once your install is running, and where it is available, an admin can also ask us from <a href="{{ route('marketing.docs.selfhost.admin') }}#system-support-selfhost" class="doc-link">Admin, System, Support</a>, and choose to include recent errors.</p>
        </div>

        <h3 class="doc-subheading">Next Steps</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Now that Event Schedule is installed, you may want to:</p>
        <ul class="doc-list">
            <li>Configure <a href="{{ route('marketing.docs.selfhost.email') }}" class="doc-link">email delivery</a>, which nothing else works properly without</li>
            <li>Configure <a href="{{ route('marketing.docs.selfhost.stripe') }}" class="doc-link">Stripe, PayPal, Payfast or Razorpay</a> for ticket sales</li>
            <li>Add a <a href="{{ route('marketing.docs.selfhost.ai') }}" class="doc-link">Gemini or OpenAI key</a> to turn on AI event import, agenda scanning and translation</li>
            <li>Set up <a href="{{ route('marketing.docs.selfhost.google_calendar') }}" class="doc-link">Google Calendar integration</a></li>
            <li>Set up <a href="{{ route('marketing.docs.selfhost.microsoft_calendar') }}" class="doc-link">Outlook Calendar integration</a></li>
            <li>Let ticket buyers save their ticket to <a href="{{ route('marketing.docs.selfhost.google_wallet') }}" class="doc-link">Google Wallet</a> or <a href="{{ route('marketing.docs.selfhost.apple_wallet') }}" class="doc-link">Apple Wallet</a> (optional)</li>
            <li>Set up <a href="{{ route('marketing.docs.saas.twilio') }}" class="doc-link">Twilio</a> to verify phone numbers by text message and to create events from WhatsApp messages (<code class="doc-inline-code">TWILIO_SID</code>, <code class="doc-inline-code">TWILIO_AUTH_TOKEN</code>, <code class="doc-inline-code">TWILIO_FROM_NUMBER</code>). A selfhosted install never texts or emails an invitation to a venue or performer you added</li>
            <li>Add <a href="#google-keys" class="doc-link">Google keys</a> for venue coordinates, map images and YouTube search (optional)</li>
            <li>Switch on the <a href="{{ route('marketing.docs.selfhost.admin') }}#venue-map" class="doc-link">venue map</a>, a map of a schedule's venues on its public page, by naming an address search service (optional, off by default)</li>
            <li>Enable <a href="#push-notifications" class="doc-link">push notifications</a> with OneSignal (optional)</li>
            <li>Add a <a href="#spam-protection" class="doc-link">Turnstile challenge</a> to your public forms (optional)</li>
            <li>Turn on <a href="{{ route('marketing.docs.selfhost.federation') }}" class="doc-link">federation</a> to share your public events with the eventschedule.com listings (optional, off by default)</li>
            <li>Tour the <a href="{{ route('marketing.docs.selfhost.admin') }}" class="doc-link">admin panel</a>, where you can watch the queue, read logs, edit translations and change platform settings</li>
        </ul>
    </section>

    <!-- Updating -->
    <section id="updating" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
            </svg>
            Keeping the Install Up to Date
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">An upgrade is one step, from the browser or from the server. Either way it downloads the new release, installs it, runs any new migrations and clears the cached config, routes and views.</p>

        <ol class="doc-list doc-list-numbered mb-6">
            <li><span class="font-semibold text-gray-900 dark:text-white">Take a backup first:</span> the database, the <code class="doc-inline-code">storage</code> directory and the <code class="doc-inline-code">.env</code> file. <code class="doc-inline-code">.env</code> holds <code class="doc-inline-code">APP_KEY</code>, and without that key the payment credentials users saved cannot be read.</li>
            <li><span class="font-semibold text-gray-900 dark:text-white">In the browser:</span> sign in as an instance admin and open <span class="font-semibold text-gray-900 dark:text-white">Settings &gt; App Update</span>, which shows your installed version next to the latest release and offers an <span class="font-semibold text-gray-900 dark:text-white">Update</span> button when a newer one is out. The same is on <a href="{{ route('marketing.docs.selfhost.admin') }}#system-app-update" class="doc-link">Admin &gt; System &gt; App Update</a>, where a badge on the System tab, and on the Admin link in the sidebar, says a release is waiting. You get one email about each new version, unless you turn that off on the same page. Your dashboard says so as well, with the version and a link to its release notes, until you hide that card for the version it names. Other accounts do not see the tab. An old install that has no instance admin at all still shows it to every signed-in account.</li>
            <li><span class="font-semibold text-gray-900 dark:text-white">Or on the server:</span> run <code class="doc-inline-code">php artisan app:update</code>.</li>
        </ol>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>bash</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code><span class="code-keyword">cd</span> /path/to/eventschedule
<span class="code-keyword">php</span> artisan app:update</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Where the <a href="#cron" class="doc-link">cron job</a> runs, the <span class="font-semibold text-gray-900 dark:text-white">Update</span> button hands the update to it: the page answers at once, the scheduler starts the update within a minute or two, and nothing in front of the site can cut it short. Otherwise (no cron job, the <a href="#cron-url" class="doc-link">URL</a> in place of one, or a scheduler on another server) the button runs the update itself, and so it does when you press it again after the scheduler did not start an update within five minutes, or could not complete one.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Whichever runs it, the cron job's user or the web server's, has to be able to replace every file of the app. The scheduler looks at that every minute, so an install whose files belong to the user its cron job runs as updates from the button with no permissions to change. Where the button runs the update itself, it runs as the web-server user, so on an install where that user can write only to <code class="doc-inline-code">storage</code>, <code class="doc-inline-code">bootstrap</code> and <code class="doc-inline-code">public</code> (the <a href="#permissions" class="doc-link">file permissions</a> step), it says so before anything is downloaded: App Update names the user the website runs as and the first file or folder it cannot write, offers no button, and gives two commands to copy. The first gives that user every file of the app, so the button works from then on. The second keeps the permissions you have: it runs <code class="doc-inline-code">sudo php artisan app:update</code> on the server and then the ownership command from the file permissions step again, because anything the update creates under <code class="doc-inline-code">storage</code> belongs to root until you do. The page checks every file and folder of the app and keeps the answer for five minutes; the file or folder it names is looked at again each time the page opens, so once you have run a command a reload shows it, and <span class="font-semibold text-gray-900 dark:text-white">Check again</span> looks at everything again straight away. On a very large install the page stops checking after a few seconds and says so; the button checks every file and folder before it downloads anything either way, so nothing is replaced half way.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Your uploads, custom translations and anything else under <code class="doc-inline-code">storage/app/</code> are excluded from the update by design, so they survive it. The <code class="doc-inline-code">vendor</code> directory is not: it is replaced with the release's own copy, so a package you added with <code class="doc-inline-code">composer require</code> is gone after the next update. The latest version is looked up once a day by the <a href="#cron" class="doc-link">scheduler</a>, or, where the cron job does not run, when an admin opens a page; <span class="font-semibold text-gray-900 dark:text-white">Check for updates</span> on App Update asks GitHub straight away.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">An update started with the button lifts PHP's <code class="doc-inline-code">max_execution_time</code> and runs to the end even if the browser gives up or a proxy in front of the site times out. App Update shows each step as it happens, with how much has been downloaded, and picks it up again if you leave and come back; <code class="doc-inline-code">php artisan app:update</code> prints the same steps and, run as root, the ownership command to run after it. Only one update runs at a time: a second click, or the command run while the button's update is going, is told one is already running and changes nothing.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Before it downloads anything, an update also checks what else would stop it, and App Update says so on the page, in place of the button:</p>
        <ul class="doc-list mb-4">
            <li><span class="font-semibold text-gray-900 dark:text-white">PHP:</span> a release that needs a newer PHP than your website or your cron job runs on. The page then reads "Update available, needs PHP 8.4", or whichever it is.</li>
            <li><span class="font-semibold text-gray-900 dark:text-white">Disk space:</span> about three times the size of the download, for the zip, its files and the copy of the version you have. If <code class="doc-inline-code">/tmp</code> is too small it uses <code class="doc-inline-code">storage/app</code> instead, or the folder named by <code class="doc-inline-code">SELF_UPDATER_DOWNLOAD_PATH</code> in <code class="doc-inline-code">.env</code>.</li>
            <li><span class="font-semibold text-gray-900 dark:text-white">The zip extension of PHP.</span></li>
            <li><span class="font-semibold text-gray-900 dark:text-white">A git clone:</span> it is updated with git, so the page gives you the command. If <code class="doc-inline-code">git pull</code> refuses because files have changed, the clone was updated with the <span class="font-semibold text-gray-900 dark:text-white">Update</span> button before, so its files are a release's and no longer those of its last commit: set <code class="doc-inline-code">SELF_UPDATER_FINISH_UPDATES=true</code> in <code class="doc-inline-code">.env</code> and the button is back, and keep to it from then on. The same goes for an install from the zip whose folder you keep in a git repository of your own. If the page still shows the command, run <code class="doc-inline-code">php artisan config:clear</code>.</li>
            <li><span class="font-semibold text-gray-900 dark:text-white">Docker:</span> you <a href="{{ route('marketing.docs.selfhost.docker') }}#updating" class="doc-link">get the new image</a> instead.</li>
        </ul>
        <p class="text-gray-600 dark:text-gray-300 mb-4">What was downloaded is checked before a single file of your install is replaced: it has to be as long as GitHub says the release is, match the SHA-256 checksum GitHub publishes for it, open as a zip, and hold the app at the version you are updating to. A download that was cut short, or a page a proxy answered with instead, is thrown away and nothing changes. A download that is slow may take up to half an hour (<code class="doc-inline-code">SELF_UPDATER_DOWNLOAD_TIMEOUT</code> in <code class="doc-inline-code">.env</code>, in seconds); one that stops altogether is given up on after a minute.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Before it replaces anything, an update keeps a copy of every file it is about to replace, in <code class="doc-inline-code">storage/app/update-backup</code>, in a folder named for the version you had. If copying the new files in fails part way, a full disk for example, the old ones are put back and the files that were new are removed, so you are left on the version you had and can try again. Only files that differ between the two versions are written, so this takes seconds. The copy of the last update is kept until the next one.</p>
        <p id="edited-files" class="text-gray-600 dark:text-gray-300 mb-4"><span class="font-semibold text-gray-900 dark:text-white">Files you edited.</span> An update leaves <code class="doc-inline-code">.htaccess</code>, <code class="doc-inline-code">public/.htaccess</code> and <code class="doc-inline-code">public/.user.ini</code> as they are when you have edited them (a <code class="doc-inline-code">RewriteBase</code> for an app in a folder, an https redirect, a larger upload size). It tells your file from the one a release shipped by its content. The new version's copy is left in <code class="doc-inline-code">storage/app/update-backup/new-files</code>, and App Update and <code class="doc-inline-code">php artisan app:update</code> name the file that was kept. When the new version changed that file, they say so as a warning: your copy does not have the change, which may be a security fix, so compare the two and add the change to yours. Updating from version 1.0.154 or earlier, the version you have makes the update and replaces those files as it always did; the new version puts your copy back within a minute (or when you open App Update) and says so in the same way.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">If the App Update screen is not there at all, use the command: it works on every install, has no time limit and does not depend on the screen. That is also the way back from an older release whose UI hid the update button.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">A release that needs a newer PHP than your server runs is not installed: the update stops before it changes any file and says which version it needs. Upgrade PHP for both the web server and the command line (the cron job runs on the command line's, which is often a different version), then update again. A command-line update checks the web server's PHP from the last time somebody opened App Update in the browser, so if you upgraded it since, open that page once first.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Updating from version 1.0.139 or earlier with the <span class="font-semibold text-gray-900 dark:text-white">Update</span> button can end on an error page. The new version is installed all the same; what did not run is the step after it, its database changes and cache clears. On an install from the release zip, the <a href="#cron" class="doc-link">scheduler</a> finishes that within a minute, and so does opening App Update again. To finish it at once, on a git clone (which is deployed by hand, so nothing finishes it for you), or on a server without the cron job, run <code class="doc-inline-code">php artisan migrate --force</code> and then <code class="doc-inline-code">php artisan config:clear</code>. Updating with <code class="doc-inline-code">php artisan app:update</code> does not have this problem.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Until an update has finished, App Update says so instead of saying you are up to date, and says what will finish it: its database changes still to run (the scheduler, or opening the page again, runs them), a change that failed (the error is under Admin &gt; System &gt; Logs; fix it, then run <code class="doc-inline-code">php artisan migrate --force</code>), changes a git clone has to run by hand, or a server still reporting the old version for a moment after the files changed.</p>
        <p id="automatic-updates" class="text-gray-600 dark:text-gray-300 mb-4"><span class="font-semibold text-gray-900 dark:text-white">Automatic updates.</span> They are off until an admin turns on <span class="font-semibold text-gray-900 dark:text-white">Install updates automatically</span> on the App Update page (Settings &gt; App Update, or Admin &gt; System &gt; App Update), version 1.0.155 or later. Then, once a day at about 03:00 in the install's time zone (<code class="doc-inline-code">APP_TIMEZONE</code>), a new version is installed exactly as the <span class="font-semibold text-gray-900 dark:text-white">Update</span> button installs it, with every check above, and the admins get an email saying which version it moved to, or why it did not. While it is on, the daily "new version available" email is not sent on its own: it follows only an email saying why an update did not go through. It needs the <a href="#cron" class="doc-link">cron job</a>: with the scheduler, the update runs in its own run, as the button's does; with only the HTTP cron, in that request. Anything that would stop the button stops it too (a newer PHP, too little disk space, files it cannot write) and is told once for each version and reason. A version that did not go through is tried again a week later, and a newer version as soon as it is out. It is never offered on a git clone or a Docker install, which are updated their own way. Take your backups on a schedule of your own before you turn it on.</p>
        <p id="stopped-update" class="text-gray-600 dark:text-gray-300 mb-4"><span class="font-semibold text-gray-900 dark:text-white">An update stopped part way.</span> If the server restarted, or the update's process was killed, while it copied the new files in, half the new version may be in and every page, App Update too, may answer with an error. In the app's folder on the server, run <code class="doc-inline-code">php artisan cache:clear</code> and then <code class="doc-inline-code">php artisan app:update</code>: the update completes from the copy it kept of the version you had (or, to go back instead, see <a href="#going-back" class="doc-link">going back to the version you had</a>). From version 1.0.155 on, <code class="doc-inline-code">app:update</code> takes over such an update by itself once it has been silent for ten minutes, so the first command is needed only before then.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">A server whose PHP runs OPcache with <code class="doc-inline-code">opcache.validate_timestamps=0</code> keeps serving the old code after the files change. Opening App Update tells it to read the new files; if it still reports the old version, reload PHP-FPM (or your web server).</p>

        <h3 id="going-back" class="doc-subheading">Going back to the version you had</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">An update that fails puts the old version back by itself. Going back from one that went in is done by hand, because the new version may have changed the database and the old one cannot read every change: put back the files, then the database backup you took before the update. Anything entered since that backup is lost, so do it soon or not at all.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">The files first, in the app's folder on the server. These lines put back what the update replaced, remove what it added and clear the caches; change <code class="doc-inline-code">v1.0.153</code> to the version you had:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>bash</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code><span class="code-keyword">cd</span> /path/to/eventschedule
<span class="code-keyword">cp</span> -R storage/app/update-backup/v1.0.153/. .
<span class="code-keyword">php</span> -r 'foreach (json_decode(file_get_contents("storage/app/update-backup/v1.0.153.json"), true)["added"] as $file) { @unlink($file); }'
<span class="code-keyword">rm</span> -f bootstrap/cache/*.php</code></pre>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Then restore the database. If <code class="doc-inline-code">storage/app/update-backup</code> does not hold the version you want, download its zip from its <a href="https://github.com/eventschedule/eventschedule/releases" target="_blank" rel="noopener noreferrer" class="doc-link">release on GitHub</a> and extract it over an empty folder, with your <code class="doc-inline-code">.env</code> and <code class="doc-inline-code">storage/app</code> copied in.</p>
    </section>

    <!-- Push Notifications -->
    <section id="push-notifications" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
            </svg>
            Push Notifications (Optional)
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Event Schedule can send browser and mobile web push notifications alongside the emails it already sends, using <a href="https://onesignal.com" target="_blank" rel="noopener noreferrer" class="doc-link">OneSignal</a>. The same moments trigger both: a ticket sale, a booking request accepted or declined, new feedback, a waitlist opening, a finished backup export or import. Push is <strong>off by default</strong>: if you do not configure it, no push SDK is loaded and your installation makes no calls to OneSignal.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">To enable it, create a free OneSignal app (Web platform), then set these values in your <code class="doc-inline-code">.env</code>:</p>
        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>.env</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>ONESIGNAL_APP_ID=your-onesignal-app-id
ONESIGNAL_REST_API_KEY=your-onesignal-rest-api-key</code></pre>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Both values are needed; with only one set, push stays off. There is also an optional <code class="doc-inline-code">ONESIGNAL_SAFARI_WEB_ID</code>, which you only need for legacy macOS Safari web push.</p>
        <div class="doc-callout doc-callout-warning">
            <div class="doc-callout-title">What turning this on shares</div>
            <p>Enabling OneSignal loads its SDK from OneSignal's CDN and sends notification data to OneSignal's servers. Visitors choose to opt in per device; nothing is sent until they allow notifications.</p>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Once configured, the <strong>Notifications</strong> row of the <strong>Settings</strong> tab on a schedule's edit page gains a <strong>Push notifications</strong> panel, with <strong>Enable push on this device</strong> and, after that, <strong>Send test push</strong>. Opting in is per device, so each browser you want alerts on has to be enabled separately. Apple iOS only supports web push for sites the visitor adds to their home screen (iOS 16.4+); Android and desktop browsers work without installation.</p>
    </section>

    <!-- Spam protection -->
    <section id="spam-protection" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12c0 1.268-.63 2.39-1.593 3.068a3.745 3.745 0 01-1.043 3.296 3.745 3.745 0 01-3.296 1.043A3.745 3.745 0 0112 21c-1.268 0-2.39-.63-3.068-1.593a3.746 3.746 0 01-3.296-1.043 3.745 3.745 0 01-1.043-3.296A3.745 3.745 0 013 12c0-1.268.63-2.39 1.593-3.068a3.745 3.745 0 011.043-3.296 3.746 3.746 0 013.296-1.043A3.746 3.746 0 0112 3c1.268 0 2.39.63 3.068 1.593a3.746 3.746 0 013.296 1.043 3.746 3.746 0 011.043 3.296A3.745 3.745 0 0121 12z" />
            </svg>
            Spam Protection (Optional)
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Event Schedule can put a <a href="https://www.cloudflare.com/products/turnstile/" target="_blank" rel="noopener noreferrer" class="doc-link">Cloudflare Turnstile</a> challenge in front of the forms a stranger uses to sign in, pay, book or post. Turnstile is invisible to most visitors and needs no puzzle-solving.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Once configured, the challenge is added to:</p>
        <ul class="doc-list mb-6">
            <li>Sign in, sign up and password reset</li>
            <li>Ticket checkout and gift card purchases</li>
            <li>RSVPs and appointment bookings</li>
            <li>Events submitted by guests through a schedule's submission page, and booking requests</li>
            <li>Fan photo, video and comment submissions</li>
            <li>A schedule's sign-up form, on its pages, in the Follow dialog and embedded on another website. The challenge is fetched only once a visitor starts filling the form in, so a page view does not contact Cloudflare</li>
        </ul>
        <p class="text-gray-600 dark:text-gray-300 mb-4">An event's <strong>Notify me</strong> list never shows the challenge. It is guarded by a hidden honeypot field and by rate limits on the visitor's IP address and on the email address instead.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">With or without Turnstile, a schedule's owner can also hold every new sign-up for approval before any confirmation email is sent, which keeps made-up addresses from costing your mail server its reputation. See <a href="{{ route('marketing.docs.managing_schedules') }}#followers-review" class="doc-link">Reviewing sign-ups</a>.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Create a free Turnstile widget for your domain, then set both values in your <code class="doc-inline-code">.env</code>:</p>
        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>.env</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>TURNSTILE_SITE_KEY=your-turnstile-site-key
TURNSTILE_SECRET_KEY=your-turnstile-secret-key</code></pre>
        </div>
        <div class="doc-callout doc-callout-warning">
            <div class="doc-callout-title">Both keys are required</div>
            <p>If either one is missing the challenge is skipped entirely, so a half-filled configuration leaves those forms unprotected without any warning. Enabling Turnstile loads Cloudflare's widget script on the affected pages.</p>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Turnstile is deliberately inactive on tenant custom domains, because a site key is registered against specific hostnames and would fail to validate on a domain you do not control. If you run a multi-tenant SaaS with <a href="{{ route('marketing.docs.saas.custom_domains') }}" class="doc-link">custom domains</a>, expect those pages to fall back to no challenge.</p>
    </section>

    <!-- Google keys -->
    <section id="google-keys" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z" />
            </svg>
            Google Maps and YouTube Keys (Optional)
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Two Google API keys switch on the map and video features below. Both are off when unset, and nothing is sent to Google. Create them in the <a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener noreferrer" class="doc-link">Google Cloud Console</a>, enable the APIs named for each, and add them to <code class="doc-inline-code">.env</code>:</p>
        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>.env</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>BACKEND_GOOGLE_KEY=your-server-key
MAPS_API_KEY=your-browser-key</code></pre>
        </div>

        <div class="doc-table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Variable</th>
                        <th>APIs to enable</th>
                        <th>What it turns on</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><code class="doc-inline-code">BACKEND_GOOGLE_KEY</code></td>
                        <td>Geocoding API, Maps Static API, YouTube Data API v3</td>
                        <td>Your server uses it. It finds a venue's coordinates when the schedule is saved, adds the <strong class="text-gray-900 dark:text-white">Validate Address</strong> button under an address, draws the map picture on an event page, and searches YouTube when someone adds a video. The coordinates also give a <a href="{{ route('marketing.docs.selfhost.google_wallet') }}" class="doc-link">Google Wallet</a> pass its arrival notification.</td>
                    </tr>
                    <tr>
                        <td><code class="doc-inline-code">MAPS_API_KEY</code></td>
                        <td>Maps Embed API</td>
                        <td>A visitor's browser uses it. It puts an interactive Google Map of the venue on an event page. The map loads only after the visitor allows marketing cookies or asks to see it, and it is never shown on a schedule's own custom domain.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Restrict the browser key to your own domain in the Cloud Console, because anyone can read it in the page. If you replaced the privacy policy at <a href="{{ route('marketing.docs.selfhost.admin') }}#system-legal-pages" class="doc-link">Legal Pages</a>, name Google Maps in yours: the bundled policy lists it once either key is set.</p>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">The venue map is separate</div>
            <p>The map of a schedule's venues on its public page never uses Google. It needs an OpenStreetMap-style address search of its own, set with <code class="doc-inline-code">MAP_GEOCODER_URL</code> and <code class="doc-inline-code">MAP_TILE_URL</code>. See <a href="{{ route('marketing.docs.selfhost.admin') }}#venue-map" class="doc-link">Venue map</a> in the admin panel guide.</p>
        </div>
    </section>

    <!-- Troubleshooting -->
    <section id="troubleshooting" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.24-.438.613-.431.992a6.759 6.759 0 010 .255c-.007.378.138.75.43.99l1.005.828c.424.35.534.954.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.57 6.57 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.28c-.09.543-.56.941-1.11.941h-2.594c-.55 0-1.02-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613.43-.992a6.932 6.932 0 010-.255c.007-.378-.138-.75-.43-.99l-1.004-.828a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.087.22-.128.332-.183.582-.495.644-.869l.214-1.281z" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
            </svg>
            Troubleshooting
        </h2>

        <h3 class="doc-subheading">"Permission denied" writing storage/logs/laravel.log</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">The web-server user cannot write to <code class="doc-inline-code">storage</code> (and often <code class="doc-inline-code">.env</code>). On an install that is not set up yet, the page lists the files and folders it cannot write to. Re-run the ownership and permission commands from the <a href="#permissions" class="doc-link">file permissions</a> step, making sure to use the user your web server actually runs as. On Alpine-based Docker images that is the numeric UID <code class="doc-inline-code">82</code>, not <code class="doc-inline-code">www-data</code>.</p>

        <h3 class="doc-subheading">A 500 error, or you can't get back to the setup wizard</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">This usually means the database has no tables yet (migrations did not run). The setup wizard reappears automatically whenever the database is empty, so fix the underlying cause (database privileges or the file permissions above) and reload the page to run setup again.</p>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Manual fallback</div>
            <p>If the wizard still does not appear, open <code class="doc-inline-code">.env</code>, clear the <code class="doc-inline-code">APP_URL</code> value so it is blank, and reload. The wizard will run again and rewrite <code class="doc-inline-code">APP_URL</code> once setup succeeds.</p>
        </div>

        <h3 id="locked-out" class="doc-subheading">Locked out</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Forgot the password, and the site does not send email? Set a new one from the server. In the app's folder, run:</p>
        <div class="doc-code-block mb-4">
            <div class="doc-code-header">
                <span>bash</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>php artisan app:set-password you@example.com</code></pre>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-4">It asks for the new password without showing it, twice. Press Enter instead of typing one and it makes a password and prints it once. Every device signed in to that account is signed out, and the change is written to the audit log. With the Docker image, run <code class="doc-inline-code">docker compose exec app php artisan app:set-password you@example.com</code> where your <code class="doc-inline-code">docker-compose.yml</code> is.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Not sure which address you signed up with? <code class="doc-inline-code">php artisan app:make-admin</code> with no email lists the admins. While <code class="doc-inline-code">MAIL_MAILER</code> is <code class="doc-inline-code">log</code>, the <span class="font-semibold text-gray-900 dark:text-white">Forgot password</span> page also works: it writes the reset link to <code class="doc-inline-code">storage/logs/laravel.log</code> instead of sending it. To have these links arrive by email, see <a href="{{ route('marketing.docs.selfhost.email') }}" class="doc-link">Email Setup</a>.</p>

        <h3 id="troubleshooting-page-expired" class="doc-subheading">The setup page says it has expired (419)</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">The site is on plain HTTP. <code class="doc-inline-code">.env.example</code> ships <code class="doc-inline-code">SESSION_SECURE_COOKIE=true</code>, so the browser never stores the session cookie over HTTP and every form fails its security check. The first step of the setup wizard still works, which makes it look as if only <strong class="text-gray-900 dark:text-white">Create my site</strong> is broken. Browsers treat <code class="doc-inline-code">http://localhost</code> as secure, so you see this on a LAN address or a hostname, not on localhost. Install a certificate, or for a test install only set <code class="doc-inline-code">SESSION_SECURE_COOKIE=false</code> (see <a href="#environment" class="doc-link">HTTPS and Session Cookies</a>).</p>

        <h3 class="doc-subheading">No email is ever delivered</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Start with <code class="doc-inline-code">MAIL_MAILER</code>, which ships as <code class="doc-inline-code">log</code>. That writes the whole message into <code class="doc-inline-code">storage/logs/laravel.log</code> instead of sending it, so finding your "missing" emails in that file confirms the diagnosis. Set email up under <strong class="text-gray-900 dark:text-white">Admin &gt; System &gt; Email</strong>, or in <code class="doc-inline-code">.env</code>, as described in <a href="{{ route('marketing.docs.selfhost.email') }}" class="doc-link">Email Setup</a>.</p>

        <p class="text-gray-600 dark:text-gray-300 mb-4">If only the timed messages are missing (reminders, feedback requests, scheduled newsletters) while ticket confirmations arrive normally, the mail configuration is fine and the <a href="#cron" class="doc-link">cron job</a> is not running. If you have switched <code class="doc-inline-code">QUEUE_CONNECTION</code> away from the shipped <code class="doc-inline-code">sync</code> value, a growing <code class="doc-inline-code">jobs</code> table is the same symptom: nothing is draining the queue.</p>

        <h3 class="doc-subheading">Uploaded images do not load</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Uploads are served through a <code class="doc-inline-code">public/storage</code> symlink that setup creates for you. If <code class="doc-inline-code">public</code> was not writable at the time, setup carries on without it and images 404 afterwards. Fix the ownership from the <a href="#permissions" class="doc-link">file permissions</a> step, then create the link yourself with <code class="doc-inline-code">php artisan storage:link</code>.</p>

        <h3 id="troubleshooting-public" class="doc-subheading">Links lost <code class="doc-inline-code">/public</code>, or the site stopped answering</h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">An install in a folder of its site (for example <code class="doc-inline-code">https://example.com/events</code>) answers with and without <code class="doc-inline-code">/public</code>, and uses the shorter address once it has checked that it works (see <a href="{{ route('marketing.docs.selfhost.admin') }}#settings-site-address" class="doc-link">Site address</a>). To keep <code class="doc-inline-code">/public</code> in links, turn off <strong class="text-gray-900 dark:text-white">Use the shorter address</strong> in Admin &gt; Settings.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">If the site stops answering after an update and you cannot reach Settings, switch the change off without the admin: create an empty file named <code class="doc-inline-code">no-folder-fix</code> in <code class="doc-inline-code">storage/framework</code>, or add <code class="doc-inline-code">ES_FOLDER_FIX=false</code> to <code class="doc-inline-code">.env</code>. Links then use <code class="doc-inline-code">/public</code> again; short links already sent (emails, tickets) stop working while it is off. Updates keep that file.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">If the shorter address never passes its check, nothing changes: links keep <code class="doc-inline-code">/public</code> and keep working. The usual cause is a web server that does not read the <code class="doc-inline-code">.htaccess</code> file in the project folder (Apache with <code class="doc-inline-code">AllowOverride None</code>), or one that sends every unknown address to the app without serving its files there (nginx or Caddy with the root on the project folder). To leave <code class="doc-inline-code">/public</code> out on such a server, point the document root at <code class="doc-inline-code">public</code> and set <code class="doc-inline-code">APP_URL</code> without it; links with <code class="doc-inline-code">/public</code> that were already sent (QR codes, emails) then stop working, so keep the setup you have if those matter.</p>

        <h3 class="doc-subheading">Ticket QR codes don't scan, or the site answers on <code class="doc-inline-code">/public</code></h3>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Your web server's document root must point at the <code class="doc-inline-code">public</code> directory inside the project, not at the project folder itself. When the root is set one level too high, the app answers on both <code class="doc-inline-code">https://your-domain.com/</code> and <code class="doc-inline-code">https://your-domain.com/public/</code>, and links generated from a page you reached through <code class="doc-inline-code">/public/</code> carry that segment too.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">The give-away is that the same ticket shows one QR code when opened from a confirmation email and a different one when opened from the Sales page. Fix the document root, then confirm that <code class="doc-inline-code">APP_URL</code> in <code class="doc-inline-code">.env</code> exactly matches the address people use to reach the site. <code class="doc-inline-code">APP_URL</code> is what the app trusts when it builds the URL inside a ticket's QR code, so it must include a sub-path if you genuinely serve the app from one.</p>

        <div class="doc-callout doc-callout-warning">
            <div class="doc-callout-title">Already-issued QR codes keep the old address</div>
            <p>QR codes printed or emailed before you correct <code class="doc-inline-code">APP_URL</code> keep pointing at the old address. Re-send the ticket email to reissue them.</p>
        </div>
    </section>

    <!-- Custom translations -->
    <section id="translations" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 21l5.25-11.25L21 21m-9-3h7.5M3 5.621a48.474 48.474 0 016-.371m0 0c1.12 0 2.233.038 3.334.114M9 5.25V3m3.334 2.364C11.176 10.658 7.69 15.08 3 17.502m9.334-12.138c.896.061 1.785.147 2.666.257m-4.589 8.495a18.023 18.023 0 01-3.827-5.802" />
            </svg>
            Custom translations
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Rename built-in UI terms (for example "Event schedule" to "Artist schedule", "Lineup" to "Artists", or "Curator" to "Event Planner") without your changes being wiped out by <code class="doc-inline-code">php artisan app:update</code>.</p>

        <div class="doc-callout doc-callout-info mb-6">
            <div class="doc-callout-title">Prefer the admin panel</div>
            <p>The easiest way to customize translations is the <a href="{{ route('marketing.docs.selfhost.admin') }}#system-translations" class="doc-link">Translations page</a> in the admin panel (System &gt; Translations): search every string, edit any language, and optionally share improvements with the community. Hand-made files described below keep working and are adopted into the editor automatically.</p>
        </div>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Drop a PHP file in:</p>
        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>path</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>storage/app/lang/{locale}/{file}.php</code></pre>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-4">The admin editor manages three files: <code class="doc-inline-code">messages.php</code> (UI strings), <code class="doc-inline-code">accessibility.php</code>, and <code class="doc-inline-code">marketing.php</code>. List the keys you want to change and nothing else; the bundled translations fill in the rest:</p>
        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>php</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>&lt;?php
// storage/app/lang/en/messages.php
return [
'schedule_type_talent' =&gt; 'Artist schedule',
'lineup' =&gt; 'Artists',
'curator' =&gt; 'Event Planner',
'curators' =&gt; 'Event Planners',
];</code></pre>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Create one directory per locale you want to override (<code class="doc-inline-code">en</code>, <code class="doc-inline-code">es</code>, <code class="doc-inline-code">fr</code>, &hellip;). The full list of supported locales lives in <code class="doc-inline-code">config/app.php</code> under <code class="doc-inline-code">supported_languages</code>.</p>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Files for any other group, such as <code class="doc-inline-code">validation.php</code> or <code class="doc-inline-code">auth.php</code>, are honored the same way. They simply sit outside the admin editor, which never rewrites or prunes them.</p>

        <div class="doc-callout doc-callout-info">
            <div class="doc-callout-title">Why this works</div>
            <p>Changes apply on the next request, no cache clear is required (with OPcache set to <code class="doc-inline-code">opcache.validate_timestamps=0</code>, reload PHP-FPM after editing a file by hand; the admin editor refreshes the files it writes itself). <code class="doc-inline-code">storage/app/</code> is gitignored, so your overrides survive <code class="doc-inline-code">php artisan app:update</code>, <code class="doc-inline-code">git pull</code>, and fresh checkouts. New keys added in future releases continue to show their bundled English (or translated) value until you override them.</p>
        </div>
    </section>

    <!-- Custom dashboard links -->
    <section id="custom-links" class="doc-section">
        <h2 class="doc-heading">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-500 dark:text-gray-400 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.688a4.5 4.5 0 011.242 7.244l-4.5 4.5a4.5 4.5 0 01-6.364-6.364l1.757-1.757m13.35-.622l1.757-1.757a4.5 4.5 0 00-6.364-6.364l-4.5 4.5a4.5 4.5 0 001.242 7.244" />
            </svg>
            Custom dashboard links
        </h2>
        <p class="text-gray-600 dark:text-gray-300 mb-4">Add up to three custom links to the sidebar of the admin portal (for example a support site, community forum, or internal tool). They appear for everyone signed in, just below the <span class="font-semibold text-gray-900 dark:text-white">Newsletters</span> link, and open in a new tab. This works in both selfhosted and SaaS deployments.</p>

        <p class="text-gray-600 dark:text-gray-300 mb-4">Set the following variables in your <code class="doc-inline-code">.env</code> file. A link only appears when <span class="font-semibold text-gray-900 dark:text-white">both</span> its title and URL are filled in, so you can configure one, two, or three links:</p>

        <div class="doc-code-block">
            <div class="doc-code-header">
                <span>.env</span>
                <button class="doc-copy-btn">Copy</button>
            </div>
            <pre><code>CUSTOM_LINK_1_TITLE=<span class="code-string">"Support"</span>
CUSTOM_LINK_1_URL=<span class="code-string">"https://support.example.com"</span>
CUSTOM_LINK_2_TITLE=<span class="code-string">"Community"</span>
CUSTOM_LINK_2_URL=<span class="code-string">"https://community.example.com"</span>
CUSTOM_LINK_3_TITLE=
CUSTOM_LINK_3_URL=</code></pre>
        </div>

        <div class="doc-callout doc-callout-tip">
            <div class="doc-callout-title">Reload cached config</div>
            <p>If you have run <code class="doc-inline-code">php artisan config:cache</code>, re-run it (or <code class="doc-inline-code">php artisan config:clear</code>) after editing <code class="doc-inline-code">.env</code> so the new links take effect.</p>
        </div>
    </section>
</x-docs-page>
