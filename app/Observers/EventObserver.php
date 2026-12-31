<?php

namespace App\Observers;

use App\Actions\Promotions\StopBoosts;
use App\Actions\Promotions\StopBoostsInput;
use App\Jobs\GenerateEventImageVariants;
use App\Jobs\TranslateEventSoon;
use App\Models\Event;
use App\Models\EventRole;
use App\Models\GalleryImage;
use App\Models\Role;
use App\Services\Events\EventCalendarSync;
use App\Services\Events\EventTranslations;
use App\Services\Events\Occurrences;
use App\Services\Links\WebAddresses;
use App\Services\Marketing\DiscoveryWalls;
use App\Services\Media\GalleryUtils;
use App\Services\Media\ImageUtils;
use App\Services\Schedules\ScheduleAccess;
use App\Services\Schedules\ScheduleCategories;
use App\Services\Seating\SeatingMapService;
use App\Services\Storage\StoredFiles;
use App\Support\AfterCommit;
use App\Utils\MarkdownUtils;
use App\Utils\TextUtils;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Event's model hooks, moved verbatim from Event::boot() (REFACTOR_PLAN.md rule 5(f), P16), one
 * method per closure, in the order boot() registered them. Registered by #[ObservedBy] on Event,
 * which Eloquent runs as soon as the model has booted, so each listener still registers when the
 * closure did and in the same place relative to any other listener on Event's events.
 * saveQuietly() and withoutEvents() skip these exactly as they skipped the closures.
 */
class EventObserver
{
    /**
     * The saving closure's rules, one step each, called in the order the closure ran them. The
     * order is behaviour where one rule reads what another writes, and each of those is held by
     * a test: a booking is unlisted before the publication stamp reads is_draft
     * (EventHooksCharacterizationTest); the columns are fitted before the federation check reads
     * them, so a change the clamp cancels out re-queues nothing (EventFieldLengthGuardTest); hand
     * translations are held before the HTML is made from description_en and before the resets
     * decide what a changed original does to a translation (EventHooksCharacterizationTest).
     * stampHandTranslations() stays last, as its comment says. The other rules read nothing
     * another writes (EventSavingRulesCharacterizationTest's docblock names them). A new
     * rule goes where its reads and writes put it, says so here, and is tested through a save.
     */
    public function saving(Event $model): void
    {
        $this->keepBookingsUnlisted($model);

        $this->stampPublishedAt($model);

        $this->fitColumns($model);

        $this->keepRegistrationUrlSafe($model);

        $this->requeueForFederation($model);

        // A translation corrected by hand is never written by anybody but the person correcting
        // it: an import or a feed that fills name_en on an existing event leaves it as it is.
        // Ahead of the HTML below, which is made from description_en, and of the blocks further
        // down that decide what a changed original does to a translation.
        (new EventTranslations($model))->holdHandTranslations();

        $this->renderHtml($model);

        $this->cacheCategoryName($model);

        $this->rekeyMovedOneOff($model);

        $this->resetNameTranslations($model);

        $this->resetDescriptionTranslations($model);

        $this->forgetOldFlyerVariants($model);

        $this->resetShortDescriptionTranslations($model);

        // Last, so a correction is dated against the original exactly as it is written.
        $model->stampHandTranslations();
    }

    private function keepBookingsUnlisted(Event $model): void
    {
        // An appointment booking is always unlisted, whatever the writer asked for. It is
        // named after its guest, with their notes as its description, and while the event
        // pages hide it for being a booking (isMembersOnly()), the lists, feeds, search and
        // curator sources hide an event only for being unlisted - and the API could list one
        // like any other event. Unlisted as setVisibilityState() has it, so never a draft or
        // internal either, which would stop its calendar sync and its accept flow (see
        // SaveEvent). First, so everything below sees the state that is written:
        // a listing reverted here is no change for the federation check to act on.
        // BackupImporter::importEvent() saves quietly, so linkAppointmentType() repeats this.
        if ($model->appointment_type_id) {
            $model->setVisibilityState('unlisted');
        }
    }

