<?php

namespace App\Actions\Events\Save;

use App\Models\Event;
use App\Services\Ai\AiImageIssuance;
use App\Services\Events\EventFlyer;
use App\Services\Schedules\SponsorUtils;
use App\Services\Storage\PendingFiles;
use App\Services\Storage\StoredFiles;
use App\Services\Ticketing\EventSelling;
use App\Support\AfterCommit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The pictures an event's own row names, its flyer and its own sponsors' logos (a step of
 * App\Actions\Events\SaveEvent), in the three moments a file has: prepare() checks and stores the
 * new ones before the save writes anything, putOn() names them on the event ahead of its save, and
 * stored() lets go of the ones they replace once the row is written.
 */
final class EventPictures
{
    public function __construct(private EventFlyer $flyers) {}

    /**
     * @param  ?UploadedFile  $flyer  a flyer the caller hands over as a file of its own (the API, for a
     *                                picture it fetched from an address): it stands where an uploaded
     *                                one would, and outranks the two below exactly as an upload does
     * @param  mixed  $waitingFlyer  the name of a picture an import or a visitor's form left waiting
     *                               (EventFlyer::putWaiting()), which outranks them all and refuses nothing
     *
     * @throws ValidationException when a file is not a picture, or the disk does not take it
     */
    public function prepare(EventFields $fields, ?Event $event, $currentRole, ?UploadedFile $flyer, PendingFiles $files, mixed $waitingFlyer = null): PreparedPictures
    {
        $pictures = new PreparedPictures;

        $this->flyer($fields, $event, $currentRole, $flyer, $waitingFlyer, $files, $pictures);
        $this->sponsors($fields, $event, $currentRole, $files, $pictures);

        return $pictures;
    }

    public function putOn(Event $event, PreparedPictures $pictures): void
    {
        foreach ($pictures->columns as $column => $value) {
            $event->{$column} = $value;
        }
    }

    public function stored(PreparedPictures $pictures, PendingFiles $files): void
    {
        $files->named($pictures->added, $pictures->replaced);

        // Used up right after the save that stores it, not when accepted: a save that failed before
        // this point can be posted again. Not at the end of the save either, or a create that failed
        // past here would let its retry put the same file on a second event.
        if ($pictures->aiFlyer !== null) {
            AfterCommit::run(static fn () => AiImageIssuance::consume($pictures->aiFlyer));
        }
    }

    private function flyer(EventFields $fields, ?Event $event, $currentRole, ?UploadedFile $flyer, mixed $waitingFlyer, PendingFiles $files, PreparedPictures $pictures): void
    {
        $file = $flyer ?? ($fields->hasFile('flyer_image') ? $fields->file('flyer_image') : null);
        $stored = $event?->getAttributes()['flyer_image_url'] ?? null;
        $name = $this->flyers->putWaiting($waitingFlyer, $files);

        if ($name !== null) {
            $pictures->added[] = $name;
        } elseif ($file) {
            $name = $pictures->added[] = $this->flyers->put($file, $files);
        } elseif ($aiName = $fields->input('ai_flyer_image')) {
            // The name EventAiController::generateFlyer() wrote, posted back by the form. It is stored and
            // the flyer it replaces deleted, so it has to be a name issued to the schedule this event
            // is saved under (AiImageIssuance). The shape check alone accepted any PNG flyer, which an
            // uploaded one is too, and refused every AI flyer saved as a JPEG or WebP. Anything else is
            // ignored and deletes nothing; the name already stored is the same form posted again.
            if ($aiName !== $stored) {
                $name = $pictures->aiFlyer = $currentRole ? AiImageIssuance::accept('flyer', $aiName, $currentRole) : null;
                $pictures->aiImageRejected = $name === null;
            }
        } elseif ($fields->input('clone_flyer_image')) {
            $name = $this->copiedFlyer($fields->input('clone_flyer_image'), $files);
            $pictures->added = array_filter([$name]);
        }

        if ($name !== null) {
            $pictures->columns['flyer_image_url'] = $name;
            $pictures->replaced[] = $stored;
        }
    }

    /**
     * Cloned events carry the source flyer's raw filename. Copy it to a fresh file so the
     * clone's flyer is independent: deleting or replacing it never touches the original's
     * file. Lowest priority - skipped if the user uploaded or AI-generated a flyer instead.
     * Read + re-write (not Storage::copy) so the destination inherits the disk's default
     * public visibility - the same write path as a normal upload. Storage::copy() would
     * instead retain the source ACL, which is unreliable on S3/Spaces and could 403.
     */
    private function copiedFlyer(mixed $source, PendingFiles $files): ?string
    {
        if (! is_string($source) || ! preg_match('/^flyer_[a-z0-9]+\.(jpg|jpeg|png|gif|webp)$/', $source) || ! Storage::exists(StoredFiles::path($source))) {
            return null;
        }

        $contents = Storage::get(StoredFiles::path($source));
        if ($contents === null) {
            return null;
        }

        $filename = strtolower('flyer_'.Str::random(32).'.'.pathinfo($source, PATHINFO_EXTENSION));
        if (! $files->put($contents, $filename)) {
            throw ValidationException::withMessages(['flyer_image' => __('messages.an_error_occurred')]);
        }

        return $filename;
    }

