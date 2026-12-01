<?php

namespace App\Providers;

use App\Support\HomeSchedule;
use App\Support\SiteAddress;
use App\Support\SiteDefaults;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * The address a selfhost install hands out (App\Support\SiteAddress), and the defaults a new
 * version brings to one (App\Support\SiteDefaults).
 *
 * Every boot writes app.url, so a config cached by `php artisan optimize` while the short address
 * was in use is corrected on the next boot, and turning it off takes effect without a cache clear.
 * Only an install whose APP_URL ends in "/public" reads anything here, so the rest pay nothing.
 */
class SiteAddressServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // A config cached by an older version has no configured_url: APP_URL is still app.url there.
        if (config('app.configured_url') === null) {
            config(['app.configured_url' => (string) config('app.url')]);
        }

        $this->useAddress();

        // The scheduler's check, once a day (SiteDefaults::tick() keeps its own gate).
        Event::listen(CommandStarting::class, function (CommandStarting $event) {
            if ($event->command === 'schedule:run') {
                try {
                    SiteDefaults::tick();
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        });

        // One ask per visit: while the network's invitation is open, the card (and the default
        // it would announce) waits for the next one, as the dashboard's other prompts do.
        View::composer('home', function ($view) {
            $user = auth()->user();
            $view->with('siteDefaults', $user && empty($view->getData()['federationInvite']) ? SiteDefaults::forDashboard($user) : []);
        });

        View::composer('admin.settings', function ($view) {
            $view->with('siteAddressCard', SiteDefaults::forSettings());
            $view->with('homeScheduleAdopted', HomeSchedule::available() ? HomeSchedule::adopted() : null);
        });
    }

    private function useAddress(): void
    {
        $configured = SiteAddress::configured();
        $short = SiteAddress::shortOf($configured);

        if ($short === null || ! HomeSchedule::available()) {
            return;
        }

        try {
            $url = SiteAddress::inUse() ?? $configured;
        } catch (\Throwable) {
            $url = $configured;
        }

        config(['app.url' => $url]);

        // The public disk's address is built from APP_URL when the config is read.
        $disk = rtrim((string) config('filesystems.disks.public.url'), '/');
        if ($disk === $configured.'/storage' || $disk === $short.'/storage') {
            config(['filesystems.disks.public.url' => $url.'/storage']);
        }

        // A console process (the scheduler, a queued mail) built its URL root from APP_URL before
        // any provider ran.
        if ($this->app->runningInConsole()) {
            URL::forceRootUrl($url);
        }
    }
}