    private function stampPublishedAt(Event $model): void
    {
        // When this event first became publicly visible.
        //
        // The column has existed since 2024_07_13_184927_setup_database and nothing outside
        // blog posts ever wrote it. SendEventAnnouncements needs it: keying "new since the
        // last announcement" on created_at alone silently skipped every event written as a
        // draft before the watermark and published after it, which is the ordinary
        // write-it-up-now-publish-on-the-day workflow.
        //
        // Stamped on the transition out of draft, once, and never revised - unpublishing and
        // republishing does not make an event new again, and re-stamping would re-announce it.
        // is_draft covers both draft and internal (Event::setVisibilityState sets it for each);
        // is_private is deliberately NOT considered, because an unlisted event IS published,
        // just not listed, and the announcement query filters it out on its own terms.
        //
        // 2026_09_04_000000 backfills created_at onto every already-public row. That is not a
        // publication date we know, but it is exactly what newEventsFor()'s
        // COALESCE(published_at, created_at) already reads for those rows, so it changes no
        // behaviour - and it stops the column being a landmine: without it, a legacy public
        // event toggled to draft and back would satisfy the isDirty() guard below and stamp
        // today, announcing an event that has been on sale for months.
        // saveQuietly() fires no events, so a BackupImporter restore leaves it null and falls
        // into that same COALESCE - which is right, since the restore date is not a
        // publication date either.
        // The transition, not the state. Without the isDirty() half this is a state test on a
        // column nothing has ever written, so the FIRST save of any kind - an RSVP through
        // updateRsvpSold(), an inbound calendar sync, a typo fix - stamps a years-old event as
        // published today and SendEventAnnouncements mails it out as new. saving() also runs
        // before Eloquent's dirty check and the assignment itself dirties the model, so that
        // fires even on a save that would otherwise have been a no-op.
        if (! $model->is_draft && ! $model->published_at && (! $model->exists || $model->isDirty('is_draft'))) {
            $model->published_at = now();
        }
    }

    private function fitColumns(Event $model): void
    {
        // MUST come before the federation check below, which reads isDirty(FEDERATION_FIELDS)
        // and event_url and event_password are both in that list. Clamping can cancel a change
        // out - an over-long event_url that cuts back to the value already stored - and a
        // federation check run first would have nulled federated_at and re-published an event
        // that did not actually change. Deciding on the values that will really be written is
        // what keeps that check honest.
        //
        // agenda_ai_prompt is the one multi-line field of the five, so it is the only one CRLF
        // can reach: its textarea caps typing at maxlength="500", but a form serializes a line
        // break as CRLF, so a 500-character prompt with six of them arrives as 506 and 1406s a
        // save that never touched the field - it rides along in a hidden input, so the user was
        // editing tickets. Normalizing is what makes the value fit and stores exactly what was
        // typed; the clamp below is only the last resort.
        //
        // Deliberately NOT applied to the other four: event_password is stored in plaintext and
        // checked with hash_equals() against a raw, un-normalized request value, so rewriting
        // the stored side alone would make a password containing a CR unmatchable.
        if (! $model->exists || $model->isDirty('agenda_ai_prompt')) {
            $model->agenda_ai_prompt = TextUtils::normalizeNewlines($model->agenda_ai_prompt);
        }

        // Guarded on dirty, like the roles.website clamp this mirrors: the column can only
        // overflow on a fresh assignment, and re-clamping an untouched legacy value would
        // rewrite stored data during an unrelated save. clamp() is identity below the ceiling,
        // so an in-range password or coupon code is returned byte-for-byte. saveQuietly() fires
        // no events and so skips all of this - see BackupImporter::cleanRestoredEvent().
        foreach (Event::CLAMPED_COLUMNS as $column => $width) {
            if ($model->exists && ! $model->isDirty($column)) {
                continue;
            }
            $model->{$column} = TextUtils::clamp($model->{$column}, $width);
        }
    }

    private function keepRegistrationUrlSafe(Event $model): void
    {
        // registration_url is an href on the event page and a window.open() target in the
        // calendar, and nothing validates it on the web form, guest import, the AI import,
        // WhatsApp or the curator scraper - so a stored javascript: value ran on the page for
        // any visitor who clicked it. It is stored the way registrationHref() reads it: an
        // http(s) link, a scheme-less one given https://, or null. Guarded on dirty like the
        // clamp above, so an untouched legacy value is never rewritten by an unrelated save;
        // registrationHref() covers that row, and a saveQuietly() restore, where it renders.
        if (! $model->exists || $model->isDirty('registration_url')) {
            $model->registration_url = WebAddresses::safeHref($model->registration_url);
        }
    }

    private function requeueForFederation(Event $model): void
    {
        // Re-queue for federation when something a federated listing actually shows
        // changes. Hooked here rather than in SaveEvent because that is
        // not the only write path - inbound Google and Microsoft calendar sync call
        // $event->save() directly, and those edits must re-publish too.
        //
        // Scoped to FEDERATION_FIELDS on purpose: rsvp_sold is rewritten on every
        // RSVP, and translation_attempts / last_translated_at / attendees_notified_at
        // / ical_sequence all churn without changing the listing. Invalidating on any
        // save would turn an hourly sync into a continuous one.
        if ($model->exists && ! $model->isDirty('federated_at') && $model->isDirty(Event::FEDERATION_FIELDS)) {
            $model->federated_at = null;
            // Also clear the "network refused this" marker: the usual reason is a
            // missing flyer or a name that tripped the junk filter, so an edit is
            // exactly the signal that it is worth trying again.
            $model->federated_skipped_at = null;
        }
    }

