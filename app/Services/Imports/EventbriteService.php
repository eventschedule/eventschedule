<?php

namespace App\Services\Imports;

use App\Models\Event;
use App\Services\Outbound\SafeFetch;
use App\Services\Storage\StoredFiles;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class EventbriteService
{
    protected string $baseUrl = 'https://www.eventbriteapi.com/v3';

    protected string $token;

    public function __construct(string $token)
    {
        $this->token = $token;
    }

    /**
     * Validate token and get current user info
     */
    public function getMe(): array
    {
        return $this->apiGet('users/me');
    }

    /**
     * Get all events for an organization with auto-pagination
     */
    public function getOrganizationEvents(string $orgId): array
    {
        $allEvents = [];
        $page = 1;
        $maxEvents = 500;

        do {
            $response = $this->apiGet("organizations/{$orgId}/events", [
                'expand' => 'venue,ticket_classes,logo',
                'page_size' => 50,
                'page' => $page,
            ]);

            $events = $response['events'] ?? [];
            $allEvents = array_merge($allEvents, $events);

            $hasMore = $response['pagination']['has_more_items'] ?? false;
            $page++;
        } while ($hasMore && count($allEvents) < $maxEvents && $page <= 20);

        return array_slice($allEvents, 0, $maxEvents);
    }

    /**
     * Get full HTML description for an event
     */
    public function getEventDescription(string $eventId): string
    {
        $response = $this->apiGet("events/{$eventId}/description");

        return $response['description'] ?? '';
    }

    /**
     * Download an image to temp storage
     */
    public function downloadImage(string $imageUrl): ?string
    {
        try {
            // SSRF-safe fetch: validates the URL, pins the connection to the vetted
            // IP (defeats DNS rebinding), and re-validates every redirect hop.
            $body = SafeFetch::safeFetch($imageUrl, 30);
            if ($body === null) {
                return null;
            }

            // Validate file size (5MB limit, matching LinkPreview::downloadImageSecurely)
            if (strlen($body) > 5 * 1024 * 1024) {
                return null;
            }

            // Validate the bytes are a real image of an allowed type. safeFetch does
            // not expose the Content-Type header, so the type check rides on the
            // decoded image's reported MIME (stronger than trusting the header).
            $info = getimagesizefromstring($body);
            if ($info === false || ! in_array($info['mime'] ?? '', ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
                return null;
            }

            $tempDir = storage_path('app/temp');
            if (! is_dir($tempDir)) {
                mkdir($tempDir, 0700, true);
            }

            $extension = strtolower(pathinfo(parse_url($imageUrl, PHP_URL_PATH), PATHINFO_EXTENSION) ?: 'jpg');
            if (! in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
                $extension = 'jpg';
            }
            $filename = 'eventbrite_'.uniqid().'.'.$extension;
            $path = $tempDir.'/'.$filename;

            file_put_contents($path, $body);

            return $filename;
        } catch (\Exception $e) {
            Log::error('Eventbrite: Failed to download image', [
                'url' => $imageUrl,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * One of the organisation's events as the import page lists it (EventbriteController::connect()):
     * its start on the importer's own clock, its length in hours, whether it is still to come (or,
     * for one a day long or more, still running), its ticket types, venue, picture and currency.
     */
    public static function pickerRow(array $raw, string $timezone): array
    {
        $startUtc = $raw['start']['utc'] ?? null;
        $endUtc = $raw['end']['utc'] ?? null;

        $startLocal = null;
        $duration = null;

        if ($startUtc) {
            $startCarbon = Carbon::parse($startUtc)->setTimezone($timezone);
            $startLocal = $startCarbon->format('Y-m-d H:i:s');

            if ($endUtc) {
                $endCarbon = Carbon::parse($endUtc)->setTimezone($timezone);
                $diffMinutes = $startCarbon->diffInMinutes($endCarbon);
                $duration = round($diffMinutes / 60, 2);
            }
        }

        $isUpcoming = false;
        if ($startUtc) {
            $isUpcoming = Carbon::parse($startUtc)->isFuture();
            if (! $isUpcoming && $duration && $duration >= 24) {
                $isUpcoming = Carbon::parse($startUtc)->addMinutes(Event::durationHoursToMinutes($duration))->isFuture();
            }
        }

        $tickets = [];
        foreach ($raw['ticket_classes'] ?? [] as $tc) {
            $price = 0;
            if (! ($tc['free'] ?? false) && isset($tc['cost']['major_value'])) {
                $price = (float) $tc['cost']['major_value'];
            }

            $tickets[] = [
                'type' => $tc['name'] ?? 'General Admission',
                'quantity' => $tc['quantity_total'] ?? null,
                'price' => $price,
                'description' => $tc['description'] ?? null,
            ];
        }

        $venue = null;
        if (! empty($raw['venue'])) {
            $v = $raw['venue'];
            $address = $v['address'] ?? [];
            $venue = [
                'name' => $v['name'] ?? null,
                'address1' => $address['address_1'] ?? null,
                'address2' => $address['address_2'] ?? null,
                'city' => $address['city'] ?? null,
                'state' => $address['region'] ?? null,
                'postal_code' => $address['postal_code'] ?? null,
                'country_code' => isset($address['country']) ? strtolower($address['country']) : null,
            ];
        }

        $imageUrl = null;
        if (! empty($raw['logo']['original']['url'])) {
            $imageUrl = $raw['logo']['original']['url'];
        } elseif (! empty($raw['logo']['url'])) {
            $imageUrl = $raw['logo']['url'];
        }

        $currency = $raw['currency'] ?? null;
        if ($currency) {
            $currency = strtoupper($currency);
        }

        $status = $raw['status'] ?? 'draft';

        return [
            'eventbrite_id' => $raw['id'],
            'name' => $raw['name']['text'] ?? 'Untitled Event',
            'start_utc' => $startUtc,
            'start_local' => $startLocal,
            'duration' => $duration,
            'status' => $status,
            'is_upcoming' => $isUpcoming,
            'image_url' => $imageUrl,
            'category_id' => EventbriteService::mapCategory($raw['category_id'] ?? null),
            'currency' => $currency,
            'tickets' => $tickets,
            'venue' => $venue,
            'is_online' => $raw['online_event'] ?? false,
        ];
    }

    /**
     * The picture downloadImage() left in storage/app/temp, kept as the imported event's flyer
     * (EventbriteController::import()). Only a file inside that folder is read, and it is removed
     * whether or not it could be stored.
     */
    public static function keepAsFlyer(Event $event, string $imageFilename): void
    {
        $tempDir = storage_path('app/temp');
        $imagePath = $tempDir.'/'.$imageFilename;
        $realPath = realpath($imagePath);
        if ($realPath && str_starts_with($realPath, realpath($tempDir).DIRECTORY_SEPARATOR) && file_exists($realPath)) {
            try {
                $file = new UploadedFile($realPath, basename($realPath));
                $filename = strtolower('flyer_'.Str::random(32).'.'.$file->getClientOriginalExtension());
                StoredFiles::store($file, $filename);

                $event->flyer_image_url = $filename;
                $event->save();
            } finally {
                @unlink($realPath);
            }
        }
    }

    /**
     * Map Eventbrite category ID to app category ID
     */
    public static function mapCategory(?string $eventbriteCategoryId): ?int
    {
        if (! $eventbriteCategoryId) {
            return null;
        }

        // Eventbrite category IDs mapped to app categories (1-12)
        $map = [
            '103' => 1,   // Music -> Art & Culture
            '105' => 1,   // Performing & Visual Arts -> Art & Culture
            '101' => 2,   // Business & Professional -> Business Networking
            '113' => 3,   // Community & Culture -> Community
            '104' => 4,   // Film, Media & Entertainment -> Concerts
            '110' => 5,   // Science & Technology -> Education
            '111' => 5,   // Travel & Outdoor -> Education
            '109' => 5,   // Hobbies & Special Interest -> Education
            '108' => 6,   // Food & Drink -> Food & Drink
            '107' => 7,   // Health & Wellness -> Health & Fitness
            '106' => 7,   // Sports & Fitness -> Health & Fitness
            '115' => 8,   // Family & Education -> Parties & Festivals
            '116' => 8,   // Seasonal & Holiday -> Parties & Festivals
            '114' => 9,   // Religion & Spirituality -> Personal Growth
            '102' => 10,  // Science & Tech -> Sports (fallback)
            '112' => 11,  // Charity & Causes -> Spirituality
            '199' => null, // Other
        ];

        return $map[$eventbriteCategoryId] ?? null;
    }

    /**
     * Get organizations for a user
     */
    public function getOrganizations(string $userId): array
    {
        $response = $this->apiGet("users/{$userId}/organizations");

        return $response['organizations'] ?? [];
    }

    /**
     * API GET request
     */
    protected function apiGet(string $endpoint, array $params = []): array
    {
        $response = Http::withToken($this->token)
            ->timeout(30)
            ->get("{$this->baseUrl}/{$endpoint}/", $params);

        if (! $response->successful()) {
            $error = $response->json('error_description', $response->json('error', 'Unknown error'));
            throw new \Exception($error);
        }

        return $response->json();
    }
}
