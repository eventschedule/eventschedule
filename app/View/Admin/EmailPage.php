<?php

namespace App\View\Admin;

use App\Models\User;
use App\Services\Mail\InstallMailProblem;
use App\Services\Mail\InstallMailProviders;
use App\Services\Mail\InstallMailSettings;
use App\Services\Mail\InstallMailTest;
use Carbon\Carbon;

/** /admin/email: what sends this selfhost install's mail now, and the form that changes it. */
final class EmailPage
{
    /** @return array<string, mixed> */
    public function load(User $admin): array
    {
        $source = InstallMailSettings::source();
        $last = $source ? InstallMailTest::last() : null;
        $server = $source ? InstallMailTest::server() : '';
        $from = (string) config('mail.from.address');
        $saved = InstallMailSettings::saved();

        return [
            'source' => $source,
            'server' => $server,
            'fromAddress' => $from,
            'fromName' => (string) config('mail.from.name'),
            'last' => $last ? [
                // Less than a minute ago is now: nobody counts the seconds since.
                'at' => now()->timestamp - $last['at'] < 60 ? now() : Carbon::createFromTimestamp($last['at']),
                'problem' => $last['problem'] ? self::problem($last['problem'], [
                    'server' => $server,
                    'port' => $source === 'page' ? $saved['port'] : config('mail.mailers.smtp.port'),
                    'from' => $from,
                    'email' => $admin->email,
                    'provider' => $source === 'page' ? $saved['provider'] : null,
                ]) : null,
            ] : null,
            'saved' => $saved,
            'passwordLost' => InstallMailSettings::passwordIsLost(),
            'testTo' => $admin->email,
            'providers' => $this->providers(),
            'siteName' => (string) config('mail.configured.from.name', config('app.name')),
        ];
    }

    /**
     * What went wrong and what to do about it, in words.
     *
     * @param  array{server?: string, port?: int|string, from?: string, email?: string, provider?: string}  $with
     */
    public static function problem(string $problem, array $with): string
    {
        $problem = in_array($problem, InstallMailProblem::ALL, true) ? $problem : InstallMailProblem::UNKNOWN;
        $provider = InstallMailProviders::find($with['provider'] ?? null);

        if ($problem === InstallMailProblem::SIGN_IN && ($provider['secret'] ?? null) === 'app') {
            return __('messages.site_email_problem_sign_in_app', ['name' => $provider['name']]);
        }

        return __('messages.site_email_problem_'.$problem, [
            'server' => $with['server'] ?? '',
            'port' => $with['port'] ?? '',
            'from' => $with['from'] ?? '',
            'email' => $with['email'] ?? '',
        ]);
    }

    /**
     * Every choice of the form with the words that change with it: groups of the list, and for each
     * the labels, the help and the server's details its script puts in the fields.
     *
     * @return array{groups: array<string, array<string, string>>, texts: array<string, array<string, mixed>>}
     */
    private function providers(): array
    {
        $texts = [];

        foreach (InstallMailProviders::accounts() + InstallMailProviders::services() as $key => $provider) {
            $name = ['name' => $provider['name']];
            $texts[$key] = [
                'host' => $provider['host'],
                'port' => $provider['port'],
                'encryption' => $provider['encryption'],
                'example' => $provider['example'] ?? '',
                'url' => $provider['url'],
                'open' => $provider['secret'] === 'app' ? __('messages.site_email_make_app_password') : __('messages.site_email_open', $name),
                'intro' => __('messages.site_email_secret_'.$provider['secret'], $name),
                'user' => match ($provider['user']) {
                    'address' => __('messages.site_email_address_of', $name),
                    'login' => __('messages.site_email_user_of', $name),
                    default => null,
                },
                'secret' => match ($provider['secret']) {
                    'app' => __('messages.site_email_app_password'),
                    'key' => __('messages.site_email_api_key'),
                    default => __('messages.site_email_password_of', $name),
                },
                'asksFrom' => $provider['user'] !== 'address',
                'fromHelp' => __('messages.site_email_from_help', $name),
            ];
        }

        $texts[InstallMailProviders::OTHER] = [
            'host' => '', 'port' => 587, 'encryption' => 'tls', 'example' => 'smtp.example.com', 'url' => null, 'open' => null,
            'intro' => __('messages.site_email_other_intro'),
            'user' => __('messages.site_email_user'),
            'secret' => __('messages.password'),
            'asksFrom' => true,
            'fromHelp' => __('messages.site_email_from_help_other'),
        ];

        return [
            'groups' => [
                __('messages.site_email_accounts') => array_column(array_map(fn ($key, $one) => [$key, $one['name']], array_keys(InstallMailProviders::accounts()), InstallMailProviders::accounts()), 1, 0),
                __('messages.site_email_services') => array_column(array_map(fn ($key, $one) => [$key, $one['name']], array_keys(InstallMailProviders::services()), InstallMailProviders::services()), 1, 0),
            ],
            'texts' => $texts,
        ];
    }
}
