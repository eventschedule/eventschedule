<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\ParticipantBooking;
use App\Models\ParticipantBookingContact;
use App\Models\ParticipantBookingItem;
use App\Models\Role;
use App\Services\Admin\AuditService;
use App\Services\Participants\ParticipantBookings;
use App\Services\Participants\ParticipantDirectory;
use App\Services\Participants\ParticipantFiles;
use App\Services\Participants\PastEventRemoval;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Booking details: what a schedule's team keeps about one of the people on its events (the
 * Participants tab, issue #142).
 *
 * Two levels of the team, asked on every request, never read from the participant's own
 * role_user rows (a follower of a placeholder has edit rights on it, and is nobody here):
 *  - owners and admins (User::isEditor(), which asks the plan) read and change everything;
 *  - viewers (isMember() and the team plan, as viewAdmin() asks) read the photos, the files and
 *    links marked "Viewers can see it", the promo text and the dates, never contacts or notes.
 *
 * Nothing here writes the participant's own row.
 */
class ParticipantBookingController extends Controller
{
    /** POST /{subdomain}/participants: booking details for a participant, or for a name. */
    public function add(Request $request, string $subdomain)
    {
        [$role, $editor] = $this->scheduleFor($request, $subdomain);
        abort_unless($editor, 403);

        $request->validate([
            'participant' => ['nullable', 'string', 'max:64'],
            'name' => ['nullable', 'string', 'max:255'],
        ]);

        if ($request->filled('participant')) {
            $participantId = (int) UrlUtils::decodeId($request->input('participant'));
            $participant = $participantId ? $this->pickable($request, $role)->firstWhere('id', $participantId) : null;
            if (! $participant) {
                return back()->with('error', __('messages.not_authorized'));
            }

            // The whole row: the picker's query loads id and name only, and the first contact is
            // filled from what the public page shows (show_email, showsPhone()).
            ParticipantBookings::forParticipant($role, Role::findOrFail($participant->id));

            return redirect()->route('participant_booking.show', ['subdomain' => $subdomain, 'by' => 'p', 'ref' => UrlUtils::encodeId($participant->id)]);
        }

        $name = trim((string) $request->input('name'));
        if ($name === '') {
            return back()->withErrors(['name' => __('messages.participant_booking_name_required')]);
        }

        $booking = ParticipantBookings::createByName($role, $name);

        return redirect()->route('participant_booking.show', ['subdomain' => $subdomain, 'by' => 'b', 'ref' => UrlUtils::encodeId($booking->id)]);
    }

    /**
     * POST /{subdomain}/participants/remove-past/count: what Remove from past events would do to
     * the participants ticked on the list, for its confirm dialog. JSON; changes nothing.
     */
    public function removePastCount(Request $request, string $subdomain): JsonResponse
    {
        [$role, $editor] = $this->scheduleFor($request, $subdomain);
        abort_unless($editor, 403);

        $plan = PastEventRemoval::plan($role, $this->chosenParticipants($request, $role));

        return response()->json(['events' => $plan['events'], 'participants' => $plan['participants']]);
    }

    /** POST /{subdomain}/participants/remove-past: takes them off this schedule's own past events. */
    public function removePast(Request $request, string $subdomain)
    {
        [$role, $editor] = $this->scheduleFor($request, $subdomain);
        abort_unless($editor, 403);

        $back = $this->backUrl($request, $role);
        $ids = $this->chosenParticipants($request, $role);
        if ($ids === []) {
            return redirect($back)->with('error', __('messages.participant_past_nothing_selected'));
        }

        try {
            $done = PastEventRemoval::run($role, $ids, $request->user()->id);
        } catch (QueryException $e) {
            report($e);

            return redirect($back)->with('error', __('messages.an_error_occurred'));
        }

        return redirect($back)->with('message', __('messages.participant_past_removed', [
            'performers' => trans_choice('messages.participant_past_n_performers', $done['participants'], ['count' => number_format($done['participants'])]),
            'events' => trans_choice('messages.participant_past_n_events', $done['events'], ['count' => number_format($done['events'])]),
        ]));
    }

