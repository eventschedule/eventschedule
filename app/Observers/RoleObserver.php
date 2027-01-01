<?php

namespace App\Observers;

use App\Actions\Promotions\StopBoosts;
use App\Actions\Promotions\StopBoostsInput;
use App\Jobs\GenerateRoleImageVariants;
use App\Jobs\RegenerateRoleTranslations;
use App\Models\Event;
use App\Models\EventRole;
use App\Models\GalleryImage;
use App\Models\Role;
use App\Models\Setting;
use App\Services\Links\WebAddresses;
use App\Services\Marketing\DiscoveryWalls;
use App\Services\Media\GalleryUtils;
use App\Services\Media\ImageUtils;
use App\Services\Participants\ParticipantFiles;
use App\Services\Schedules\NameMatch;
use App\Services\Schedules\ScheduleAddress;
use App\Services\VendorMaps\VendorMapImages;
use App\Services\Venues\GeocodingService;
use App\Support\AfterCommit;
use App\Utils\CountryUtils;
use App\Utils\CssUtils;
use App\Utils\MarkdownUtils;
use App\Utils\PhoneUtils;
use App\Utils\TextUtils;

/**
 * Role's model hooks, moved verbatim from Role::boot() (REFACTOR_PLAN.md rule 5(f), P16), one
 * method per closure. boot() registered three `saving` closures; saving() calls their three
 * bodies, each a private method of its own, in the order boot() registered them, so the third
 * one's early return for a schedule being created still ends that body only.
 * RoleSavingHooksCharacterizationTest holds that all three run on a create and on an update,
 * which is what a body folded into another or dropped would break. Registered by
 * #[ObservedBy] on Role, which Eloquent runs as soon as the model has booted, so each listener
 * still registers when the closures did and in the same place relative to any other listener on
 * Role's events. saveQuietly() and withoutEvents() skip these exactly as they skipped the closures.
 */
class RoleObserver
{
    /**
     * The three bodies are independent: none reads a column another writes, so their order is
     * free. A fourth that does depend on another must say so here and be tested through what a
     * save does.
     */
    public function saving(Role $model): void
    {
        $this->normalizeAndGeocode($model);
        $this->keepFederationOffTheNetwork($model);
        $this->forgetReplacedImageVariants($model);
    }

