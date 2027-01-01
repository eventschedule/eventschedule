<?php

namespace App\Providers;

use App\Services\Mail\InstallMailSettings;
use Illuminate\Mail\MailManager;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Puts the mail server a selfhost admin saved on /admin/email in force in every process: a page, a
 * command, each run of the scheduler, and a queue worker that started before it was saved
 * (App\Services\Mail\InstallMailSettings). Nothing here runs on the hosted service.
 */
class InstallMailServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! InstallMailSettings::offered()) {
            return;
        }

        $this->callAfterResolving('mail.manager', function (MailManager $mailers) {
            $mailers->extend(InstallMailSettings::MAILER, fn () => InstallMailSettings::transport($mailers));
        });

        InstallMailSettings::apply();

        Event::listen(JobProcessing::class, fn () => InstallMailSettings::apply());
    }
}