    /**
     * The participants the list's ticks name: the ones ticked on the page, or, with "Select all"
     * taken up (scope=all), every participant the search finds (ParticipantDirectory, as an
     * owner's search, hidden ones included only when the list showed them) minus the rows
     * unticked since. Ids arrive encoded; PastEventRemoval keeps talent schedules only.
     *
     * @return int[]
     */
    private function chosenParticipants(Request $request, Role $role): array
    {
        $request->validate([
            'participants' => ['nullable', 'array', 'max:'.ParticipantDirectory::PER_PAGE],
            'participants.*' => ['string', 'max:64'],
            'except' => ['nullable', 'array', 'max:'.ParticipantDirectory::PER_PAGE],
            'except.*' => ['string', 'max:64'],
            'scope' => ['nullable', 'in:page,all'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $decode = fn ($list) => array_values(array_filter(array_map(fn ($ref) => (int) UrlUtils::decodeId((string) $ref), (array) $list)));

        if ($request->input('scope') === 'all') {
            $ids = ParticipantDirectory::matchingParticipantIds($role, trim((string) $request->input('q')), $request->boolean('hidden'));

            return array_values(array_diff($ids, $decode($request->input('except', []))));
        }

        return array_values(array_unique($decode($request->input('participants', []))));
    }

    public function show(Request $request, string $subdomain, string $by, string $ref)
    {
        [$role, $editor, $participant, $booking] = $this->resolve($request, $subdomain, $by, $ref);

        if ($by === 'b' && $booking?->participant_id) {
            return redirect()->route('participant_booking.show', ['subdomain' => $subdomain, 'by' => 'p', 'ref' => UrlUtils::encodeId($booking->participant_id)]);
        }

        $booking?->load(['contacts', 'items']);
        $items = $booking ? $booking->items : collect();
        if (! $editor) {
            $items = $items->filter(fn (ParticipantBookingItem $item) => $item->visibleToViewers())->values();
        }

        $hasViewers = DB::table('role_user')->where('role_id', $role->id)->where('level', 'viewer')->exists();

        // The first contact a new booking would start with, shown but not stored until Save.
        $suggestedContact = null;
        if (! $booking && $participant) {
            $email = $participant->show_email ? trim((string) $participant->email) : '';
            $phone = $participant->showsPhone() ? trim((string) $participant->phone) : '';
            if ($email !== '' || $phone !== '') {
                $suggestedContact = [
                    'label' => __('messages.participant_booking_label_booking_contact'),
                    'name' => (string) $participant->name,
                    'organisation' => '',
                    'email_address' => $email,
                    'phone' => $phone,
                    'website' => '',
                ];
            }
        }

        $organisations = $editor
            ? ParticipantBookingContact::query()
                // The schedule's other bookings: this one's own organisations are on the page.
                ->whereIn('participant_booking_id', ParticipantBooking::where('role_id', $role->id)
                    ->when($booking, fn ($q) => $q->where('id', '!=', $booking->id))->select('id'))
                ->whereNotNull('organisation')->where('organisation', '!=', '')
                ->orderBy('organisation')
                ->get(['participant_booking_id', 'organisation', 'email_address', 'phone', 'website'])
                ->groupBy(fn ($c) => mb_strtolower($c->organisation))
                ->map(fn ($rows) => [
                    'organisation' => $rows->first()->organisation,
                    'email_address' => (string) $rows->pluck('email_address')->filter()->first(),
                    'phone' => (string) $rows->pluck('phone')->filter()->first(),
                    'website' => (string) $rows->pluck('website')->filter()->first(),
                    'count' => $rows->pluck('participant_booking_id')->unique()->count(),
                ])
                ->values()
            : collect();

        $events = $participant ? $this->eventsHere($role, $participant) : collect();
        [$nextEvent, $nextDate] = $this->nextHere($events);

        $usedBytes = $editor ? ParticipantFiles::usedBytes($role->id) : 0;

        return view('role.participant-booking', [
            'role' => $role,
            'editor' => $editor,
            'participant' => $participant,
            'booking' => $booking,
            'by' => $by,
            'ref' => $ref,
            'items' => $items,
            'hasViewers' => $hasViewers,
            'suggestedContact' => $suggestedContact,
            'organisations' => $organisations,
            'events' => $events,
            'usedBytes' => $usedBytes,
            'ceilingBytes' => ParticipantFiles::scheduleCeiling(),
            'maxUploadBytes' => ParticipantFiles::maxUploadBytes(),
            'canUpload' => $role->isPro(),
            'back' => $this->backUrl($request, $role),
            'nextEvent' => $nextEvent,
            'nextDate' => $nextDate,
        ]);
    }

    /** The text of booking details: contacts, notes, promo text. */
    public function save(Request $request, string $subdomain, string $by, string $ref)
    {
        [$role, $editor, $participant, $booking] = $this->resolve($request, $subdomain, $by, $ref);
        abort_unless($editor, 403);

        $data = $request->validate([
            'promo_text' => ['nullable', 'string', 'max:20000'],
            'notes' => ['nullable', 'string', 'max:20000'],
            'contacts' => ['nullable', 'array', 'max:'.ParticipantBookingContact::MAX_PER_BOOKING],
            'contacts.*' => ['array'],
            'contacts.*.label' => ['nullable', 'string', 'max:100'],
            'contacts.*.name' => ['nullable', 'string', 'max:255'],
            'contacts.*.organisation' => ['nullable', 'string', 'max:255'],
            'contacts.*.email_address' => ['nullable', 'email', 'max:255'],
            'contacts.*.phone' => ['nullable', 'string', 'max:100'],
            'contacts.*.website' => ['nullable', 'url:http,https', 'max:1000'],
        ], [], [
            // A row's key is the browser's (a timestamp for a new row): name the field instead.
            'contacts.*.label' => __('messages.participant_booking_contact_label'),
            'contacts.*.name' => __('messages.name'),
            'contacts.*.organisation' => __('messages.participant_booking_organisation'),
            'contacts.*.email_address' => __('messages.email'),
            'contacts.*.phone' => __('messages.phone'),
            'contacts.*.website' => __('messages.website'),
            'promo_text' => __('messages.participant_booking_promo_text'),
            'notes' => __('messages.participant_booking_notes'),
        ]);

        try {
            DB::transaction(function () use ($role, $participant, &$booking, $data, $request) {
                if (! $booking) {
                    // A participant on the list with no booking yet: made now, with what was
                    // posted (the suggested first contact was on the page, and is in the post).
                    $booking = ParticipantBooking::where('role_id', $role->id)->where('participant_id', $participant->id)->lockForUpdate()->first();
                    if (! $booking) {
                        $booking = new ParticipantBooking;
                        $booking->role_id = $role->id;
                        $booking->participant_id = $participant->id;
                    }
                }

                if ($participant) {
                    $booking->name = mb_substr((string) $participant->name, 0, 255);
                }
                $booking->promo_text = $this->text($data['promo_text'] ?? null);
                $booking->notes = $this->text($data['notes'] ?? null);
                $booking->save();

                // The contacts are the list the page showed, as posted: absent is not empty, so
                // only a post that says it carried them replaces them.
                if ($request->boolean('contacts_submitted')) {
                    $booking->contacts()->delete();
                    $position = 0;
                    foreach (array_values($data['contacts'] ?? []) as $row) {
                        $values = array_map(fn ($v) => $this->text($v), array_intersect_key($row, array_flip(['label', 'name', 'organisation', 'email_address', 'phone', 'website'])));
                        if (! array_filter($values)) {
                            continue;
                        }
                        $contact = new ParticipantBookingContact($values);
                        $contact->participant_booking_id = $booking->id;
                        $contact->position = $position++;
                        $contact->save();
                    }
                }
            });
        } catch (QueryException $e) {
            report($e);

            return back()->withInput()->with('error', __('messages.participant_booking_save_failed'));
        }

        return redirect($this->showUrl($role, $booking))->with('message', __('messages.participant_booking_saved'));
    }

    /** DELETE: clear booking details (their rows and their files). */
    public function clear(Request $request, string $subdomain, string $by, string $ref)
    {
        [$role, $editor, $participant, $booking] = $this->resolve($request, $subdomain, $by, $ref);
        abort_unless($editor, 403);

        if ($booking) {
            $name = $booking->name;
            ParticipantBookings::forget($booking);
            AuditService::log(AuditService::PARTICIPANT_BOOKING_CLEAR, $request->user()->id, 'Role', $role->id, null, null, $name);
        }

        // One with no participant is gone from the list; one on the schedule's events stays there.
        if ($participant && ParticipantDirectory::includes($role, $participant->id)) {
            return redirect()->route('participant_booking.show', ['subdomain' => $subdomain, 'by' => 'p', 'ref' => UrlUtils::encodeId($participant->id)])
                ->with('message', __('messages.participant_booking_cleared'));
        }

        return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'participants'])
            ->with('message', __('messages.participant_booking_cleared'));
    }

    /** POST .../hide, unhide, link, unlink. */
    public function act(Request $request, string $subdomain, string $by, string $ref, string $action)
    {
        [$role, $editor, $participant, $booking] = $this->resolve($request, $subdomain, $by, $ref);
        abort_unless($editor, 403);

        if (in_array($action, ['hide', 'unhide'], true)) {
            if (! $booking && $participant) {
                // Hiding someone with no booking details makes the row that remembers it.
                $booking = ParticipantBookings::forParticipant($role, $participant);
            }
            $booking->hidden_at = $action === 'hide' ? now() : null;
            $booking->save();

            return $action === 'hide'
                ? redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'participants'])->with('message', __('messages.participant_booking_hidden'))
                : redirect($this->showUrl($role, $booking))->with('message', __('messages.participant_booking_shown'));
        }