    private function normalizeAndGeocode(Role $model): void
    {
        if ($model->email) {
            $model->email = strtolower($model->email);
        }
        if ($model->phone) {
            $model->phone = PhoneUtils::normalize($model->phone);
        }
        self::normalizeCountry($model);

        // roles.website is a varchar(255) under a strict connection, so an over-long value is
        // a QueryException (MySQL 1406), not a truncation - pasting a 390-character Facebook
        // link shim into the venue Website field used to 500 the event create form and cost
        // the user the whole event. Unwrapping the shim is what makes the value fit, and it
        // stores the site the paste actually stood for; the clamp is the last resort.
        //
        // Guarded on dirty, like the *_normalized block below: the column can only overflow on
        // a fresh assignment, and re-cleaning an untouched legacy value would rewrite stored
        // data during an unrelated save. saveQuietly() fires no events and so skips this
        // entirely - see BackupImporter::cleanRestoredRole(), which re-applies it by hand.
        if (! $model->exists || $model->isDirty('website')) {
            $model->website = TextUtils::clamp(WebAddresses::normalizeWebsiteUrl($model->website), 255);
        }

        // roles.agenda_ai_prompt is the same shape as the events column: a varchar(500) fed by
        // a textarea capped at maxlength="500", which a form submits with CRLF line breaks, so
        // a full-length prompt arrives over the ceiling. Normalizing stores exactly what was
        // typed; the clamp is the last resort. saveQuietly() skips this - see
        // BackupImporter::cleanRestoredRole().
        if (! $model->exists || $model->isDirty('agenda_ai_prompt')) {
            $model->agenda_ai_prompt = TextUtils::clamp(
                TextUtils::normalizeNewlines($model->agenda_ai_prompt), 500
            );
        }

        // Every schedule has a name: one made without (a venue given only by its address) is
        // named after the address. Only on a create or a change of the name, so a row that did
        // not load the column is never renamed by an unrelated save.
        if ((! $model->exists || $model->isDirty('name')) && trim((string) $model->name) === '') {
            $model->fillNameFromAddress();
        } elseif ($model->exists && $model->type === 'venue' && ! $model->isDirty('name') && $model->isDirty(['address1', 'city'])
            && self::columnsLoaded($model, ['type', 'name', 'name_en', 'address1', 'address1_en', 'city'])
            && ! (clone $model)->setRawAttributes($model->getRawOriginal())->hasOwnName()) {
            // A venue that is only an address keeps saying its address when the address is corrected.
            // Its name_en translates the OLD address (and is taken as the name by fillNameFromAddress()),
            // so it goes, and is made again from address1_en when that is not stale.
            $model->name_en = null;
            $model->name = null;
            $model->fillNameFromAddress();
        }

        // Recompute the *_normalized columns used by the venue dedup lookup
        // whenever the source field changes (or on initial create).
        foreach (['name', 'name_en', 'city', 'address1', 'address1_en'] as $source) {
            if (! $model->exists || $model->isDirty($source)) {
                $normalized = NameMatch::normalizeForMatch($model->{$source});
                $model->{$source.'_normalized'} = $normalized === '' ? null : $normalized;
            }
        }

        // Rendered on every save, not only when the source is dirty, so a row heals after the
        // renderer changes - but only from a source this instance actually carries. On a
        // narrowed select the source reads null, convertToHtml(null) is null, and assigning
        // that marks the column dirty: the save used to replace the stored HTML with nothing
        // and the guest page lost its description.
        foreach ([
            'description' => 'description_html',
            'description_en' => 'description_html_en',
            'banner_message' => 'banner_message_html',
            'banner_message_en' => 'banner_message_html_en',
        ] as $source => $rendered) {
            if (self::columnsLoaded($model, [$source])) {
                $model->{$rendered} = MarkdownUtils::convertToHtml($model->{$source});
            }
        }

        if (isset($model->custom_css)) {
            $model->custom_css = CssUtils::sanitizeCss($model->custom_css);
        }

        if ($model->accent_color == '#ffffff') {
            $model->accent_color = '#000000';
        }

        // Store the default panel as null rather than an empty string. Read raw: the accessor
        // already reads '' as null, which would hide the '' this is here to clear.
        if (($model->getAttributes()['sponsor_background_color'] ?? null) === '') {
            $model->sponsor_background_color = null;
        }

        $this->geocode($model);
    }

    /**
     * The schedule's address geocoded through GeocodingService, the last of normalizeAndGeocode(): it
     * reads the address the steps before it have normalised.
     */
    private function geocode(Role $model): void
    {
        $address = self::addressOf($model);

        if ($address === '' && $model->geo_address) {
            $model->geo_address = null;
            $model->geo_lat = null;
            $model->geo_lon = null;
            $model->formatted_address = null;
            $model->google_place_id = null;

            self::forgetMapImages($model);
        }

        if ($address && self::asksGoogle($model, $address)) {
            $geocode = GeocodingService::lookup($address);

            if (GeocodingService::isResolved($geocode) || GeocodingService::isDefinitiveMiss($geocode)) {
                // All five together, on a miss as well: coordinates left over from the
                // previous address would otherwise be published as this one's - on the
                // map, in the JSON-LD, on a wallet pass and in an ad's geo-targeting.
                $model->geo_address = self::geocodeWatermark($address);
                $model->geo_lat = $geocode['lat']; // @phpstan-ignore assign.propertyType (a decimal column, which takes a float)
                $model->geo_lon = $geocode['lng']; // @phpstan-ignore assign.propertyType (a decimal column, which takes a float)
                // Both are varchar(255) on a strict connection. A formatted address can
                // be clamped; a place ID cannot - Google sets no maximum length on one,
                // and a truncated ID is an invalid one - so an over-long ID is dropped
                // and the guest map falls back to the address.
                $model->formatted_address = TextUtils::clamp($geocode['formatted_address'], 255);
                $model->google_place_id = mb_strlen((string) $geocode['place_id']) <= 255
                    ? $geocode['place_id']
                    : null;

                if ($model->isDirty(['geo_lat', 'geo_lon'])) {
                    self::forgetMapImages($model);
                }
            }
            // Anything else is a failure of the request, not a verdict on the address, so
            // the row is left as it was and the next save asks again (GeocodingService
            // holds the failure for a few minutes, which is what bounds that).
        }
    }