    private function renderHtml(Event $model): void
    {
        $model->description_html = MarkdownUtils::convertToHtml($model->description);
        $model->description_html_en = MarkdownUtils::convertToHtml($model->description_en);
        $model->ticket_notes_html = MarkdownUtils::convertToHtml($model->ticket_notes);
        $model->payment_instructions_html = MarkdownUtils::convertToHtml($model->payment_instructions);
    }

    private function cacheCategoryName(Event $model): void
    {
        // Cache category_name whenever category_id changes (and creator_role_id is known).
        if ($model->isDirty('category_id') && $model->creator_role_id) {
            $creator = $model->relationLoaded('creatorRole') ? $model->creatorRole : Role::find($model->creator_role_id);
            $model->category_name = ($creator && $model->category_id)
                ? (new ScheduleCategories($creator))->getCategoryName((int) $model->category_id)
                : null;
        }
    }

    private function rekeyMovedOneOff(Event $model): void
    {
        // A one-off that STAYS a one-off. A series made a one-off in the same save (the form and
        // the API null days_of_week) is left alone: its sales were bought for many dates, and
        // moving every one of them onto the new day folded every past night's buyers into it,
        // and app:send-ticket-reminders then told them all that "it is tomorrow". Its sales keep
        // the dates they were bought for, which the reminders and the ticket page already
        // expect (Event::matchesDate() turns a date the event no longer has away).
        if ($model->isDirty('starts_at') && ! $model->days_of_week && ! $model->getOriginal('days_of_week')) {
            $model->load(['tickets', 'addons', 'sales']);

            // The occurrence moved, so re-key everything that hangs off its date. That key is
            // the VENUE's calendar date (what checkout stores and the scanner reads back), not
            // the UTC one - they differ for any evening event west of UTC.
            $newDate = $model->saleEventDateFromStartsAt();

            // The seat map is keyed on that same date, so it has to move too. This lives HERE
            // rather than only in SaveEvent because inbound Google, Microsoft and CalDAV sync
            // all write starts_at straight onto the model - so the sales below followed the
            // event to the new night while the map stayed on the old one, materialize() built
            // a fresh all-available map, and the buyer's ticket still named a seat that was
            // back on sale. Two people, one seat.
            $oldSeatingDate = $model->seating_plan_id
                ? (new Occurrences($model))->saleEventDateFor($model->getOriginal('starts_at'))
                : null;

            if ($newDate) {
                DB::transaction(function () use ($model, $newDate) {
                    $allTickets = $model->tickets->merge($model->addons);
                    $allTickets->each(function ($ticket) use ($newDate) {
                        // A pass's inventory lives in a single 'pass' bucket (Ticket::soldKey),
                        // never under a date. Re-keying it to a date zeroes every pass sold.
                        if ($ticket->is_pass) {
                            return;
                        }

                        if ($ticket->sold) {
                            $sold = json_decode($ticket->sold, true);
                            if ($sold) {
                                // All of them: every sale below is moved, whichever date it was for.
                                $ticket->sold = json_encode([$newDate => array_sum($sold)]);
                                $ticket->save();
                            }
                        }
                    });

                    // Registrations are counted on the event itself. Left under the old date the new one
                    // began at none, and a full event took its whole limit again. As stored, not as the
                    // copy being saved holds it: somebody may have registered since it was read.
                    $registered = json_decode((string) Event::whereKey($model->id)->value('rsvp_sold'), true);
                    if (is_array($registered) && $registered) {
                        $model->rsvp_sold = json_encode([$newDate => array_sum($registered)]);
                    }

                    $model->sales->each(function ($sale) use ($newDate) {
                        // A reminder already sent named the old day or time, so the holder is
                        // reminded again with the new one (app:send-ticket-reminders): a show
                        // moved from 8 PM to 10 AM must not leave "tomorrow at 8:00 PM" standing.
                        if ($sale->reminder_sent_at) {
                            $sale->reminder_sent_at = null;
                        }
                        $sale->event_date = $newDate;
                        $sale->save();
                    });
                });

                if ($oldSeatingDate && $oldSeatingDate !== $newDate) {
                    app(SeatingMapService::class)
                        ->rekeyOccurrence($model, $oldSeatingDate, $newDate);
                }
            }
        }
    }

