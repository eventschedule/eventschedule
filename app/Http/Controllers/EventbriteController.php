<?php

namespace App\Http\Controllers;

use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Actions\Schedules\AutoCurateEvent;
use App\Models\Event;
use App\Models\Role;
use App\Services\Imports\EventbriteService;
use App\Services\Imports\ImportRun;
use App\Services\Schedules\ScheduleCategories;
use App\Services\Storage\StoredFiles;
use App\Utils\MarkdownUtils;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EventbriteController extends Controller
{
    public function __construct(private SaveEvent $saveEvent) {}

    public function show(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            abort(403, __('messages.not_authorized'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isPro()) {
            abort(403, __('messages.not_authorized'));
        }

        ImportRun::begin($role);

        return view('event.import-eventbrite', [
            'role' => $role,
        ]);
    }

    public function connect(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isPro()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $request->validate([
            'token' => 'required|string|max:500',
        ]);

        try {
            $service = new EventbriteService($request->token);

            $me = $service->getMe();
            $userName = $me['name'] ?? ($me['first_name'] ?? '').' '.($me['last_name'] ?? '');
            $userName = trim($userName);

            if (empty($userName)) {
                $userName = $me['emails'][0]['email'] ?? __('messages.eventbrite_user');
            }

            $orgId = $me['organization_id'] ?? null;

            if (! $orgId && ! empty($me['id'])) {
                $orgs = $service->getOrganizations($me['id']);
                if (! empty($orgs)) {
                    $orgId = $orgs[0]['id'] ?? null;
                }
            }

            if (! $orgId) {
                return response()->json([
                    'error' => __('messages.eventbrite_no_organization'),
                ], 422);
            }

            $rawEvents = $service->getOrganizationEvents($orgId);

            if (empty($rawEvents)) {
                return response()->json([
                    'error' => __('messages.eventbrite_no_events'),
                ], 422);
            }

            $timezone = auth()->user()->timezone ?: 'UTC';
            $events = [];

            foreach ($rawEvents as $raw) {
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

                $events[] = [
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

            return response()->json([
                'user_name' => $userName,
                'events' => $events,
            ]);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'error' => __('messages.eventbrite_connection_failed'),
            ], 422);
        }
    }

    public function import(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isPro()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $request->validate([
            'token' => 'required|string|max:500',
            'eventbrite_id' => 'required|string|max:100',
            'name' => 'required|string|max:1000',
            'start_local' => 'nullable|string|max:30',
            'duration' => 'nullable|numeric|min:0|max:10080',
            'category_id' => ['nullable', 'integer', 'in:'.implode(',', collect((new ScheduleCategories($role))->getEventCategories())->pluck('id')->all() ?: array_keys(config('app.event_categories', [])))],
            'currency' => 'nullable|string|max:3',
            'image_url' => 'nullable|url|max:2048',
            'is_online' => 'nullable|boolean',
            'tickets' => 'nullable|array|max:50',
            'tickets.*.type' => 'required|string|max:255',
            'tickets.*.quantity' => 'nullable|integer|min:0',
            'tickets.*.price' => 'required|numeric|min:0',
            'venue' => 'nullable|array',
            'venue.name' => 'nullable|string|max:255',
            'venue.address1' => 'nullable|string|max:255',
            'venue.address2' => 'nullable|string|max:255',
            'venue.city' => 'nullable|string|max:100',
            'venue.state' => 'nullable|string|max:100',
            'venue.postal_code' => 'nullable|string|max:20',
            'venue.country_code' => 'nullable|string|max:2',
            'venue_id' => 'nullable|string|max:20',
        ]);

        try {
            $service = new EventbriteService($request->token);

            // Fetch full description
            $htmlDescription = $service->getEventDescription($request->eventbrite_id);
            $description = MarkdownUtils::convertHtmlToMarkdown($htmlDescription);

            // Download image if provided
            $imageFilename = null;
            if ($request->image_url) {
                $imageFilename = $service->downloadImage($request->image_url);
            }

            // Build event request data
            $eventData = [
                'name' => $request->name,
                'description' => $description,
                'starts_at' => $request->start_local,
                'duration' => $request->duration,
                'category_id' => $request->category_id,
                'tickets_enabled' => ! empty($request->tickets),
                'schedule_type' => 'once',
            ] + self::currencyOf($request);

            // Handle venue
            if ($request->venue_id) {
                $eventData['venue_id'] = $request->venue_id;
            } elseif ($request->venue) {
                $venueData = $request->venue;
                $eventData['venue_name'] = $venueData['name'] ?? null;
                $eventData['venue_address1'] = $venueData['address1'] ?? null;
                $eventData['venue_address2'] = $venueData['address2'] ?? null;
                $eventData['venue_city'] = $venueData['city'] ?? null;
                $eventData['venue_state'] = $venueData['state'] ?? null;
                $eventData['venue_postal_code'] = $venueData['postal_code'] ?? null;
                $eventData['venue_country_code'] = $venueData['country_code'] ?? null;
            }

            // Handle online events
            if ($request->is_online) {
                $eventData['registration_url'] = 'https://www.eventbrite.com/e/'.$request->eventbrite_id;
            }

            // Handle tickets
            if (! empty($request->tickets)) {
                $eventData['tickets'] = $request->tickets;
            }

            $eventRequest = new Request($eventData);
            $eventRequest->setUserResolver(function () {
                return auth()->user();
            });

            $event = $this->saveEvent->handle(SaveEventInput::fromRequest(
                $role, $eventRequest, null, false,
                importSource: Event::IMPORT_EVENTBRITE,
                importBatch: ImportRun::batch($role),
            ))->event;

            // Store downloaded image
            if ($imageFilename) {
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

            app(AutoCurateEvent::class)->handle($role, $event, auth()->user());

            // Get venue data for deduplication
            $venueData = null;
            $venue = $event->venue;
            if ($venue) {
                $venueData = $venue->toData();
            }

            return response()->json([
                'success' => true,
                'event' => [
                    'view_url' => $event->getGuestUrl($subdomain),
                    'edit_url' => route('event.edit', ['subdomain' => $subdomain, 'hash' => UrlUtils::encodeId($event->id)]),
                ],
                'venue' => $venueData,
            ]);
        } catch (ValidationException $e) {
            // A refusal with a reason the person can act on (the schedule's ticket preset cannot be
            // used, say), not a failure: said as it is, and not reported.
            if ($imageFilename) {
                @unlink(storage_path('app/temp').'/'.$imageFilename);
            }

            return response()->json([
                'error' => collect($e->errors())->flatten()->first() ?: __('messages.eventbrite_import_failed'),
            ], 422);
        } catch (\Exception $e) {
            if ($imageFilename) {
                @unlink(storage_path('app/temp').'/'.$imageFilename);
            }

            report($e);

            return response()->json([
                'error' => __('messages.eventbrite_import_failed'),
            ], 500);
        }
    }

    /**
     * The currency to save, only when Eventbrite sent one: a free event has none there, and
     * `events.ticket_currency_code` is NOT NULL with a USD default, so a null passed on refused
     * the whole save with a 500.
     */
    private static function currencyOf(Request $request): array
    {
        return $request->filled('currency') ? ['ticket_currency_code' => $request->currency] : [];
    }
}
