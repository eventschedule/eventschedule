<?php

namespace App\Actions\Setups;

use App\Jobs\BuildSetup;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * Starts a request where it was sent from, as soon as the answer has gone out: the person is looking at
 * the page, and the queue is drained by a job that starts once a minute. The queued BuildSetup stays as
 * the safety net. Whichever of the two comes first takes the row (BuildSetup::claim()) and the other
 * does nothing, so neither needs to know of the other.
 *
 * A web server has other people to answer, so only a few run at a time and the next one is left to the
 * queue. Each holds a place in the cache that lets go of itself: a process that is killed keeps nobody
 * out for longer than a run may take, and the row it leaves `working` is ended by EndSetup::stuck().
 */
final class RunSetupNow
{
    public const AT_ONCE = 2;

    /** Above BuildSetup::$timeout, which SetupModel stops asking well before. */
    private const SECONDS = 130;

    public static function afterTheAnswer(int $requestId): void
    {
        dispatch(static fn () => self::run($requestId))->afterResponse();
    }

    private static function run(int $requestId): void
    {
        for ($place = 1; $place <= self::AT_ONCE; $place++) {
            $lock = Cache::lock("setup-now:$place", self::SECONDS);
            if ($lock->get()) {
                try {
                    self::asAWorker(fn () => app()->call([new BuildSetup($requestId), 'handle']));
                } catch (\Throwable $e) {
                    report($e);
                } finally {
                    $lock->release();
                }

                return;
            }
        }
    }

    /** With nobody signed in and the app's own language, as the queue runs it: what is made must not depend on which of the two made it. */
    private static function asAWorker(\Closure $run): void
    {
        set_time_limit(self::SECONDS); // @phpstan-ignore function.resultUnused (it lifts this request's time limit)

        [$guard, $locale] = [Auth::getDefaultDriver(), app()->getLocale()];
        Auth::viaRequest('nobody', fn () => null);
        config(['auth.guards.nobody' => ['driver' => 'nobody']]);
        Auth::shouldUse('nobody');
        app()->setLocale((string) config('app.fallback_locale'));

        try {
            $run();
        } finally {
            Auth::shouldUse($guard);
            app()->setLocale($locale);
        }
    }
}