    /**
     * Ask Google now about the address this schedule is about to be saved with, for a save that runs
     * inside a transaction: the hook above then has its answer, and does not hold the row locked for
     * as long as Google takes (up to ten seconds).
     */
    public static function geocodeAhead(Role $model): void
    {
        $model = clone $model;
        self::normalizeCountry($model);
        $address = self::addressOf($model);

        if ($address && self::asksGoogle($model, $address)) {
            GeocodingService::lookupAhead($address);
        }
    }

    private static function normalizeCountry(Role $model): void
    {
        if ($model->country_code) {
            // Normalize to lowercase ISO 3166-1 alpha-2 (e.g. "ISR" -> "il"). The country
            // picker (intl-tel-input) only accepts alpha-2, so alpha-3 values throw.
            $model->country_code = CountryUtils::normalizeCountryCode($model->country_code);
        }
    }

    /** The composed address, '' for a schedule with none, or null for one this instance cannot see whole. */
    private static function addressOf(Role $model): ?string
    {
        // geo_address is the address the stored geocode belongs to: the one Google last
        // resolved, or the one it last said it could not find. Recording the misses is what
        // makes this converge. It used to be written only on a hit, so a schedule whose
        // address Google cannot resolve was sent back to the (billed) Geocoding API on every
        // save for ever - and `saving` fires before Eloquent's dirty check, so a sync cursor
        // or a no-op save paid for it too.
        //
        // Skipped on a narrowed hydrate: with the address columns absent the composed address
        // reads as empty (which would wipe the stored geocode) or as partial (which would
        // geocode the wrong place and store it), and with geo_lat absent a resolved schedule
        // reads as one Google could not place (which would ask again on every save).
        return self::columnsLoaded($model, [...Role::ADDRESS_PARTS, 'country_code', 'geo_address', 'geo_lat'])
            ? (new ScheduleAddress($model))->fullAddressRaw()
            : null;
    }

    private static function asksGoogle(Role $model, string $address): bool
    {
        // Asked when the address is not the one the stored result belongs to - and again
        // for one Google could not place, so that an address it learns later resolves
        // without anyone having to retype it. GeocodingService answers that second kind
        // from its cache for 30 days, so it costs one request a month per address, not
        // one per save.
        return config('services.google.backend')
            && (self::geocodeWatermark($address) !== $model->geo_address || blank($model->geo_lat));
    }

    // When the translation TARGET changes, every stored `_en` value is now in the wrong
    // language. Clear them (and reset attempts) so the cron regenerates in the new target;
    // sub-schedule names are re-translated inline by the job since the cron skips groups.
    private function keepFederationOffTheNetwork(Role $model): void
    {
        // The per-schedule federation toggle is only rendered once the operator
        // has switched the network on for the whole install. Re-assert that here
        // rather than in the controller: RoleController fills from the request in
        // three separate places, and a hand-crafted POST would otherwise let a
        // customer opt into a network their operator never joined.
        if ($model->isDirty('federation_enabled')
            && (config('app.is_nexus') || ! Setting::get('federation_enabled'))) {
            // Falls back to null, not to a decision. getOriginal() only returns
            // null for a schedule being created, and a schedule created while the
            // install is not on a network has not opted into anything - writing
            // true here would quietly enrol it the day the operator joins one.
            $model->federation_enabled = $model->getOriginal('federation_enabled');
        }
    }