    private function resetNameTranslations(Event $model): void
    {
        if ($model->isDirty('name') && $model->exists) {
            if (! $model->isDirty('name_en') && ! (new EventTranslations($model))->keepsHandTranslation('name')) {
                $model->name_en = null;
            }
            $model->translation_attempts = 0;

            $eventRoles = EventRole::where('event_id', $model->id)->get();
            foreach ($eventRoles as $eventRole) {
                $eventRole->name_translated = null;
                $eventRole->translation_attempts = 0;
                $eventRole->save();
            }
        }
    }

    private function resetDescriptionTranslations(Event $model): void
    {
        if ($model->isDirty('description') && $model->exists) {
            if (! $model->isDirty('description_en') && ! (new EventTranslations($model))->keepsHandTranslation('description')) {
                $model->description_en = null;
                $model->description_html_en = null;
            }
            $model->translation_attempts = 0;

            $eventRoles = EventRole::where('event_id', $model->id)->get();
            foreach ($eventRoles as $eventRole) {
                $eventRole->description_translated = null;
                $eventRole->description_html_translated = null;
                $eventRole->translation_attempts = 0;
                $eventRole->save();
            }
        }
    }

    private function forgetOldFlyerVariants(Event $model): void
    {
        // A new flyer invalidates every derivative of the old one. Cleared here rather
        // than in the job so the wall falls straight back to the (correct) original in the
        // up-to-a-minute window before the queue rebuilds the thumbnail, instead of showing
        // the previous flyer's WebP under the new event image.
        if ($model->exists && $model->isDirty('flyer_image_url')) {
            // And delete the files, not just the record of them: a derivative's NAME is
            // derived from the original's, so once this row stops holding that filename
            // nothing can ever address them again. getRawOriginal(), because
            // getOriginal() runs the flyer accessor and would hand back a URL.
            // Safe for the clone path, which copies the bytes to a NEW filename and so has
            // derivatives of its own.
            $previousFlyer = $model->getRawOriginal('flyer_image_url');
            if (is_string($previousFlyer) && $previousFlyer !== '') {
                AfterCommit::run(static fn () => ImageUtils::deleteStoredVariants($previousFlyer));
            }

            $model->image_variants = null;
        }
    }

    private function resetShortDescriptionTranslations(Event $model): void
    {
        if ($model->isDirty('short_description') && $model->exists) {
            if (! $model->isDirty('short_description_en') && ! (new EventTranslations($model))->keepsHandTranslation('short_description')) {
                $model->short_description_en = null;
            }
            $model->translation_attempts = 0;

            $eventRoles = EventRole::where('event_id', $model->id)->get();
            foreach ($eventRoles as $eventRole) {
                $eventRole->short_description_translated = null;
                $eventRole->translation_attempts = 0;
                $eventRole->save();
            }
        }
    }

    // Every flyer write path in the app ends in an Eloquent save(), so hooking the model
    // covers the web upload, the API, guest submit, guest import, the AI flyer, Eventbrite,
    // WhatsApp, the curator import and clone in one place. The exception is
    // BackupImages::importEventImages(), which uses saveQuietly() by design - restored rows
    // are picked up by `php artisan images:backfill-variants`.
    public function created(Event $model): void
    {
        self::queueImageVariants($model);
    }

    public function updated(Event $model): void
    {
        // performInsert() never calls syncChanges(), so wasChanged() is meaningless on a
        // fresh insert - which is why the create case above is a separate hook rather than
        // one shared `saved` listener.
        if ($model->wasChanged('flyer_image_url')) {
            self::queueImageVariants($model);
        }
    }

    public function saved(Event $model): void
    {
        self::queueTranslationSoon($model);

        // wasRecentlyCreated for the same reason as above: an insert never syncs changes, so
        // wasChanged() is blind to it - and a brand new event is exactly the thing most
        // likely to belong on the wall.
        if (($model->wasRecentlyCreated || $model->wasChanged(Event::WALL_CACHE_FIELDS)) && ! self::wasAndIsOffTheWalls($model)) {
            AfterCommit::run(static fn () => DiscoveryWalls::outdate());
        }
    }

    /**
     * Private before this save and after it, or a draft, or cancelled: bookings, a synced calendar's
     * own entries, an event nobody has published yet. No wall held it and none will.
     */
    private static function wasAndIsOffTheWalls(Event $model): bool
    {
        foreach (['is_private', 'is_draft', 'is_cancelled'] as $off) {
            if ($model->{$off} && ! $model->wasChanged($off)) {
                return true;
            }
        }

        return false;
    }