    /**
     * An event's own sponsors (a Pro feature), changed by the Sponsors tab and by nothing else.
     *
     * The plan that counts is the event's OWN schedule's as well as the one the form was opened
     * from: gated on $currentRole alone, the same owner saving from their Free venue schedule,
     * and a Free curator that listed the event, each wiped its sponsors. And only a request
     * that carries sponsor_mode had the tab on the page: read with a default, every update
     * through the API (which never sends it) switched the event back to the schedule's
     * sponsors and deleted its logo files. EventSponsorProtectionTest holds each of these.
     */
    private function sponsors(EventFields $fields, ?Event $event, $currentRole, PendingFiles $files, PreparedPictures $pictures): void
    {
        $ownRole = $event ? (new EventSelling($event))->ticketingRole() : null;
        $onPlan = ($currentRole && $currentRole->isPro()) || ($ownRole && $ownRole->isPro());

        if (is_demo_mode() || ($onPlan && ! $fields->has('sponsor_mode'))) {
            // Nothing here was asked to change. What is stored is put back: both columns are fillable,
            // so the save's fill() takes whatever the request posted for them.
            $pictures->columns += ['sponsor_mode' => $event?->getOriginal('sponsor_mode'), 'sponsor_logos' => $event?->getOriginal('sponsor_logos')];

            return;
        }

        // Neither schedule is on a plan with sponsors: cleared, as it always was.
        $mode = $list = null;

        if ($onPlan) {
            $posted = $fields->input('sponsor_mode', 'default');
            $mode = in_array($posted, ['default', 'none', 'custom']) ? $posted : 'default';

            $stored = json_decode($event?->getOriginal('sponsor_logos') ?? '[]', true) ?: [];
            $storedLogos = array_filter(array_column($stored, 'logo'));
            // Switched away from the event's own, every logo goes.
            $sponsors = $mode === 'custom' ? $this->sponsorList($fields, $storedLogos, $files, $pictures) : [];

            array_push($pictures->replaced, ...array_values(array_diff($storedLogos, array_filter(array_column($sponsors, 'logo')))));
            $list = $sponsors ? json_encode(array_values($sponsors)) : null;
        }

        $pictures->columns += ['sponsor_mode' => $mode, 'sponsor_logos' => $list];
    }

    /** The sponsors as the form listed them, the new ones with their logos stored. */
    private function sponsorList(EventFields $fields, array $storedLogos, PendingFiles $files, PreparedPictures $pictures): array
    {
        // Existing sponsors (reordered via drag-and-drop). The browser builds this list, so a logo in
        // it is kept only when this event already holds it.
        $sponsors = SponsorUtils::keepStoredLogos(json_decode($fields->input('existing_event_sponsors', '[]'), true), $storedLogos);

        $newNames = $fields->input('event_sponsor_names', []);
        $newUrls = $fields->input('event_sponsor_urls', []);
        $newTiers = $fields->input('event_sponsor_tiers', []);
        // Where each upload stands in the list on the screen. Without it (the API, a page
        // from before it was sent) the uploads go after the others, as they always did.
        $newPositions = $fields->input('event_sponsor_positions', []);

        $maxSponsors = config('app.max_sponsors');
        $uploaded = [];

        foreach ($fields->file('event_sponsor_logos', []) as $index => $file) {
            if (count($sponsors) + count($uploaded) >= $maxSponsors) {
                break;
            }

            $extension = EventFlyer::pictureExtension($file);
            if ($extension === null) {
                continue;
            }

            $filename = strtolower('sponsor_'.Str::random(32).'.'.$extension);
            if (! $files->add($file, $filename)) {
                throw ValidationException::withMessages(['event_sponsor_logos' => __('messages.an_error_occurred')]);
            }
            $pictures->added[] = $filename;

            $uploaded[] = ['at' => is_array($newPositions) ? ($newPositions[$index] ?? null) : null, 'sponsor' => [
                'name' => $newNames[$index] ?? '',
                'logo' => $filename,
                'url' => ! empty($newUrls[$index]) ? $newUrls[$index] : null,
                'tier' => $newTiers[$index] ?? '',
            ]];
        }

        return array_slice(SponsorUtils::placeUploads($sponsors, $uploaded), 0, $maxSponsors);
    }
}