    // The WebP derivatives of every uploaded image (imageVariantSlots()), mirroring Event's
    // flyer hooks. The profile photo is also the card image of every event without a flyer,
    // including on the homepage wall; the background is the schedule page's LCP image.
    private function forgetReplacedImageVariants(Role $model): void
    {
        // A new image invalidates every derivative of the old one. Cleared here rather than in
        // the job so pages fall straight back to the (correct) original until the queue
        // rebuilds, and the files deleted because their names derive from the old filename -
        // once this row stops holding it nothing can address them. getRawOriginal(), because
        // getOriginal() runs the accessor and would hand back a URL. deleteStoredVariants()
        // never throws, so this cannot fail the save; and inside a transaction they stay until
        // it commits, because a rollback leaves the row holding the old picture.
        if (! $model->exists) {
            return;
        }

        foreach ($model->imageVariantSlots() as [$source, $column]) {
            if (! $model->isDirty($source)) {
                continue;
            }

            $previous = $model->getRawOriginal($source);
            if (is_string($previous) && $previous !== '') {
                AfterCommit::run(static fn () => ImageUtils::deleteStoredVariants($previous));
            }

            $model->{$column} = null;
        }
    }

    public function deleting(Role $model): void
    {
        // Gallery rows cascade in the database, which leaves their files behind: the
        // schedule's own gallery, drafts uploaded through it, and the galleries of the events
        // it created (events.creator_role_id cascades too, without Event's hooks).
        GalleryUtils::purge(GalleryImage::query()->where(function ($query) use ($model) {
            $query->where('role_id', $model->id)
                ->orWhereIn('event_id', Event::where('creator_role_id', $model->id)->select('id'));
        }));

        // The vendor map's files, which its cascading rows would leave behind (some on the
        // public store). A file that cannot be deleted must not stop the deletion.
        try {
            VendorMapImages::forgetSchedules([$model->id]);
        } catch (\Throwable $e) {
            report($e);
        }

        // The files and photos of its booking details, private, which the cascade on
        // participant_bookings would leave on the disk (the hourly demo reset comes this way).
        try {
            ParticipantFiles::forgetSchedules([$model->id]);
        } catch (\Throwable $e) {
            report($e);
        }

        // Cancel active boost campaigns on Meta and issue refunds, and settle a finished one
        // while its schedule is still here to say whose it was.
        app(StopBoosts::class)->handle(new StopBoostsInput(
            $model->boostCampaigns(),
            'Failed to cancel boost campaign during role deletion',
            ['role_id' => $model->id],
            settlesCompleted: true,
        ));
    }

    public function updating(Role $model): void
    {
        if ($model->isDirty('email') && config('app.hosted')) {
            $model->email_verified_at = null;

            // Only when there is somewhere to send it. VerifyEmail::toMail() returns a
            // Mailable that does to($notifiable->getEmailForVerification()), and a Mailable
            // bypasses MailChannel's null-route guard - so a cleared address reaches
            // Symfony as a message with no To and throws "An email must have a To, Cc, or
            // Bcc header" from INSIDE this hook, before the UPDATE runs. The whole save is
            // lost, not just the mail. Reachable from /admin/schedules, where an operator may
            // legitimately blank a junk schedule's address (the owner-facing form requires it).
            if ($model->email) {
                AfterCommit::run(static fn () => $model->sendEmailVerificationNotification());
            }
        }

        // A new number is unverified on hosted, unless this same save verified it (the schedule
        // form does, for the member's own verified number): until 2026-11-30 that mark was
        // cleared here, so only the save after the one that typed the number in kept it.
        if ($model->isDirty('phone') && ! ($model->phone && $model->isDirty('phone_verified_at') && $model->phone_verified_at)) {
            if (config('app.hosted') || ! $model->phone) {
                $model->phone_verified_at = null;
            }
        }

        if ($model->isDirty(['name', 'short_description', 'description', 'address1', 'address2', 'city', 'state', 'request_terms', 'banner_message'])) {
            $model->translation_attempts = 0;
        }

        if ($model->isDirty('name') && ! $model->isDirty('name_en')) {
            $model->name_en = null;
        }

        if ($model->isDirty('description') && ! $model->isDirty('description_en')) {
            $model->description_en = null;
            $model->description_html_en = null;
        }

        if ($model->isDirty('short_description') && ! $model->isDirty('short_description_en')) {
            $model->short_description_en = null;
        }

        if ($model->isDirty('address1') && ! $model->isDirty('address1_en')) {
            $model->address1_en = null;
        }

        if ($model->isDirty('address2') && ! $model->isDirty('address2_en')) {
            $model->address2_en = null;
        }

        if ($model->isDirty('city') && ! $model->isDirty('city_en')) {
            $model->city_en = null;
        }

        if ($model->isDirty('state') && ! $model->isDirty('state_en')) {
            $model->state_en = null;
        }

        if ($model->isDirty('request_terms') && ! $model->isDirty('request_terms_en')) {
            $model->request_terms_en = null;
        }

        if ($model->isDirty('banner_message') && ! $model->isDirty('banner_message_en')) {
            $model->banner_message_en = null;
            $model->banner_message_html_en = null;
        }
    }