    public function deleted(Event $model): void
    {
        // Nothing can address this row's derivatives once it is gone, so they would sit on
        // object storage forever.
        $raw = $model->getAttributes()['flyer_image_url'] ?? null;
        if (is_string($raw) && $raw !== '') {
            AfterCommit::run(static fn () => ImageUtils::deleteStoredVariants($raw));
        }

        if (! self::wasAndIsOffTheWalls($model)) {
            AfterCommit::run(static fn () => DiscoveryWalls::outdate());
        }
    }

    /**
     * The files of a deleted event wait for the commit when it is deleted inside a transaction
     * (AfterCommit). Its boosts and its copies in other calendars cannot: which campaigns and which
     * calendar entries they are is read from rows that go with the event's own (calendar_syncs
     * cascades), so nothing may delete an event inside a transaction that can still be rolled back
     * for a reason of its own.
     */
    public function deleting(Event $event): void
    {
        // Before the row goes: gallery_images.event_id cascades in the database, which would
        // leave every photo's file on the disk. Drafts too - an unsaved upload aimed at this
        // event has nowhere left to be committed to.
        GalleryUtils::purge(GalleryImage::where('event_id', $event->id));

        // Cancel active boost campaigns on Meta and issue refunds, and settle a finished one
        // while its event is still here to say whose it was.
        app(StopBoosts::class)->handle(new StopBoostsInput(
            $event->boostCampaigns(),
            'Failed to cancel boost campaign during event deletion',
            ['event_id' => $event->id],
            settlesCompleted: true,
        ));

        // Eager load roles with events count and user relationship
        $event->load(['roles' => function ($query) {
            $query->withCount('events')->with('user');
        }]);

        foreach ($event->roles as $role) {
            if (($role->isTalent() || $role->isVenue()) && ! (new ScheduleAccess($role))->isRegistered()) {
                // A placeholder goes with its only event; a schedule with anybody on its team
                // stays. No email and no phone does not say which it is: until 2026-12-28 that
                // was the whole test, and an owned schedule was deleted with its last event.
                if ($role->events_count == 1 && ! $role->members()->exists()) {
                    $role->delete();
                }
            }
        }

        if ($event->registration_url) {
            DB::table('parsed_event_urls')
                ->where('url', $event->registration_url)
                ->delete();
        }

        // Clean up event sponsor logo files
        if ($event->sponsor_logos) {
            $sponsors = json_decode($event->sponsor_logos, true) ?: [];
            AfterCommit::run(static function () use ($sponsors) {
                foreach ($sponsors as $sponsor) {
                    StoredFiles::delete($sponsor['logo'] ?? null);
                }
            });
        }

        // Sync deletion to Google Calendar and CalDAV for all roles that have sync enabled.
        // Skipped when the delete was itself triggered by an inbound calendar sync (the remote
        // event is already gone) to avoid an echo-delete loop.
        if (! $event->skipOutboundCalendarSync) {
            (new EventCalendarSync($event))->dispatchCalendarSync('delete');
        }
    }

    /**
     * Queue the resized WebP derivative of this event's flyer, if it has one worth resizing.
     *
     * afterCommit() because inbound calendar sync and the seat-map rekey both save events inside
     * a transaction, and on the `sync` queue (the selfhost default) the job would otherwise run
     * S3 reads and writes inside that open transaction - the exact shape that has produced a live
     * deadlock in this codebase before.
     */
    private static function queueImageVariants(Event $model): void
    {
        $raw = $model->getAttributes()['flyer_image_url'] ?? null;

        // demo_ flyers ship in the repo as small WebPs already; a legacy http value is not ours
        // to resize.
        if (! $raw || str_starts_with($raw, 'demo_') || str_starts_with($raw, 'http')) {
            return;
        }

        GenerateEventImageVariants::dispatch($model->id, $raw)->afterCommit();
    }

    /**
     * Saved hook: a new event, or an original that changed, with something left untranslated is
     * handed to TranslateEventSoon. Only the originals count, so the translation command's own
     * saves (which write the `_en` columns) never queue another round.
     */
    private static function queueTranslationSoon(Event $model): void
    {
        if (! EventTranslations::translatesSoon()
            || (! $model->wasRecentlyCreated && ! $model->wasChanged(Event::HAND_TRANSLATABLE_FIELDS))) {
            return;
        }

        foreach (Event::HAND_TRANSLATABLE_FIELDS as $field) {
            if (trim((string) $model->{$field}) !== '' && $model->{$field.'_en'} === null) {
                TranslateEventSoon::dispatch($model->id)->afterCommit();

                return;
            }
        }
    }
}
