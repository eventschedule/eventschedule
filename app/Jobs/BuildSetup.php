<?php

namespace App\Jobs;

use App\Actions\Setups\ApplySetup;
use App\Actions\Setups\EndSetup;
use App\Models\SetupRequest;
use App\Services\Setups\SetupCannotApply;
use App\Services\Setups\SetupChange;
use App\Services\Setups\SetupFile;
use App\Services\Setups\SetupFileRefused;
use App\Services\Setups\SetupGround;
use App\Services\Setups\SetupModel;
use App\Services\Setups\SetupPictures;
use App\Services\Setups\SetupReader;
use App\Services\Setups\SetupReading;
use App\Services\Setups\SetupResult;
use App\Services\Setups\SetupScreen;
use App\Services\Setups\SetupText;
use App\Services\Setups\SetupVerdict;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

/**
 * A confirmed request, from words to a private schedule: screened, read, checked, screened again, made.
 * Three questions to the model, a fourth when the reading left something out, one after the other, and
 * each answer is checked in code before the next step. A change asked for later (ChangeSetup) goes the same way, all their words
 * together, and is read as a difference. Whatever happens the row ends somewhere a page can say: ready,
 * held for the operator, refused or failed.
 *
 * It is tried once. What goes wrong here goes wrong again, and every try costs; a worker killed in the
 * middle leaves the row `working`, which App\Actions\Setups\EndSetup::stuck() ends.
 *
 * Held, a request waits for the operator. Released (App\Actions\Setups\StartSetup writes `released`
 * into `screen`) it runs here again with the screens' word set aside and everything else as before.
 */