    /**
     * A schedule nobody was asked about (a venue typed into the event form, a performer, a venue out
     * of a calendar) starts on its time zone's own clock: the column's default is 12 hours, and its
     * page read "8 PM" beside the "20:00" of the schedule that made it.
     */
    public function creating(Role $model): void
    {
        if ($model->getAttribute('use_24_hour_time') === null) {
            $model->setAttribute('use_24_hour_time', uses_24_hour_time(null, $model));
        }
    }

    public function created(Role $model): void
    {
        foreach (array_keys($model->imageVariantSlots()) as $slot) {
            self::queueImageVariants($model, $slot);
        }
    }

    public function updated(Role $model): void
    {
        // created() is separate because an insert never syncs changes, so wasChanged() is
        // blind to it. One job per slot: a save that replaces the header and the background
        // queues two, which write two different columns.
        foreach ($model->imageVariantSlots() as $slot => [$source]) {
            if ($model->wasChanged($source)) {
                self::queueImageVariants($model, $slot);
            }
        }

        if ($model->wasChanged('profile_image_url')) {
            // An event with no flyer stands on a wall for this photo, so whether it may has
            // changed. The header and the background are not on the wall.
            AfterCommit::run(static fn () => DiscoveryWalls::outdate());
        }

        if ($model->wasChanged('translation_language_code') || self::startedOrStoppedTranslating($model)) {
            AfterCommit::run(static fn () => RegenerateRoleTranslations::dispatch($model));
        }

        if ($model->wasChanged('language_code')) {
            // A curator shows the events it lists from other schedules in its OWN language, from
            // the copies the translation run keeps on its links to them (event_role `_translated`).
            // Those copies are in the language the curator HAD: a curator left on English while
            // writing Romanian, switched to Romanian, still showed a Romanian venue's event in
            // English, because Event::textInLanguage() serves a non-empty copy to a curator
            // reading its own language and the run only fills copies that are missing. Cleared
            // here, the next run translates them again, or parks them empty when the event is
            // already in the new language. One update, no model events.
            EventRole::where('role_id', $model->id)->update([
                'name_translated' => null,
                'short_description_translated' => null,
                'description_translated' => null,
                'description_html_translated' => null,
                'translation_attempts' => 0,
            ]);
        }

        // A federated listing carries this schedule's name and its flattened venue
        // address, and its backlink is built from the subdomain - none of which
        // touch the event row, so nothing else would re-queue them. Without this,
        // renaming a venue leaves every federated listing for it stale, and changing
        // a subdomain leaves the network holding links that no longer resolve.
        // Explicit Event query rather than $model->events()->update(), which would
        // update through the belongsToMany join and can hit ambiguous columns.
        // A query-builder update fires no model events, so this cannot recurse.
        // Skipped for a soft-deleted schedule: an admin releasing a squatted subdomain
        // renames the row, and subdomain is a FEDERATION_FIELD, so without this every event
        // of a schedule we just took down gets re-queued for a federation push.
        // federatableQuery() filters is_deleted, so those pushes would be dropped anyway -
        // this is churn, not a leak - but re-queueing a deleted schedule is still wrong.
        if ($model->wasChanged(Role::FEDERATION_FIELDS) && ! $model->is_deleted) {
            // Read first, so that a schedule with nothing on the network (most installs) locks none
            // of its events: an UPDATE locks every row it looks at, and a sale locks an event and
            // then this schedule.
            $federated = Event::whereIn('id', $model->events()->pluck('events.id'))
                ->where(function ($q) {
                    $q->whereNotNull('federated_at')->orWhereNotNull('federated_skipped_at');
                })
                ->pluck('id');

            if ($federated->isNotEmpty()) {
                Event::whereIn('id', $federated)->update(['federated_at' => null, 'federated_skipped_at' => null]);
            }
        }
    }

