<?php

namespace App\View\Marketing;

/**
 * What /selfhost shows: the three ways to install, every feature an install has switched on, and what
 * stays yours to look after.
 */
final class SelfhostPage
{
    /** The one line every install needs, as the installation guide gives it. */
    public const CRON = '* * * * * php /path/to/eventschedule/artisan schedule:run > /dev/null 2>&1';

    /** The ready image's Compose file, as the Docker guide gives it. */
    public const COMPOSE = 'https://raw.githubusercontent.com/eventschedule/dockerfiles/main/image/docker-compose.yml';

    /**
     * Every feature of docs/FEATURES.md an install has: name, page (a route), drawn large, and whether
     * it exists on a selfhosted install only. isPro() and isEnterprise() are both true there.
     */
    private const FEATURES = [
        ['Paid ticketing', 'marketing.ticketing', true, false],
        ['Recurring events', 'marketing.recurring_events', false, false],
        ['Allocated seating', 'marketing.allocated_seating', true, false],
        ['Promo codes', null, false, false],
        ['Calendar sync', 'marketing.calendar_sync', true, false],
        ['AI flyers', null, false, false],
        ['Stripe and PayPal checkout', 'marketing.paypal', false, false],
        ['QR scanning at the door', null, false, false],
        ['Team members', 'marketing.team_scheduling', true, false],
        ['Gift cards', 'marketing.gift_cards', false, false],
        ['Sub-schedules', 'marketing.sub_schedules', false, false],
        ['Refunds', null, false, false],
        ['Auto import from the web', null, true, true],
        ['Newsletters', 'marketing.newsletters', true, false],
        ['REST API', null, true, false],
        ['Private events', 'marketing.private_events', false, false],
        ['Passes and subscriptions', null, false, false],
        ['Embed on your site', null, false, false],
        ['Webhooks', null, false, false],
        ['Box office', null, false, false],
        ['AI import', 'marketing.ai', true, false],
        ['Ticket add-ons', null, false, false],
        ['White label, bar one small credit', 'marketing.white_label', true, false],
        ['Free registration', null, false, false],
        ['Availability', null, false, false],
        ['Installments', null, false, false],
        ['Built-in analytics', 'marketing.analytics', false, false],
        ['Custom fields', 'marketing.custom_fields', false, false],
        ['WhatsApp event creation', null, false, false],
        ['Fan videos and photos', 'marketing.fan_videos', false, false],
        ['Check-in dashboard', null, false, false],
        ['Event polls', 'marketing.polls', false, false],
        ['Event graphics', 'marketing.event_graphics', true, false],
        ['Feeds', null, false, false],
        ['Ticket waitlist', null, false, false],
        ['Appointments', 'marketing.appointments', false, false],
        ['One-click updates', null, true, true],
        ['Custom CSS', null, false, false],
        ['AI branding', null, false, false],
        ['Email subscribers', null, false, false],
        ['Per-guest tickets', null, false, false],
        ['Event templates', null, false, false],
        ['Import from a link', null, false, false],
        ['Agenda scanning', null, false, false],
        ['Ticket widget', null, false, false],
        ['Online events', null, false, false],
        ['Paid appointments', null, false, false],
        ['Your own domain, install-wide', null, false, false],
        ['Backup and restore', null, false, false],
        ['Invoice Ninja', null, false, false],
        ['Post-event feedback', null, false, false],
        ['Calendar feeds', null, false, false],
        ['AI descriptions', null, false, false],
        ['Sales export', null, false, false],
        ['Event requests', null, false, false],
        ['Carpools', null, false, false],
        ['Scheduled graphic emails', null, false, false],
        ['Multi-event cart', null, false, false],
        ['Push notifications', null, false, false],
        ['Boost with ads', null, false, false],
        ['Venue maps', null, false, false],
        ['Attendee import', null, false, false],
        ['AI captions', null, false, false],
        ['Photo gallery', null, false, false],
        ['Unlimited events', null, false, false],
        ['Sponsor logos', null, false, false],
        ['Eventbrite import', null, false, false],
        ['Announcement banner', null, false, false],
    ];

    /** What nobody does for you. */
    public const CHORES = [
        ['The server.', 'A VPS, a shared host or a box under your desk.'],
        ['SSL and the domain.', 'HTTPS is required. Most hosts issue a free certificate.'],
        ['The cron entry.', 'One line, once; the Docker image brings its own. Without it reminders and sync stop.'],
        ['Backups.', 'Export and restore is built in, but scheduling it is on you.'],
        ['Outbound email.', 'Point it at an SMTP service or tickets go nowhere.'],
        ['Disk for uploads.', 'Flyers, fan photos and graphics sit on your filesystem.'],
    ];

    /** @return array<int, array{name: string, url: ?string, big: bool, only: bool}> */
    public static function features(): array
    {
        return array_map(fn (array $row) => [
            'name' => $row[0], 'url' => $row[1] ? route($row[1]) : null, 'big' => $row[2], 'only' => $row[3],
        ], self::FEATURES);
    }

