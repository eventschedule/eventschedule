<?php

namespace App\Services\Events;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Ticketing\ElsewherePrice;
use App\Services\Ticketing\TicketPresets;
use App\Utils\MoneyUtils;
use Carbon\Carbon;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * "Publish as a live event" on the free flyer maker (/event-flyer-maker): the flyer's details and
 * the flyer itself, as a picture, carried to the event form of the app. The token, the session and
 * the start address are the tools' shared hand-off (ToolHandoff, kind `flyer`); this is what a
 * flyer is, where its picture waits, and how it fills a NEW event's fields (fillNewEvent()).
 *
 * The picture is the flyer as the tool draws it (resources/js/flyer-maker/render.js), a JPEG or a
 * PNG of at most MAX_IMAGE_KB, checked here by its bytes. It is too large for the cache, which on
 * hosted is a database table, so it waits PRIVATELY on the default disk under DIR, its name
 * starting with the second it expires; the cache entry names it. The form shows it through
 * ToolHandoffController::flyerImage() and posts the token back as `handoff_flyer`, and the event's
 * save makes it the flyer through the form's own path (EventFlyer::store(), by way of
 * EventCreateRequest::toInput()). It is deleted when that save has used it, and the hourly
 * app:prune-tool-handoffs deletes any whose time has passed.
 */
final class FlyerHandoff
{
    /** The whole request, before it is read: the picture and a few short fields. */
    public const MAX_BYTES = 3_600_000;

    public const MAX_IMAGE_KB = 3072;

    public const MIN_SIDE = 200;

    public const MAX_SIDE = 4000;

    /** Publishes a visitor may make in an hour, per address (PageView::clientIp()): each keeps a picture. */
    public const PER_HOUR = 10;

    public const DIR = 'tool-handoffs';