    public function deleted(Role $model): void
    {
        // Nothing can address this row's derivatives once it is gone. The controller deletes
        // the originals itself; the derivatives are ours.
        foreach (array_keys($model->imageVariantSlots()) as $slot) {
            $raw = $model->imageVariantSource($slot);
            if ($raw !== null) {
                ImageUtils::deleteStoredVariants($raw);
            }
        }
    }

    /**
     * Whether a change of a venue's or talent's own language turned its translating on or off (a
     * target that is not its own language, EventTranslations::translatesItself()). That decides
     * whether it, or another schedule, sets the target of its events, so their stored translations
     * may now be in the wrong language. A curator's say does not depend on it.
     */
    private static function startedOrStoppedTranslating(Role $model): bool
    {
        if (! $model->wasChanged('language_code') || $model->isCurator()) {
            return false;
        }

        $translates = fn ($language, $target) => $target && $target !== $language;

        return $translates($model->getOriginal('language_code'), $model->getOriginal('translation_language_code'))
            !== $translates($model->language_code, $model->translation_language_code);
    }

    /**
     * Whether this instance actually carries the given columns, as opposed to reading them as
     * null because they were never loaded. The saving hook derives columns from other columns,
     * and must not derive anything from one it cannot see.
     *
     * A model that is new, or was created by this instance, always does: a key it lacks was
     * never assigned and is NULL in the database. Only a model hydrated from a narrowed select
     * lacks a key whose value it does not know.
     */
    private static function columnsLoaded(Role $model, array $columns): bool
    {
        if (! $model->exists || $model->wasRecentlyCreated) {
            return true;
        }

        $loaded = $model->getAttributes();

        foreach ($columns as $column) {
            if (! array_key_exists($column, $loaded)) {
                return false;
            }
        }

        return true;
    }

    /**
     * What geo_address stores for a composed address: the address itself, unless that would not
     * fit the column.
     *
     * geo_address is a varchar(255) on a strict connection and the composed address has no such
     * limit (address1 alone may be 255, before the city and the country), so writing it raw is a
     * MySQL 1406 that fails the whole save. The long ones are mostly calendar imports whose
     * "location" is a meeting link. A plain clamp would not do: two addresses that differ only
     * past the cut would compare equal, and a move between them would never be geocoded.
     */
    private static function geocodeWatermark(string $address): string
    {
        if (mb_strlen($address) <= 255) {
            return $address;
        }

        return mb_substr($address, 0, 214).'#'.sha1($address);
    }

    private static function forgetMapImages(Role $model): void
    {
        if (! $model->exists) {
            return;
        }

        AfterCommit::run(static function () use ($model) {
            // glob() answers false, not an empty list, when it cannot read the directory.
            foreach (glob(storage_path('app/map_cache/'.$model->id.'_*')) ?: [] as $file) {
                @unlink($file);
            }
        });
    }

    /**
     * Queue the resized WebP derivatives of one of this schedule's images (a slot of
     * imageVariantSlots()), if it has one worth resizing.
     *
     * After the commit for the same reason as EventObserver::queueImageVariants(): schedules are saved inside
     * transactions (their own form, calendar sync, merges), and on the `sync` queue the job would otherwise do
     * S3 reads and writes inside the open transaction. The job itself swallows every failure on
     * `sync`, so it cannot turn a successful save into a 500.
     */
    private static function queueImageVariants(Role $model, string $slot): void
    {
        $raw = $model->imageVariantSource($slot);

        // demo_ images ship in the repo; a legacy http value is not ours to resize.
        if ($raw === null || str_starts_with($raw, 'demo_') || str_starts_with($raw, 'http')) {
            return;
        }

        AfterCommit::run(static fn () => GenerateRoleImageVariants::dispatch($model->id, $raw, $slot));
    }
}