        if ($action === 'unlink') {
            abort_unless($booking !== null, 404);
            if ($booking->participant_id) {
                ParticipantBookings::unlink($booking);
            }

            return redirect($this->showUrl($role, $booking))->with('message', __('messages.participant_booking_unlinked'));
        }

        // link: an unlinked booking pointed at a participant on the list (or one this person may
        // pick), never at somebody else's schedule by id alone.
        abort_unless($booking && ! $booking->participant_id, 404);
        $participantId = (int) UrlUtils::decodeId($request->input('participant'));
        $allowed = $participantId && (ParticipantDirectory::includes($role, $participantId) || $this->pickable($request, $role)->contains('id', $participantId));
        if (! $allowed || ! ParticipantBookings::link($role, $booking->id, $participantId)) {
            return back()->with('error', __('messages.participant_booking_already_linked'));
        }

        return redirect()->route('participant_booking.show', ['subdomain' => $subdomain, 'by' => 'p', 'ref' => UrlUtils::encodeId($participantId)])
            ->with('message', __('messages.participant_booking_linked'));
    }

    /** POST .../items: a link (every plan), or a file or a photo (Pro). JSON. */
    public function addItem(Request $request, string $subdomain, string $by, string $ref): JsonResponse
    {
        [$role, $editor, $participant, $booking] = $this->resolve($request, $subdomain, $by, $ref);
        if (! $editor) {
            return $this->error(__('messages.not_authorized'), 403);
        }

        $kind = (string) $request->input('kind');
        if (! in_array($kind, [ParticipantBookingItem::KIND_FILE, ParticipantBookingItem::KIND_LINK, ParticipantBookingItem::KIND_PHOTO], true)) {
            return $this->error(__('messages.participant_booking_invalid_request'), 422);
        }

        $label = $this->text($request->input('label'));
        if ($kind !== ParticipantBookingItem::KIND_PHOTO && ($label === null || mb_strlen($label) > 100)) {
            return $this->error(__('messages.participant_booking_label_required'), 422);
        }

        $count = $booking
            ? $booking->items()->when($kind === ParticipantBookingItem::KIND_PHOTO,
                fn ($q) => $q->where('kind', ParticipantBookingItem::KIND_PHOTO),
                fn ($q) => $q->whereIn('kind', [ParticipantBookingItem::KIND_FILE, ParticipantBookingItem::KIND_LINK]))->count()
            : 0;
        $max = $kind === ParticipantBookingItem::KIND_PHOTO ? ParticipantBookingItem::MAX_PHOTOS : ParticipantBookingItem::MAX_FILES_AND_LINKS;
        if ($count >= $max) {
            return $this->error(__('messages.participant_booking_too_many', ['count' => $max]), 422);
        }

        if ($kind === ParticipantBookingItem::KIND_LINK) {
            $url = trim((string) $request->input('url'));
            $validator = validator(['url' => $url], ['url' => ['required', 'url:http,https', 'max:2000']]);
            if ($validator->fails()) {
                return $this->error(__('messages.participant_booking_link_invalid'), 422);
            }

            $booking ??= ParticipantBookings::forParticipant($role, $participant);
            $item = new ParticipantBookingItem([
                'kind' => $kind,
                'label' => $label,
                'url' => $url,
                'viewers_can_see' => false,
                'position' => $count,
            ]);
            $item->participant_booking_id = $booking->id;
            $item->save();

            return response()->json(['success' => true, 'item' => $this->itemPayload($role, $booking, $item, true)]);
        }

        if (is_demo_mode()) {
            return $this->error(__('messages.demo_mode_restriction'), 403);
        }

        if (! $role->isPro()) {
            return $this->error(__('messages.participant_booking_upload_pro'), 403);
        }

        $file = $request->file('file');
        $limitLabel = round(ParticipantFiles::maxUploadBytes() / 1048576, 1).' MB';
        // A file over upload_max_filesize arrives carrying UPLOAD_ERR_INI_SIZE, and the answer is
        // a link. (A body over post_max_size never gets here: ValidatePostSize answers 413, which
        // the page's script reads as too large.)
        if (! $file || ($file instanceof UploadedFile && in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true))) {
            return $this->error(__('messages.participant_booking_too_large', ['size' => $limitLabel]), 422);
        }
        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            return $this->error(__('messages.participant_booking_upload_failed'), 422);
        }
        if ($file->getSize() > ParticipantFiles::maxUploadBytes()) {
            return $this->error(__('messages.participant_booking_too_large', ['size' => $limitLabel]), 422);
        }

        $allowed = $kind === ParticipantBookingItem::KIND_PHOTO ? ParticipantFiles::PHOTO_TYPES : ParticipantFiles::FILE_TYPES;
        $extension = ParticipantFiles::sniff($file->getRealPath(), $allowed);
        if (! $extension) {
            return $this->error($kind === ParticipantBookingItem::KIND_PHOTO
                ? __('messages.participant_booking_photo_type')
                : __('messages.participant_booking_file_type'), 422);
        }

        // Checked, not reserved: uploads made at the same moment can each pass and go over by
        // a file or two. The ceiling is about cost, not a promise, so that is accepted.
        $ceiling = ParticipantFiles::scheduleCeiling();
        if ($ceiling !== null && ParticipantFiles::usedBytes($role->id) + $file->getSize() > $ceiling) {
            return $this->error(__('messages.participant_booking_storage_full', ['size' => round($ceiling / 1048576).' MB']), 422);
        }

        $stored = [];
        try {
            $path = ParticipantFiles::store($file->getRealPath(), $extension);
            $stored[] = $path;
            $thumb = null;
            $dimensions = null;
            if (in_array($extension, ['jpg', 'png', 'webp'], true)) {
                $dimensions = ParticipantFiles::dimensions($file->getRealPath());
                $thumb = ParticipantFiles::thumbnail($file->getRealPath());
                if ($thumb) {
                    $stored[] = $thumb;
                }
            }

            $booking ??= ParticipantBookings::forParticipant($role, $participant);
            $item = new ParticipantBookingItem([
                'kind' => $kind,
                'label' => $kind === ParticipantBookingItem::KIND_PHOTO ? null : $label,
                'viewers_can_see' => $kind === ParticipantBookingItem::KIND_PHOTO,
                'path' => $path,
                'thumb_path' => $thumb,
                'original_name' => mb_substr($this->cleanName($file->getClientOriginalName(), $extension), 0, 255),
                'mime' => ParticipantFiles::mimeFor($extension),
                'size' => (int) $file->getSize(),
                'width' => $dimensions[0] ?? null,
                'height' => $dimensions[1] ?? null,
                'position' => $count,
            ]);
            $item->participant_booking_id = $booking->id;
            $item->save();
        } catch (QueryException $e) {
            report($e);
            foreach ($stored as $orphan) {
                ParticipantFiles::delete($orphan);
            }

            return $this->error(__('messages.participant_booking_upload_failed'), 500);
        } catch (\Throwable $e) {
            report($e);
            foreach ($stored as $orphan) {
                ParticipantFiles::delete($orphan);
            }

            return $this->error(__('messages.participant_booking_upload_failed'), 500);
        }

        return response()->json(['success' => true, 'item' => $this->itemPayload($role, $booking, $item, true)]);
    }

    /** POST .../items/{item}: its label and whether viewers may see it. JSON. */
    public function updateItem(Request $request, string $subdomain, string $by, string $ref, string $item): JsonResponse
    {
        [$role, $editor, , $booking] = $this->resolve($request, $subdomain, $by, $ref);
        if (! $editor) {
            return $this->error(__('messages.not_authorized'), 403);
        }

        $row = $this->itemOf($booking, $item);

        if ($request->has('label') && ! $row->isPhoto()) {
            $label = $this->text($request->input('label'));
            if ($label === null || mb_strlen($label) > 100) {
                return $this->error(__('messages.participant_booking_label_required'), 422);
            }
            $row->label = $label;
        }
        if ($request->has('viewers_can_see') && ! $row->isPhoto()) {
            $row->viewers_can_see = $request->boolean('viewers_can_see');
        }
        $row->save();

        return response()->json(['success' => true, 'item' => $this->itemPayload($role, $booking, $row, true)]);
    }

    /** DELETE .../items/{item}. The bytes go after the row's delete commits. JSON. */
    public function deleteItem(Request $request, string $subdomain, string $by, string $ref, string $item): JsonResponse
    {
        [$role, $editor, , $booking] = $this->resolve($request, $subdomain, $by, $ref);
        if (! $editor) {
            return $this->error(__('messages.not_authorized'), 403);
        }

        $row = $this->itemOf($booking, $item);
        $label = $row->label ?: $row->original_name;
        $row->delete();
        DB::afterCommit(fn () => ParticipantFiles::deleteItems([$row]));

        if (! $row->isLink()) {
            AuditService::log(AuditService::PARTICIPANT_FILE_REMOVE, $request->user()->id, 'Role', $role->id, null, null, $booking->name.': '.$label);
        }

        return response()->json(['success' => true]);
    }

    /** GET .../items/{item}: a file or a photo, streamed, to whoever may see it. */
    public function item(Request $request, string $subdomain, string $by, string $ref, string $item)
    {
        return $this->serve($request, $subdomain, $by, $ref, $item, false);
    }

    public function thumb(Request $request, string $subdomain, string $by, string $ref, string $item)
    {
        return $this->serve($request, $subdomain, $by, $ref, $item, true);
    }

    private function serve(Request $request, string $subdomain, string $by, string $ref, string $item, bool $thumb)
    {
        [, $editor, , $booking] = $this->resolve($request, $subdomain, $by, $ref);
        $row = $this->itemOf($booking, $item);
        abort_if(! $editor && ! $row->visibleToViewers(), 404);
        abort_if($row->isLink(), 404);

        $path = $thumb ? ($row->thumb_path ?: $row->path) : $row->path;
        $mime = $thumb && $row->thumb_path ? 'image/jpeg' : (string) $row->mime;
        $stream = ParticipantFiles::readStream($path);
        abort_unless($stream !== null, 404);

        $inline = ParticipantFiles::showsInline($mime) && ! $request->boolean('download');
        $name = $row->original_name ?: 'file';
        $fallback = preg_replace('/[^A-Za-z0-9._-]+/', '_', Str::ascii($name)) ?: 'file';

        // What this response may do, in place of the app's policy: a picture or a download runs
        // nothing; a PDF needs the browser's own viewer, which a sandbox would block.
        $request->attributes->set('csp_override', $mime === 'application/pdf'
            ? "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; object-src 'self'"
            : "sandbox; default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'");

        return response()->stream(function () use ($stream) {
            fpassthru($stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => HeaderUtils::makeDisposition($inline ? 'inline' : 'attachment', $name, $fallback),
            // A rider or a contract is not kept by the browser: a teammate removed, a file
            // un-shared or a shared computer left signed out must not still have it. A
            // thumbnail may be.
            'Cache-Control' => $thumb ? 'private, max-age=3600' : 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * The schedule, the participant (if any), the booking (if any) and whether this person may
     * change things. 404 for anything that is not on this schedule's list.
     *
     * @return array{0: Role, 1: bool, 2: ?Role, 3: ?ParticipantBooking}
     */
    private function resolve(Request $request, string $subdomain, string $by, string $ref): array
    {
        [$role, $editor] = $this->scheduleFor($request, $subdomain);

        $id = (int) UrlUtils::decodeId($ref);
        abort_unless($id !== 0, 404);

        if ($by === 'p') {
            abort_unless(ParticipantDirectory::includes($role, $id), 404);
            $participant = Role::where('id', $id)->where('type', 'talent')->firstOrFail();
            $booking = ParticipantBooking::where('role_id', $role->id)->where('participant_id', $participant->id)->first();

            return [$role, $editor, $participant, $booking];
        }

        $booking = ParticipantBooking::where('role_id', $role->id)->where('id', $id)->firstOrFail();
        $participant = $booking->participant_id ? Role::find($booking->participant_id) : null;

        return [$role, $editor, $participant, $booking];
    }

    /** @return array{0: Role, 1: bool} the schedule and whether this person is an editor of it */
    private function scheduleFor(Request $request, string $subdomain): array
    {
        $user = $request->user();
        abort_unless($user !== null, 403);

        $role = Role::subdomain($subdomain)->where('is_deleted', false)->firstOrFail();

        if ($user->isEditor($subdomain)) {
            return [$role, true];
        }

        abort_unless($user->isMember($subdomain) && $user->planAllowsTeamAccess($role), 403);

        return [$role, false];
    }

    private function itemOf(?ParticipantBooking $booking, string $item): ParticipantBookingItem
    {
        abort_unless($booking !== null, 404);
        $id = (int) UrlUtils::decodeId($item);
        abort_unless($id !== 0, 404);

        return ParticipantBookingItem::where('participant_booking_id', $booking->id)->where('id', $id)->firstOrFail();
    }

    /**
     * The participants this person may put on an event themselves, the event form picker's own
     * source (EventController: $user->roles() filtered to talent), as id and name only.
     */
    private function pickable(Request $request, Role $role)
    {
        return $request->user()->roles()
            ->where('roles.type', 'talent')
            ->where('roles.is_deleted', false)
            ->where('roles.id', '!=', $role->id)
            ->get(['roles.id', 'roles.name']);
    }

    /**
     * Their events on this schedule: the series (one that began years ago may still hold the next
     * date) and the latest one-off events, at most 50 of each.
     */
    private function eventsHere(Role $role, Role $participant)
    {
        $base = fn () => Event::query()
            ->whereIn('events.id', ParticipantDirectory::ownEventIds($role))
            ->whereHas('roles', fn ($q) => $q->where('roles.id', $participant->id))
            ->with(['creatorRole', 'roles']);

        return $base()->whereNotNull('days_of_week')->orderByDesc('starts_at')->limit(50)->get()
            ->concat($base()->whereNull('days_of_week')->orderByDesc('starts_at')->limit(50)->get())
            ->sortByDesc('starts_at')
            ->values();
    }

    /**
     * The next time they are on here: the soonest coming occurrence of their events (a series by
     * its next date, never its first), cancelled ones left out.
     *
     * @return array{0: ?Event, 1: ?Carbon}
     */
    private function nextHere($events): array
    {
        $best = [null, null];
        foreach ($events as $event) {
            if ($event->is_cancelled) {
                continue;
            }
            if ($event->days_of_week) {
                // Today's occurrence counts only while it is still to come; otherwise tomorrow's.
                $date = $event->nextOccurrenceFrom();
                $at = $date ? $event->getStartDateTime($date, true) : null;
                if ($at && ! $at->isFuture()) {
                    $date = $event->nextOccurrenceFrom(now()->addDay());
                    $at = $date ? $event->getStartDateTime($date, true) : null;
                }
            } else {
                $at = $event->getStartDateTime(null, true);
                $at = $at->isFuture() ? $at : null;
            }
            if ($at && (! $best[1] || $at->lt($best[1]))) {
                $best = [$event, $at];
            }
        }

        return $best;
    }

    /** @return array<string, mixed> */
    public static function itemPayload(Role $role, ParticipantBooking $booking, ParticipantBookingItem $item, bool $editor): array
    {
        $by = $booking->participant_id ? 'p' : 'b';
        $ref = UrlUtils::encodeId($booking->participant_id ?: $booking->id);
        $params = ['subdomain' => $role->subdomain, 'by' => $by, 'ref' => $ref, 'item' => UrlUtils::encodeId($item->id)];

        return [
            'id' => UrlUtils::encodeId($item->id),
            'kind' => $item->kind,
            'label' => (string) $item->label,
            'url' => $item->isLink() ? $item->url : route('participant_booking.item', $params),
            'download_url' => $item->isLink() ? null : route('participant_booking.item', $params + ['download' => 1]),
            'thumb_url' => $item->thumb_path ? route('participant_booking.thumb', $params) : null,
            'update_url' => $editor ? route('participant_booking.update_item', $params) : null,
            'delete_url' => $editor ? route('participant_booking.delete_item', $params) : null,
            'name' => (string) $item->original_name,
            'size' => (int) $item->size,
            'viewers_can_see' => $item->visibleToViewers(),
        ];
    }

    private function showUrl(Role $role, ParticipantBooking $booking): string
    {
        return $booking->participant_id
            ? route('participant_booking.show', ['subdomain' => $role->subdomain, 'by' => 'p', 'ref' => UrlUtils::encodeId($booking->participant_id)])
            : route('participant_booking.show', ['subdomain' => $role->subdomain, 'by' => 'b', 'ref' => UrlUtils::encodeId($booking->id)]);
    }

    /** The way back to the list, keeping its search, sort and page. */
    private function backUrl(Request $request, Role $role): string
    {
        $params = array_filter([
            'q' => is_string($request->query('q')) ? mb_substr($request->query('q'), 0, 100) : null,
            'sort' => in_array($request->query('sort'), ['name', 'last'], true) ? $request->query('sort') : null,
            'page' => ctype_digit((string) $request->query('page')) && (int) $request->query('page') > 1 ? (int) $request->query('page') : null,
            'hidden' => $request->boolean('hidden') ? 1 : null,
        ]);

        return route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'participants'] + $params);
    }

    private function text($value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /** A name to offer when downloading: the client's, with the extension the bytes really are. */
    private function cleanName(string $name, string $extension): string
    {
        $base = trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '', pathinfo($name, PATHINFO_FILENAME)));

        return ($base !== '' ? $base : 'file').'.'.$extension;
    }

    private function error(string $message, int $status): JsonResponse
    {
        return response()->json(['success' => false, 'error' => $message], $status);
    }
}