    /**
     * The three ways in. Every command is the installation guide's or the dockerfiles repository's own.
     * A line is what it is (c: a note, p: a command, y: the cron entry, w: output, g: done) and its
     * words, where :domain is the address the visitor typed.
     *
     * @return array<string, array{name: string, short: string, title: string, text: string, link: array{0: string, 1: string}, facts: array<int, string>, lines: array<int, array{0: string, 1: string}>}>
     */
    public static function ways(): array
    {
        $rest = [['c', ''], ['c', '# reminder emails, calendar sync and expiring'], ['c', '# ticket reservations run from this line'], ['c', ''], ['g', '✓ sign in at :domain']];

        return [
            'docker' => [
                'name' => 'Docker', 'short' => 'The ready image', 'title' => 'The ready Docker image',
                'text' => 'Two containers, the app and its database, and nothing else on the host. There is no setup wizard and no cron entry: you go straight to creating your account.',
                'link' => ['Read the Docker guide', route('marketing.docs.selfhost.docker')],
                'facts' => ['Built and tested from each release, for Intel/AMD and ARM', 'Put a reverse proxy in front for HTTPS', 'Suits any machine with Docker, a NAS included'],
                'lines' => [['p', '$ mkdir eventschedule && cd eventschedule'], ['p', '$ curl -fsSLO '.self::COMPOSE], ['p', '$ echo "DB_PASSWORD=$(openssl rand -hex 24)" > .env'], ['p', '$ docker compose up -d'], ['c', ''], ['w', '  app          the site on port 8080, scheduler included'], ['w', '  db           MariaDB 11.4'], ['c', ''], ['c', '# a new version, when you want it'], ['p', '$ docker compose pull && docker compose up -d'], ['c', ''], ['g', '✓ sign in at :domain']],
            ],
            'softaculous' => [
                'name' => 'Softaculous', 'short' => 'One click, no terminal', 'title' => 'A shared host',
                'text' => 'The hosting account you may already pay for, with PHP and MySQL included. The least to look after.',
                'link' => ['Open it in Softaculous', 'https://www.softaculous.com/apps/calendars/Event_Schedule'],
                'facts' => ['Install in one click, or upload the zip', 'The release needs no Composer and no Node', 'Suits one venue, club or festival'],
                'lines' => [['c', '# in cPanel, open Softaculous and press Install'], ['c', '# or upload the release zip and point the domain at /public'], ['c', ''], ['c', '# then add one job under Cron Jobs'], ['y', self::CRON], ...$rest],
            ],
            'manual' => [
                'name' => 'Manual', 'short' => 'Full control, any host', 'title' => 'Your own VPS',
                'text' => 'A small Linux server where you install PHP, the database and the web server yourself. Every setting is in reach, and so is every chore.',
                'link' => ['Read the installation guide', route('marketing.docs.selfhost.installation')],
                'facts' => ['One crontab line, no worker to babysit', 'Add the certificate before the wizard', 'Suits someone who already runs Linux'],
                'lines' => [['c', '# unzip the release, point the web server at /public'], ['c', '# open :domain and finish the setup wizard'], ['c', ''], ['p', '$ crontab -e'], ['y', self::CRON], ...$rest],
            ],
        ];
    }

    /** The guides, as /docs/selfhost files them. @return array<string, array<string, string>> */
    public static function manual(): array
    {
        $guide = fn (string $page) => route('marketing.docs.selfhost'.($page ? '.'.$page : ''));

        return [
            'Setup' => ['Overview' => $guide(''), 'Installation guide' => $guide('installation'), 'Docker' => $guide('docker'), 'Updating' => $guide('installation').'#updating', 'Email and SMTP' => $guide('email'), 'AI keys' => $guide('ai')],
            'Integrations' => ['Stripe' => $guide('stripe'), 'Google Calendar' => $guide('google_calendar'), 'Outlook and Microsoft 365' => $guide('microsoft_calendar'), 'Google Wallet passes' => $guide('google_wallet'), 'Apple Wallet passes' => $guide('apple_wallet')],
            'Operations' => ['Admin panel' => $guide('admin'), 'Event Schedule network' => $guide('federation'), 'Boost ads' => $guide('boost'), 'Accessibility' => $guide('accessibility')],
            'Source' => ['Main repository' => 'https://github.com/eventschedule/eventschedule', 'Docker files' => 'https://github.com/eventschedule/dockerfiles', 'Issues' => 'https://github.com/eventschedule/eventschedule/issues', 'The licence, case by case' => marketing_url('/open-source').'#license'],
        ];
    }

    /** The release out now and the one before it, for the update card. @return array{0: string, 1: string} */
    public static function versions(): array
    {
        $latest = config('self-update.version_installed', 'v1.0.121');

        return [preg_replace_callback('/(\d+)$/', fn ($m) => (string) max(0, (int) $m[1] - 1), $latest), $latest];
    }
}