    public static function rules(): array
    {
        $time = ['nullable', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];

        return [
            'title' => ['required', 'string', 'max:160'],
            'tagline' => ['nullable', 'string', 'max:160'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'start' => $time,
            'end' => $time,
            'when' => ['nullable', 'string', 'max:160'],
            'mode' => ['nullable', 'string', 'in:venue,online'],
            'venue' => ['nullable', 'string', 'max:160'],
            'address' => ['nullable', 'string', 'max:160'],
            'online' => ['nullable', 'string', 'max:160'],
            'price' => ['nullable', 'string', 'max:80'],
            'line' => ['nullable', 'string', 'max:160'],
            'host' => ['nullable', 'string', 'max:160'],
            'link' => ['nullable', 'string', 'max:300'],
            'image' => ['required', 'file', 'max:'.self::MAX_IMAGE_KB],
        ];
    }

    /**
     * What the picture is by its bytes ('jpg' or 'png'), or null for anything else: an SVG, a
     * GIF, a file whose name or type says image and whose bytes do not, or one too small or too
     * large to be a flyer.
     */
    public static function imageType(UploadedFile $file): ?string
    {
        $path = $file->getRealPath();
        $handle = $path ? @fopen($path, 'rb') : false;
        if (! $handle) {
            return null;
        }
        $head = (string) fread($handle, 8);
        fclose($handle);

        $type = match (true) {
            str_starts_with($head, "\xFF\xD8\xFF") => 'jpg',
            str_starts_with($head, "\x89PNG\r\n\x1A\n") => 'png',
            default => null,
        };
        $size = $type ? @getimagesize($path) : false;
        if (! $size || $size[2] !== ($type === 'jpg' ? IMAGETYPE_JPEG : IMAGETYPE_PNG)) {
            return null;
        }
        [$width, $height] = $size;

        return min($width, $height) >= self::MIN_SIDE && max($width, $height) <= self::MAX_SIDE ? $type : null;
    }

    /**
     * Keeps a validated flyer and its picture, and hands back the token. Only the fields named in
     * rules() are kept, trimmed.
     *
     * @param  array<string, mixed>  $validated
     * @param  array<string, mixed>  $page  what the flyer's own schedule starts as (FlyerPage), when
     *                                      it came from the homepage and not from the flyer maker
     */
    public static function store(array $validated, UploadedFile $image, string $type, array $page = []): string
    {
        $expires = now()->addMinutes(ToolHandoff::TTL_MINUTES)->getTimestamp();
        $path = self::DIR.'/'.$expires.'-'.Str::lower(Str::random(40)).'.'.$type;
        $stream = fopen($image->getRealPath(), 'rb');
        try {
            // A disk configured not to throw answers false: never hand out a token for a picture
            // that is not there.
            if (self::disk()->writeStream($path, $stream, ['visibility' => 'private', 'CacheControl' => 'private, no-store']) === false) {
                throw new \RuntimeException('The flyer could not be kept.');
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        $fields = [];
        foreach (array_keys(self::rules()) as $field) {
            if ($field !== 'image') {
                $fields[$field] = trim((string) ($validated[$field] ?? ''));
            }
        }

        return ToolHandoff::put('flyer', $fields + ['image' => $path] + ($page ? ['page' => $page] : []));
    }

    /** The flyer a token stands for, or null for anything else (expired, made up, an agenda). */
    public static function find(mixed $token): ?array
    {
        return ToolHandoff::find($token, 'flyer');
    }

    /** The flyer's picture, still waiting, as its path on the disk, or null. */
    public static function imagePath(?array $flyer): ?string
    {
        $path = $flyer['image'] ?? null;
        if (! self::isHandoffPath($path)) {
            return null;
        }

        try {
            return self::disk()->exists($path) ? $path : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /** @return resource|null */
    public static function readStream(string $path)
    {
        try {
            return self::isHandoffPath($path) ? (self::disk()->readStream($path) ?: null) : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * The handed-off flyer a new event's save makes its flyer, as a file of its own (SaveEvent's
     * `$flyer`), or null. Only from the token the form was opened with (`handoff_flyer`), only
     * while it is a flyer's with its picture still waiting, and never over a flyer the person
     * chose since: an upload, an AI flyer or a copy's.
     */
    public static function fileToSave(Request $request): ?UploadedFile
    {
        if ($request->hasFile('flyer_image') || $request->filled('ai_flyer_image') || $request->filled('clone_flyer_image')) {
            return null;
        }

        return self::localCopy(self::find($request->input('handoff_flyer')));
    }

    /** A flyer's waiting picture as a file of its own, removed when the request ends; null when it is gone. */
    public static function localCopy(?array $flyer): ?UploadedFile
    {
        $path = self::imagePath($flyer);
        $stream = $path ? self::readStream($path) : null;
        if (! $stream) {
            return null;
        }

        // A local copy: the store resizes the file in place and reads its type from the bytes.
        $local = tempnam(sys_get_temp_dir(), 'flyer');
        $written = file_put_contents($local, $stream);
        fclose($stream);
        if (! $written) {
            @unlink($local);

            return null;
        }

        // afterSave() removes it once the event has it; a save that is refused or throws never
        // reaches that, so the copy is also removed when the request ends.
        app()->terminating(static function () use ($local) {
            if (is_file($local)) {
                @unlink($local);
            }
        });

        return new UploadedFile($local, 'flyer.'.pathinfo($path, PATHINFO_EXTENSION), null, null, true);
    }

    /**
     * After a new event's save (EventController::store()): the local copy fileToSave() made goes,
     * and when the save used it, the waiting picture and its hand-off with it.
     */
    public static function afterSave(Request $request, ?UploadedFile $used): void
    {
        if (! $used) {
            return;
        }
        if (is_file($used->getPathname())) {
            @unlink($used->getPathname());
        }
        self::used($request->input('handoff_flyer'));
    }

    /** Deletes a flyer's picture once a save has made it an event's flyer, and the hand-off with it. */
    public static function used(mixed $token): void
    {
        $flyer = self::find($token);
        if (! $flyer) {
            return;
        }
        if (self::isHandoffPath($flyer['image'] ?? null)) {
            try {
                self::disk()->delete($flyer['image']);
            } catch (\Throwable $e) {
                report($e);
            }
        }
        ToolHandoff::forget($flyer['token']);
    }

    /** Deletes every waiting picture whose time has passed. Answers how many. */
    public static function prune(): int
    {
        $now = now()->getTimestamp();
        $deleted = 0;
        foreach (self::disk()->files(self::DIR) as $path) {
            if (! self::isHandoffPath($path) || (int) Str::before(basename($path), '-') > $now) {
                continue;
            }
            self::disk()->delete($path);
            $deleted++;
        }

        return $deleted;
    }

    public static function isHandoffPath(mixed $path): bool
    {
        return is_string($path) && preg_match('#^'.self::DIR.'/\d{10}-[a-z0-9]{40}\.(jpg|png)$#', $path) === 1;
    }

    /**
     * Fills a new event's name, date and times (in the schedule's time zone, the flyer's own
     * clock), its words, its tickets as far as the flyer says them truly, and hands back the
     * venue, the place, the picture and what the form's guide says about them.
     *
     * Tickets: a web address on the flyer is where tickets are, so it is "Tickets elsewhere", with
     * the price when the flyer names one. Without one, nothing is chosen (a price alone does not say
     * whether tickets are sold here or at the door): the price goes in the description and the guide
     * asks. A default ticket preset the schedule already put on the event is left as it is.
     *
     * @return array{guide: array<string, mixed>, venue: ?array, where: ?string, flyer: ?array}
     */
    public static function fillNewEvent(Event $event, array $flyer, Role $role, User $user): array
    {
        $event->name = mb_substr($flyer['title'] ?? '', 0, 255);
        $hasDate = self::fillWhen($event, $flyer, $role->captureTimezone());

        $tickets = self::fillTickets($event, $flyer, $role, $user);
        // The tagline is the line the event's page shows under its name (the short description),
        // and the flyer's short line, with the price when no ticket field says it, the words under it.
        $event->short_description = mb_substr($flyer['tagline'] ?? '', 0, 200) ?: null;
        $event->description = implode("\n\n", array_filter([
            $flyer['line'] ?? '',
            $tickets === 'price' ? __('messages.price').': '.$flyer['price'] : '',
        ], fn ($text) => $text !== ''));

        [$where, $venue] = self::place($event, $flyer, $role);
        $image = self::imagePath($flyer);

        return [
            'guide' => [
                'has_date' => $hasDate,
                'when' => $hasDate ? '' : (string) ($flyer['when'] ?? ''),
                'price' => (string) ($flyer['price'] ?? ''),
                'tickets' => $tickets,
                'where' => $venue ? 'venue' : $where,
                'picture' => $image !== null,
            ],
            'venue' => $venue,
            'where' => $where,
            'flyer' => $image ? ['token' => $flyer['token'], 'url' => route('flyer_maker.image', ['token' => $flyer['token']])] : null,
        ];
    }

    /** The date and times, when the flyer has a date of its own and not one written out. */
    private static function fillWhen(Event $event, array $flyer, string $timezone): bool
    {
        $date = (string) ($flyer['date'] ?? '');
        if (trim((string) ($flyer['when'] ?? '')) !== '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }

        try {
            // No start time: the evening, as a day pressed on the calendar opens the form.
            $startsAt = Carbon::createFromFormat('Y-m-d H:i', $date.' '.(($flyer['start'] ?? '') ?: '20:00'), $timezone);
        } catch (\Throwable $e) {
            return false;
        }
        $event->starts_at = $startsAt->copy()->utc()->format('Y-m-d H:i:s');

        if (($flyer['start'] ?? '') !== '' && ($flyer['end'] ?? '') !== '') {
            $endsAt = Carbon::createFromFormat('Y-m-d H:i', $date.' '.$flyer['end'], $timezone);
            // An end at or before the start is the next morning: a night that runs past midnight.
            if ($endsAt->lessThanOrEqualTo($startsAt)) {
                $endsAt->addDay();
            }
            $event->duration = round($startsAt->diffInMinutes($endsAt) / 60, 2);
        }

        return true;
    }

    /**
     * The tickets the flyer says: 'link' when its web address is now "Tickets elsewhere", 'free'
     * or 'price' when it names a price and nothing was chosen, or null.
     */
    private static function fillTickets(Event $event, array $flyer, Role $role, User $user): ?string
    {
        $price = (string) ($flyer['price'] ?? '');
        $free = self::saysFree($price);
        $chosen = $event->tickets_enabled || $event->rsvp_enabled || filled($event->registration_url)
            || TicketPresets::lockedFor($user, $role);

        $link = self::webAddress((string) ($flyer['link'] ?? ''));
        if ($link && ! $chosen) {
            $event->registration_url = $link;
            if (! $free && ($amounts = self::amounts($price))) {
                $event->ticket_price = min($amounts);
                $event->ticket_price_max = max($amounts) > min($amounts) ? max($amounts) : null;
                // "From £60" or "£60+" on the flyer: a starting price with no top.
                $event->ticket_price_from = $event->ticket_price_max === null && min($amounts) > 0 && ElsewherePrice::saysFrom($price);
                $event->ticket_currency_code = self::currency($price, (string) $event->ticket_currency_code);
            }

            return 'link';
        }

        return $price === '' ? null : ($free ? 'free' : 'price');
    }

    /**
     * Where it happens: 'online' with its link when the flyer's line is one, or 'in_person' with
     * the venue's name and address for the form's new venue fields (saved, as a venue, only when
     * the person presses Save; an existing one of the same name is offered beside them). A venue
     * schedule's event is at the venue itself.
     *
     * @return array{0: ?string, 1: ?array{name: string, address1: string}}
     */
    private static function place(Event $event, array $flyer, Role $role): array
    {
        if (($flyer['mode'] ?? '') === 'online') {
            $address = self::webAddress((string) ($flyer['online'] ?? ''));
            if ($address) {
                $event->event_url = mb_substr($address, 0, 500);
            }

            return ['online', null];
        }

        $name = (string) ($flyer['venue'] ?? '');
        $address1 = (string) ($flyer['address'] ?? '');
        if ($role->isVenue() || ($name === '' && $address1 === '')) {
            return [$role->isVenue() ? 'in_person' : null, null];
        }

        return ['in_person', ['name' => $name, 'address1' => $address1]];
    }

    /** A web address as the flyer's QR code reads it (resources/js/flyer-maker/flyer.js qrTarget()), or null. */
    private static function webAddress(string $text): ?string
    {
        $text = trim($text);
        if (preg_match('#^https?://\S+$#i', $text)) {
            return $text;
        }

        return preg_match('#^[a-z0-9-]+(\.[a-z0-9-]+)+(:\d+)?(/\S*)?$#i', $text) ? 'https://'.$text : null;
    }

    private static function saysFree(string $price): bool
    {
        $words = 'free|gratis|gratuit|gratuite|gratuito|gratuita|kostenlos|frei|libre|tasuta|bezplatno|бесплатно|חינם|مجاني|مجانا';

        return (bool) preg_match('/^[^\p{L}\p{N}]*('.$words.')(?![\p{L}\p{N}])/iu', $price)
            || (($amounts = self::amounts($price)) && max($amounts) == 0 && ! preg_match('/[1-9]/', $price));
    }

    /** The amounts a price names ("$15 advance, $20 at the door" is 15 and 20), at most two kept. */
    private static function amounts(string $price): array
    {
        // A comma before one or two digits is a decimal point ("12,50"), before three a thousands one.
        $plain = preg_replace(['/(\d),(\d{1,2})(?!\d)/', '/(\d)[,.](\d{3})(?!\d)/'], ['$1.$2', '$1$2'], $price);
        preg_match_all('/\d+(?:\.\d{1,2})?/', (string) $plain, $m);

        return array_values(array_filter(array_map('floatval', $m[0]), fn ($amount) => $amount < 10_000_000));
    }

    /** The currency a price is written in, when it says one; otherwise the event's own. */
    private static function currency(string $price, string $current): string
    {
        $codes = MoneyUtils::currencyCodes();
        if (preg_match('/\b([A-Z]{3})\b/', $price, $m) && in_array($m[1], $codes, true)) {
            return $m[1];
        }
        foreach (['€' => 'EUR', '£' => 'GBP', '₪' => 'ILS', '₹' => 'INR'] as $symbol => $code) {
            if (str_contains($price, $symbol)) {
                return $code;
            }
        }
        if (str_contains($price, '$') && ! str_ends_with($current, 'D')) {
            return 'USD';
        }

        return $current;
    }

    private static function disk(): Filesystem
    {
        return Storage::disk(config('filesystems.default'));
    }
}
