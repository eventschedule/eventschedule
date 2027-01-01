<?php

namespace App\Actions\Admin;

use App\Models\User;
use App\Services\Admin\AuditService;
use App\Services\Mail\InstallMailSettings;
use App\Services\Mail\InstallMailTest;

/**
 * Sets up, changes or takes out the mail server of a selfhost install (/admin/email). Nothing is
 * kept until the server has accepted a test, so a change that does not work leaves the old one in use.
 */
final class SaveInstallMail
{
    public function __construct(private InstallMailTest $test) {}

    /**
     * @param  array<string, mixed>  $settings  as InstallMailSettings::save() takes them
     * @param  string|null  $password  the one typed, null to go on with the saved one
     * @return string|null what went wrong (InstallMailProblem), null where it was accepted and saved
     */
    public function tryAndKeep(User $admin, array $settings, #[\SensitiveParameter] ?string $password): ?string
    {
        $typed = ($password ?? '') !== '';
        $password = $typed ? $password : InstallMailSettings::password();

        if ($problem = $this->test->typed($admin, $settings, $password)) {
            return $problem;
        }

        $before = $this->forTheLog();
        InstallMailSettings::save($settings, $password);
        $this->test->remember(null);

        $this->log($admin, $before, $this->forTheLog() + ['password' => $typed ? 'typed' : 'kept'], 'Updated site email settings');

        return null;
    }

    public function forget(User $admin): void
    {
        $before = $this->forTheLog();

        if ($before === []) {
            return;
        }

        InstallMailSettings::forget();
        $this->log($admin, $before, [], 'Removed site email settings');
    }

    private function log(User $admin, array $before, array $after, string $what): void
    {
        AuditService::log(AuditService::ADMIN_SETTINGS_UPDATE, $admin->id, null, null, $before, $after, $what);
    }

    /** @return array<string, mixed> what saved() gives, which never holds the password */
    private function forTheLog(): array
    {
        return InstallMailSettings::saved() ?? [];
    }
}