class BuildSetup implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    /**
     * A run takes some six seconds, and SetupModel stops asking well before this. Under the queue's
     * retry_after (960 on `database`), or a second worker would take a job that is still running.
     */
    public int $timeout = 120;

    /** From one network address: a school or an office shares one. */
    private const REFUSED_FROM_ADDRESS = 3;

    public function __construct(public int $requestId) {}

    public function handle(SetupReader $reader, SetupChange $change, ApplySetup $apply): void
    {
        $request = $this->claim();
        if (! $request) {
            return;
        }

        $model = new SetupModel;
        try {
            $this->build($request, $model, $request->setup_hash === null ? $reader : $change, $apply);
        } catch (SetupFileRefused $refused) {
            // An answer that is no setup is the sign of a model that was talked into something.
            EndSetup::stopped($request, new SetupVerdict(SetupVerdict::UNSURE, SetupVerdict::BY_FILE, $refused->why));
        } catch (SetupCannotApply $cannot) {
            EndSetup::failed($request, $cannot->why);
        } catch (\Throwable $e) {
            // Where it broke and not what it said: a database error quotes the row, which is their text.
            report(new \RuntimeException('Setup request '.$request->id.' failed: '.$e::class.' at '.basename($e->getFile()).':'.$e->getLine()));
            EndSetup::failed($request, 'error');
        } finally {
            $model->keepCount($request);
        }
    }

    /** The row, taken by this run alone; null when it is not one to build. */
    private function claim(): ?SetupRequest
    {
        return DB::transaction(function (): ?SetupRequest {
            $request = SetupRequest::whereKey($this->requestId)->lockForUpdate()->first();
            if (! $request || $request->status !== SetupRequest::CONFIRMED || ! $request->isConfirmed()) {
                return null;
            }
            $request->forceFill(['status' => SetupRequest::WORKING, 'started_at' => now(), 'attempts' => $request->attempts + 1])->save();

            return $request;
        });
    }

    private function build(SetupRequest $request, SetupModel $model, SetupReader|SetupChange $reader, ApplySetup $apply): void
    {
        $pictures = SetupPictures::of($request);
        // The operator let through what they read then, never a change that came after it.
        $first = $request->setup_hash === null;
        $released = $first && ($request->screen['released'] ?? false);

        // Held at the last screen and let through: what was read then is what the operator saw.
        if ($released && $request->setup) {
            $reading = new SetupReading(SetupFile::from($request->setup, SetupGround::of($request, $pictures)), $request->result['waiting'] ?? []);
            SetupResult::step($request, 'checked');
        } else {
            $reading = $this->screenAndRead($request, $pictures, $model, $reader, $released);
            if (! $reading) {
                return;
            }
        }

        $role = $apply->handle($request, $reading->file, $pictures);
        SetupResult::made($request, $role->user, $reading);
        // One save, after the transaction: what follows from `ready` hangs on it and reads the result.
        $request->forceFill(['status' => EndSetup::restsAt($request), 'finished_at' => now()])->save();
    }

    private function screenAndRead(SetupRequest $request, SetupPictures $pictures, SetupModel $model, SetupReader|SetupChange $reader, bool $released): ?SetupReading
    {
        $verdict = $released ? null : ($this->turnedAwayToday($request)
            ? new SetupVerdict(SetupVerdict::SPAM, SetupVerdict::BY_RULES, 'again')
            : $this->screen($request, $pictures, $model));
        if ($verdict && ! $verdict->isClean()) {
            EndSetup::stopped($request, $verdict);

            return null;
        }

        // The words as the screen read them: the reader gets the same, and a quote is looked up in them.
        $request->forceFill(['words' => SetupText::plain((string) $request->words), 'screen' => ($verdict?->toArray() ?? []) + (array) $request->screen]);
        SetupResult::step($request, 'screened');

        $reading = $reader->read($request, $pictures, $model);
        if (! $reading || ! $reading->file->saysSomething()) {
            EndSetup::failed($request, $reading ? 'nothing_read' : 'no_answer');

            return null;
        }
        // Kept before the last screen, so the operator can look at what was read. A change is not: the row holds the setup that was made until another one is (ApplySetup).
        if ($request->setup_hash === null) {
            $request->forceFill(['setup' => $reading->file->toArray(), 'pictures' => $reading->shownIn($request->pictures)]);
        }
        SetupResult::step($request, 'read');

        $finished = $released ? null : SetupScreen::finished($reading->file->names(), $reading->file->words(), $model);
        if ($finished && ! $finished->isClean()) {
            $request->forceFill(['result' => ['waiting' => $reading->phrases] + (array) $request->result]);
            EndSetup::stopped($request, $finished);

            return null;
        }
        SetupResult::step($request, 'checked');

        return $reading;
    }

    private function screen(SetupRequest $request, SetupPictures $pictures, SetupModel $model): SetupVerdict
    {
        $words = (string) $request->words;
        $from = $request->result['change_from'] ?? null;

        return filled($request->refused_words) && $from !== null
            ? SetupScreen::readAfterRefusal($words, $request->refused_words, trim(mb_substr($words, $from)), $pictures->forModel(), $model)
            : SetupScreen::read($words, $pictures->forModel(), $model);
    }

    /**
     * Somebody who was turned away tries other words at once. For a day what the same mail address
     * sends is turned away with no model asked, so trying costs them time and tells them nothing. So is
     * what comes from the same network address, after three of its requests were.
     */
    private function turnedAwayToday(SetupRequest $request): bool
    {
        $refused = fn (string $column, ?string $of) => blank($of) ? 0 : SetupRequest::where('status', SetupRequest::REFUSED)
            ->where('created_at', '>', now()->subDay())
            ->where('id', '<', $request->id)
            // From what was really refused, or a try a day would keep the door shut for ever.
            ->where(fn ($first) => $first->whereNull('screen->rule')->orWhere('screen->rule', '!=', 'again'))
            ->where($column, $of)
            ->count();

        return $refused('email', $request->email) > 0 || $refused('address', $request->address) >= self::REFUSED_FROM_ADDRESS;
    }

    public function failed(?\Throwable $e): void
    {
        $request = SetupRequest::find($this->requestId);
        if ($request?->status === SetupRequest::WORKING) {
            EndSetup::failed($request, 'error');
        }
    }
}
