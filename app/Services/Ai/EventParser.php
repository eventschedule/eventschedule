<?php

namespace App\Services\Ai;

use App\Models\Event;
use App\Models\Role;
use App\Queries\Schedules\ScheduleConnections;
use App\Services\Admin\UsageTrackingService;
use App\Services\Links\WebAddresses;
use App\Services\Media\ImageUtils;
use App\Services\Outbound\LinkPreview;
use App\Services\Schedules\NameMatch;
use App\Services\Schedules\ScheduleCategories;
use App\Services\Schedules\ScheduleCustomFields;
use App\Services\Ticketing\ElsewherePrice;
use App\Services\Ticketing\ElsewhereSaleState;
use App\Services\Venues\StreetLine;
use App\Utils\CountryUtils;
use App\Utils\TextUtils;
use App\Utils\UrlUtils;
use Carbon\Carbon;

/**
 * Events read out of text or a picture (a flyer, a pasted post, a ticket page): the model's answer,
 * then matched against the schedules, venues, performers and events the install already has, and
 * an event's agenda read out of its description.
 */
final class EventParser
{
    /** Ticket links opened for one parse, for their destination and picture. */
    private const MAX_PREVIEWS = 10;

    /** Seconds one parse may spend opening them. */
    private const PREVIEW_SECONDS = 20;

    /**
     * Longest value each parseEvent() field can hold, taken from the column it ends up in.
     *
     * A field absent from this map targets a TEXT column and needs no ceiling: event_details ->
     * events.description, plus short_description and registration_url. category_name is the odd
     * one out at 100, not 255.
     */
    private const PARSED_MAX_LENGTH = [
        'event_name' => 255,              // events.name
        'event_name_en' => 255,           // events.name_en
        'event_short_name' => 255,        // feeds events.slug
        'event_short_name_en' => 255,
        'event_address' => 255,           // roles.address1
        'event_address_en' => 255,
        'event_city' => 255,              // roles.city
        'event_city_en' => 255,
        'event_state' => 255,             // roles.state
        'event_state_en' => 255,
        'event_postal_code' => 255,       // roles.postal_code
        'venue_name' => 255,              // roles.name
        'venue_name_en' => 255,           // roles.name_en
        'venue_email' => 255,             // roles.email
        'venue_website' => 255,           // roles.website
        'performer_name' => 255,
        'performer_name_en' => 255,
        'performer_email' => 255,
        'performer_website' => 255,
        'category_name' => 100,           // events.category_name
    ];

    /**
     * Options: 'prompt_footer' (a key of ai_prompts.event_parse, default 'footer'), 'timezone'
     * (the zone the parsed times are in, for the already-on-the-schedule hints),
     * 'default_registration_url' (used when the answer is a single event that names no link) and
     * 'drop_empty_rows' (discard rows with no event name instead of returning a blank event).
     */
    public static function parseEvent($role, $details, $file = null, array $options = [])
    {
        $imageData = null;
        $filename = null;

        if ($file) {
            // Check if this is a file created from image data (not a real uploaded file)
            $isFromImageData = $file->getClientOriginalName() === 'event_image.jpg' ||
                              $file->getClientOriginalName() === 'event_image.png' ||
                              $file->getClientOriginalName() === 'event_image.gif' ||
                              $file->getClientOriginalName() === 'event_image.webp';

            if ($isFromImageData) {
                // File was created from image data, so we can trust it
                $imageData = file_get_contents($file->getRealPath());
                $imageUrl = $file->getClientOriginalName();
                $detectedFormat = ImageUtils::detectImageFormat($imageData, $imageUrl);

                // Check if detected format is supported
                $allowedFormats = ['jpeg', 'jpg', 'png', 'gif', 'webp'];
                if (! in_array($detectedFormat, $allowedFormats)) {
                    $imageData = null;
                } else {
                    // Use the file directly since it's already a temporary file
                    $filename = $file->getRealPath();

                    // Validate that it's actually an image
                    $imageInfo = getimagesize($filename);
                    if ($imageInfo === false) {
                        $imageData = null;
                        $filename = null;
                    }
                }
            } else {
                // This is a real uploaded file, validate it
                ImageUtils::validateUploadedFile($file);

                // Read file content securely
                $imageData = file_get_contents($file->getRealPath());

                // Use ImageUtils to detect format and validate
                $imageUrl = $file->getClientOriginalName();
                $detectedFormat = ImageUtils::detectImageFormat($imageData, $imageUrl);

                // Check if detected format is supported
                $allowedFormats = ['jpeg', 'jpg', 'png', 'gif', 'webp'];
                if (! in_array($detectedFormat, $allowedFormats)) {
                    $imageData = null;
                } else {
                    // Generate secure filename with correct extension
                    $extension = ImageUtils::getImageExtension($detectedFormat);

                    // Use Laravel's storage directory instead of /tmp for security
                    $tempDir = storage_path('app/temp');
                    if (! is_dir($tempDir)) {
                        mkdir($tempDir, 0700, true);
                    }
                    $filename = $tempDir.'/event_'.strtolower(\Str::random(32)).'.'.$extension;

                    // Use move_uploaded_file for security. When it fails (a full disk, a temp
                    // directory that is not writable), the upload is answered as one that failed,
                    // as validateUploadedFile() answers it: carrying on read the image of a file
                    // that is not there, a ValueError no caller's catch sees, so an unhandled 500.
                    if (! move_uploaded_file($file->getRealPath(), $filename)) {
                        throw new \Exception('File upload failed');
                    }

                    // Validate that it's actually an image
                    $imageInfo = getimagesize($filename);
                    if ($imageInfo === false) {
                        unlink($filename); // Remove invalid file
                        $imageData = null;
                        $filename = null;
                    }
                }
            }
        }

        $schema = self::parseSchema($role);
        $fields = $schema['fields'];

        // Build prompt from fields
        $config = config('ai_prompts.event_parse');
        $prompt = str_replace(':source', $imageData ? 'image and ' : '', $config['base']);
        foreach ($fields as $field => $note) {
            $prompt .= $field.($note ? " ({$note})" : '').",\n";
        }
        // Add language preservation instruction
        if ($role->language_code && $role->language_code !== 'en') {
            $langName = Translator::languageName($role->language_code);
            $prompt .= "\nIMPORTANT: The input is in ".$langName.'. Keep event_name, short_description, event_details, event_address, event_city, event_state, venue_name, and performer_name in the original '.$langName.". Only the _en fields should contain English translations.\n";
        }

        $prompt .= $details;

        $now = Carbon::now(auth()->user() ? auth()->user()->timezone : 'UTC');
        $thisMonth = $now->format('M Y');
        $nextMonth = $now->copy()->addMonth()->format('M Y');

        $prompt .= str_replace(
            [':today', ':this_month', ':next_month'],
            [$now->format('M d, Y'), $thisMonth, $nextMonth],
            $config[$options['prompt_footer'] ?? 'footer'] ?? $config['footer']
        );

        // Model is resolved from config (services.google.gemini_content_model)
        $data = GeminiClient::sendRequest($prompt, $imageData);

        // Handle quota exceeded or other errors gracefully
        if ($data === null || empty($data)) {
            return [];
        }

        UsageTrackingService::track(UsageTrackingService::GEMINI_PARSE_EVENT, $role->id ?? 0);

        // A page read is told to answer [] when it lists no events, which reaches here as one
        // empty row. The request was made and is counted above; there is just nothing to show.
        if (! empty($options['drop_empty_rows'])) {
            $data = array_values(array_filter(
                $data,
                fn ($row) => is_array($row) && trim((string) ($row['event_name'] ?? '')) !== ''
            ));

            if (empty($data)) {
                return [];
            }
        }

        // A page that describes one event is that event's own link.
        if (! empty($options['default_registration_url']) && count($data) === 1
            && is_array($data[0]) && empty($data[0]['registration_url'])) {
            $data[0]['registration_url'] = $options['default_registration_url'];
        }

        return self::enrichParsedEvents($role, $data, [
            'schema' => $schema,
            'uploaded_image' => $imageData ? ['path' => $filename] : null,
            'timezone' => $options['timezone'] ?? null,
        ]);
    }

    /**
     * The fields the model is asked for, and the lists its answers are matched against.
     */
    private static function parseSchema($role): array
    {
        // Get available categories from the target schedule's effective list (custom + defaults).
        $roleCategories = (new ScheduleCategories($role))->getEventCategories();
        $categories = collect($roleCategories)->pluck('name', 'id')->all();
        if (empty($categories)) {
            $categories = config('app.event_categories', []);
        }
        $categoryNames = array_values($categories);
        $categoryIds = array_keys($categories);

        // Define fields and their descriptions
        $fields = [
            'event_name' => 'The event title, as short as possible while still clear. Do not add the date, time, venue, city, price or a promotional tagline unless they are part of the actual name, since those have their own fields',
            'event_name_en' => 'only if the event_name is not English',
            'event_short_name' => 'The shortest clear version of the event name, used to build the URL: usually 1 to 3 words, with no date, venue or filler words',
            'event_short_name_en' => 'English translation, only if the event_short_name is not English',
            'short_description' => 'A brief one-line summary of the event (max 200 characters)',
            'short_description_en' => 'English translation, only if the short_description is not English',
            'event_date_time' => 'YYYY-MM-DD HH:MM',
            'event_duration' => 'in hours',
            'event_details' => 'The event\'s full description as the page or text writes it: every paragraph about this event, in its own words and order, as markdown. Never summarise, shorten or rewrite. Leave out navigation, cookie and newsletter text, and other events',
            'event_address' => 'Only the street line: the building number and street name, and a unit or floor if given. Never include the city, state or region, postal code or country, which have their own fields',
            'event_address_en' => 'English translation, only if the event address is not English',
            'event_city' => '',
            'event_city_en' => 'English translation, only if the event city is not English',
            'event_state' => '',
            'event_state_en' => 'English translation, only if the event state is not English',
            'event_postal_code' => '',
            'event_country_code' => '2-letter ISO 3166-1 alpha-2 country code, lowercase (e.g. "il", "us")',
            'registration_url' => '',
            'ticket_price' => 'Price of admission (numeric value only, no currency symbol); the lowest price when several are given',
            'ticket_price_max' => 'Highest price, only when admission is a range or several prices (e.g. 80 for "60-80"); numeric value only, otherwise empty',
            'ticket_price_from' => 'yes only when the source gives a starting price with no top ("from £60", "£60+"), otherwise empty',
            'ticket_status' => 'sold_out, not_started, or empty when tickets are on sale or it is not said',
            'ticket_currency' => 'Currency code (e.g., USD, EUR, ILS) if price is mentioned',
            'venue_name' => '',
            'venue_name_en' => 'English translation, only if the venue name is not English',
            'venue_email' => '',
            'venue_website' => '',
            'performer_name' => '',
            'performer_name_en' => 'English translation, only if the performer name is not English',
            'performer_email' => '',
            'performer_website' => '',
            'category_name' => 'Choose the most appropriate category from: '.implode(', ', $categoryNames),
        ];

        // Add custom fields defined at the schedule level
        $eventCustomFields = (new ScheduleCustomFields($role))->getEventCustomFields();
        $customFieldKeys = [];
        foreach ($eventCustomFields as $fieldKey => $fieldConfig) {
            $customFieldKey = 'custom_field_'.$fieldKey;
            $customFieldKeys[$customFieldKey] = $fieldKey;
            $fieldType = $fieldConfig['type'] ?? 'string';
            // Use English name for AI prompts if available
            $fieldName = $fieldConfig['name_en'] ?? $fieldConfig['name'] ?? $fieldKey;
            $typeHint = '';

            if ($fieldType === 'switch') {
                $typeHint = 'yes or no';
            } elseif ($fieldType === 'date') {
                $typeHint = 'YYYY-MM-DD format';
            } elseif ($fieldType === 'dropdown' && ! empty($fieldConfig['options'])) {
                $typeHint = 'Choose from: '.($fieldConfig['options_en'] ?? $fieldConfig['options']);
            } elseif ($fieldType === 'multiselect' && ! empty($fieldConfig['options'])) {
                $typeHint = 'Choose one or more from: '.($fieldConfig['options_en'] ?? $fieldConfig['options']);
            }

            $hint = $fieldName;
            if ($typeHint) {
                $hint .= " ({$typeHint})";
            }
            if (! empty($fieldConfig['ai_prompt'])) {
                $hint .= ' - '.$fieldConfig['ai_prompt'];
            }
            $fields[$customFieldKey] = $hint;
        }

        return [
            'fields' => $fields,
            'categories' => $categories,
            'custom_field_keys' => $customFieldKeys,
            'event_custom_fields' => $eventCustomFields,
        ];
    }

    /**
     * Turn rows in the model's flat shape into what the import preview shows: defaults,
     * category and custom-field matching, the same-time merge, clamps, the registration link,
     * venue and talent matching, the date window and the already-on-the-schedule hints.
     *
     * Options:
     *  - 'source': 'ai' (the default) for rows the model wrote. Anything else ('ics', 'page',
     *    'google') marks rows read from a feed, a page's event data or a calendar. Those are
     *    already exact, so they skip the model's clean-up: no "**" stripping or ALL CAPS
     *    recasing, no same-time merge, no page fetch per link, and no date window (the reader
     *    has windowed them in the schedule's own zone).
     *  - 'timezone': the zone the rows' times are in. Defaults to the owner's, as it always has.
     *  - 'schema': parseSchema()'s result, to save recomputing it.
     *  - 'uploaded_image': ['path' => ...] when a flyer came with the request.
     */
    public static function enrichParsedEvents($role, array $data, array $options = []): array
    {
        $schema = $options['schema'] ?? self::parseSchema($role);
        $uploadedImage = $options['uploaded_image'] ?? null;
        $fromModel = ($options['source'] ?? 'ai') === 'ai';

        $data = self::cleanRows($data, $schema, $fromModel);
        $data = self::combineRows($data, $fromModel);
        $data = self::clampRows($data);
        $data = self::followTicketLinks($data, $fromModel);

        return self::matchRows($role, $data, $options, $uploadedImage, $fromModel);
    }

    /**
     * Each row's own clean-up: every field present, the model's stars and shouting undone, the
     * category, price, currency and performer read, and the answers to the custom fields.
     */
    private static function cleanRows(array $data, array $schema, bool $fromModel): array
    {
        $fields = $schema['fields'];
        $categories = $schema['categories'];
        $customFieldKeys = $schema['custom_field_keys'];
        $eventCustomFields = $schema['event_custom_fields'];

        foreach ($data as $key => $item) {

            foreach ($fields as $field => $note) {
                // Ensure all fields exist
                if (! isset($item[$field])) {
                    $data[$key][$field] = '';
                } elseif ($fromModel && is_string($item[$field])) {
                    $data[$key][$field] = trim($item[$field], '*');
                }

                // The model shouts; a feed that says "CA" or "DJ" means it.
                if ($fromModel && is_string($data[$key][$field]) && $data[$key][$field] == strtoupper($data[$key][$field])) {
                    $data[$key][$field] = $item[$field] = ucwords(strtolower($data[$key][$field]));
                }
            }

            $data[$key] = self::streetLineOnly($data[$key]);

            // Convert category name to category ID
            if (! empty($item['category_name'])) {
                $categoryName = trim($item['category_name']);
                $data[$key]['category_id'] = self::bestMatch($categories, $categoryName);
                unset($data[$key]['category_name']);
            }

            // Process ticket price - extract numeric values, a range ("60-80") into both ends
            $data[$key] = self::readTicketPrice($data[$key], $item);

            // The ticket status of an event sold elsewhere (ElsewhereSaleState), as the form stores it.
            unset($data[$key]['ticket_status']);
            if ($state = ElsewhereSaleState::fromSource($item['ticket_status'] ?? '')) {
                $data[$key]['external_sale_state'] = $state;
            }

            // Process ticket currency - normalize to uppercase code
            if (! empty($item['ticket_currency'])) {
                $currency = strtoupper(trim($item['ticket_currency']));
                // Keep only valid 3-letter currency codes
                if (preg_match('/^[A-Z]{3}$/', $currency)) {
                    $data[$key]['ticket_currency_code'] = $currency;
                }
                unset($data[$key]['ticket_currency']);
            }

            // Convert performer data to array format
            if (! empty($item['performer_name'])) {
                $data[$key]['performers'] = [[
                    'name' => $item['performer_name'],
                    'name_en' => $item['performer_name_en'] ?? '',
                    'email' => $item['performer_email'] ?? '',
                    'website' => $item['performer_website'] ?? '',
                ]];

                // Remove old single performer fields
                unset($data[$key]['performer_name']);
                unset($data[$key]['performer_name_en']);
                unset($data[$key]['performer_email']);
                unset($data[$key]['performer_website']);
            }

            // Process custom fields and convert to custom_field_values format
            if (! empty($customFieldKeys)) {
                $customFieldValues = [];
                foreach ($customFieldKeys as $customFieldKey => $originalKey) {
                    if (isset($item[$customFieldKey]) && $item[$customFieldKey] !== '') {
                        $value = $item[$customFieldKey];
                        $fieldConfig = $eventCustomFields[$originalKey] ?? [];

                        $value = self::customFieldValue($value, $fieldConfig);

                        if ($value !== null) {
                            $customFieldValues[$originalKey] = $value;
                        }
                    }
                    // Remove the raw custom_field_* key from the data
                    unset($data[$key][$customFieldKey]);
                }

                if (! empty($customFieldValues)) {
                    $data[$key]['custom_field_values'] = $customFieldValues;
                }
            }
        }

        return $data;
    }

    /**
     * The street field without the city, state, postal code and country that came in their own
     * fields (StreetLine), from every source: the model, a page's event data, a feed.
     */
    private static function streetLineOnly(array $row): array
    {
        $city = (string) ($row['event_city'] ?? '');
        $state = (string) ($row['event_state'] ?? '');
        $postal = (string) ($row['event_postal_code'] ?? '');
        $country = (string) ($row['event_country_code'] ?? '');

        // A postal code the source left in the street line, with its own field empty, moves there.
        if (trim($postal) === '' && is_string($row['event_address'] ?? null)
            && ($found = StreetLine::postalIn($row['event_address'], $city, $country)) !== null) {
            $row['event_postal_code'] = $postal = $found;
        }

        if (is_string($row['event_address'] ?? null)) {
            $row['event_address'] = StreetLine::strip($row['event_address'], $city, $state, $postal, $country);
        }

        // The English line may name the place in English or as written.
        if (is_string($row['event_address_en'] ?? null) && $row['event_address_en'] !== '') {
            $english = StreetLine::strip($row['event_address_en'], (string) ($row['event_city_en'] ?? '') ?: $city,
                (string) ($row['event_state_en'] ?? '') ?: $state, $postal, $country);
            $row['event_address_en'] = StreetLine::strip($english, $city, $state, $postal, $country);
        }

        return $row;
    }

    /**
     * The key of the choice a value names, as a category and a list answer are matched: the one it
     * is (ignoring case), then the first that holds it or that it holds, then the closest spelling
     * past 70%. Null when none is.
     */
    private static function bestMatch(array $choices, string $value)
    {
        foreach ($choices as $key => $choice) {
            if (strcasecmp($choice, $value) === 0) {
                return $key;
            }
        }

        foreach ($choices as $key => $choice) {
            if (stripos($choice, $value) !== false || stripos($value, $choice) !== false) {
                return $key;
            }
        }

        $bestKey = null;
        $bestScore = 0;

        foreach ($choices as $key => $choice) {
            similar_text(strtolower($choice), strtolower($value), $percent);
            if ($percent > $bestScore) {
                $bestScore = $percent;
                $bestKey = $key;
            }
        }

        return $bestScore > 70 ? $bestKey : null;
    }

    /**
     * A custom field's answer as it is stored: a switch as 1 or 0, and a list answer as the
     * choices it matches (bestMatch()), in the language the field was written in.
     * Null when a list answer matches none.
     */
    private static function customFieldValue($value, array $fieldConfig)
    {
        // Normalize switch values to 1/0
        if (($fieldConfig['type'] ?? '') === 'switch') {
            $value = in_array(strtolower($value), ['yes', 'true', '1', 'on']) ? '1' : '0';
        }

        // Fuzzy match dropdown values against allowed options
        if (($fieldConfig['type'] ?? '') === 'dropdown' && ! empty($fieldConfig['options'])) {
            $choices = array_map('trim', explode(',', $fieldConfig['options']));
            $matchOptions = $choices;
            if (! empty($fieldConfig['options_en'])) {
                $matchOptions = array_map('trim', explode(',', $fieldConfig['options_en']));
            }
            $matchedIndex = self::bestMatch($matchOptions, $value);

            // Map back to original language option
            $value = $matchedIndex !== null && isset($choices[$matchedIndex])
                ? $choices[$matchedIndex]
                : null;
        }

        // Fuzzy match multiselect values against allowed options
        if (($fieldConfig['type'] ?? '') === 'multiselect' && ! empty($fieldConfig['options'])) {
            $choices = array_map('trim', explode(',', $fieldConfig['options']));
            $matchOptions = $choices;
            if (! empty($fieldConfig['options_en'])) {
                $matchOptions = array_map('trim', explode(',', $fieldConfig['options_en']));
            }

            $inputValues = array_map('trim', explode(',', $value));
            $matchedValues = [];

            foreach ($inputValues as $inputVal) {
                if (empty($inputVal)) {
                    continue;
                }

                $matchedIndex = self::bestMatch($matchOptions, $inputVal);

                if ($matchedIndex !== null && isset($choices[$matchedIndex])) {
                    $matchedValues[] = $choices[$matchedIndex];
                }
            }

            $matchedValues = array_unique($matchedValues);
            $value = ! empty($matchedValues) ? implode(', ', $matchedValues) : null;
        }

        return $value;
    }

    /** The model's rows at one time and place as one event, with every performer they name. */
    private static function combineRows(array $data, bool $fromModel): array
    {
        // Combine events with same time and address
        $combinedData = [];
        foreach ($data as $index => $event) {
            // The model is told to split a bill into one row per performer, so its rows at one
            // time and place are one event. Two entries in a feed at the same time are two events.
            $key = $fromModel ? $event['event_date_time'].'|'.$event['event_address'] : 'row-'.$index;

            if (isset($combinedData[$key])) {
                // Add performer to existing event if not already present
                if (! empty($event['performers'])) {
                    foreach ($event['performers'] as $performer) {
                        $exists = false;
                        foreach ($combinedData[$key]['performers'] as $existingPerformer) {
                            if ($existingPerformer['name'] === $performer['name']) {
                                $exists = true;
                                break;
                            }
                        }
                        if (! $exists) {
                            $combinedData[$key]['performers'][] = $performer;
                        }
                    }
                }
            } else {
                // Initialize performers array if not set
                if (! isset($event['performers'])) {
                    $event['performers'] = [];
                }
                $combinedData[$key] = $event;
            }
        }

        $data = array_values($combinedData);

        return $data;
    }

    /** Every value cut to the column it is stored in. */
    private static function clampRows(array $data): array
    {
        // Nothing constrains how long a parsed value comes back, and most of these land in
        // varchar columns under a strict connection, where an over-long value is a QueryException
        // rather than a truncation - a 500 on the WhatsApp webhook, a dropped event in the curator
        // import cron. Clamp before the venue matching below, so what gets matched on is what gets
        // stored. No plausibility check here, unlike the translation guard: these fields are
        // extracted rather than translated, so there is no source string to weigh a length against.
        foreach ($data as $key => $item) {
            foreach (self::PARSED_MAX_LENGTH as $field => $maxLength) {
                if (isset($item[$field]) && is_string($item[$field])) {
                    $data[$key][$field] = TextUtils::clamp($item[$field], $maxLength);
                }
            }

            // Performers are their own roles rows, so their names hit roles.name / name_en.
            if (is_array($item['performers'] ?? null)) {
                foreach ($item['performers'] as $index => $performer) {
                    foreach (['name', 'name_en'] as $field) {
                        if (isset($performer[$field]) && is_string($performer[$field])) {
                            $data[$key]['performers'][$index][$field] = TextUtils::clamp($performer[$field], 255);
                        }
                    }
                }
            }
        }

        return $data;
    }

    /** Each row's ticket link unwrapped, and for the model's rows followed to where it lands. */
    private static function followTicketLinks(array $data, bool $fromModel): array
    {
        // Each ticket link is opened for where it leads and for its picture. One link is opened
        // once however many rows share it, and only so many links for so long: every one is a
        // page fetched while the person waits, one after another.
        $previews = [];
        $previewsUntil = microtime(true) + self::PREVIEW_SECONDS;

        foreach ($data as $key => $item) {
            // Check if the registration url is a redirect
            if (! empty($item['registration_url'])) {
                // Extract the destination from a Google/Facebook link shim. unwrapRedirect(), not
                // normalizeWebsiteUrl(): this is a ticket-sales link, where utm_* is the seller's
                // campaign attribution and stripping it would lose them the source of the sale.
                $item['registration_url'] = WebAddresses::unwrapRedirect($item['registration_url']);

                if ($fromModel) {
                    $link = $item['registration_url'];
                    if (! array_key_exists($link, $previews)) {
                        $previews[$link] = count($previews) < self::MAX_PREVIEWS && microtime(true) < $previewsUntil
                            ? LinkPreview::getUrlMetadata($link)
                            : ['redirect_url' => $link, 'image_path' => null];
                    }
                    $links = $previews[$link];
                    $data[$key]['registration_url'] = $links['redirect_url'];
                    $data[$key]['social_image'] = $links['image_path'];
                } else {
                    // One page fetch per row suits a flyer, not a hundred-event feed.
                    $data[$key]['registration_url'] = $item['registration_url'];
                }
            }
        }

        return $data;
    }

    /**
     * The flyer, the venue, the country and address the schedule gives, the performers, the date
     * window and what is already on the schedule, row by row.
     */
    private static function matchRows($role, array $data, array $options, $uploadedImage, bool $fromModel): array
    {
        foreach ($data as $key => $item) {
            if ($uploadedImage && empty($data[$key]['social_image'])) {
                $data[$key]['social_image'] = $uploadedImage['path'];
            }

            if ($role->isVenue()) {
                $data[$key]['venue_id'] = UrlUtils::encodeId($role->id);
                $data[$key]['event_address'] = $role->address1;
            } elseif (! empty($item['venue_name']) || ! empty($item['venue_name_en']) || ! empty($item['event_address'])) {
                $venue = self::matchVenue($role, $item);

                if ($venue) {
                    $data[$key]['venue_id'] = UrlUtils::encodeId($venue->id);
                    $data[$key]['venue_subdomain'] = $venue->subdomain;
                    $data[$key]['venue_url'] = $venue->getGuestUrl();
                    $data[$key]['matched_venue_name'] = $venue->name;
                    $user = auth()->user();
                    $data[$key]['venue_is_editable'] = ! $venue->isClaimed() ||
                        ($user && $venue->members()->where('user_id', $user->id)->exists());
                    // Same rule as the is_claimable flag on the venue dropdown entries, so an
                    // AI-matched venue nobody owns can be claimed straight from the match.
                    $data[$key]['venue_is_claimable'] = $venue->user_id === null;
                }
            }

            if ($role->isCurator()) {
                if (empty($item['event_country_code'])) {
                    $data[$key]['event_country_code'] = $role->country_code;
                }
            }

            // Default address fields from role if not parsed
            if (empty($data[$key]['event_address']) && ! empty($role->address1)) {
                $data[$key]['event_address'] = $role->address1;
            }
            if (empty($data[$key]['event_country_code']) && ! empty($role->country_code)) {
                $data[$key]['event_country_code'] = $role->country_code;
            }

            // Emit a normalized alpha-2 code so the import preview and any downstream picker
            // never receive an alpha-3 value (e.g. "ISR") that intl-tel-input would reject.
            if (! empty($data[$key]['event_country_code'])) {
                $data[$key]['event_country_code'] = CountryUtils::normalizeCountryCode($data[$key]['event_country_code']);
            }

            if ($role->isTalent()) {
                $data[$key]['talent_id'] = UrlUtils::encodeId($role->id);
            } elseif (! empty($item['performers'])) {
                // Get connected talent IDs once for all performers (needed for fallback)
                $connectedTalentIds = (new ScheduleConnections($role))->connectedRoleIds('talent');

                foreach ($item['performers'] as $index => $performer) {
                    $talent = self::matchTalent($role, $performer, $connectedTalentIds);

                    if ($talent) {
                        $data[$key]['performers'][$index]['talent_id'] = UrlUtils::encodeId($talent->id);
                    }
                }
            }

            if (! empty($item['event_date_time'])) {
                try {
                    $eventDate = Carbon::parse($item['event_date_time']);
                } catch (\Exception $e) {
                    $data[$key]['event_date_time'] = null;

                    continue;
                }
                if ($fromModel && ($eventDate->lt(now()->subDays(3)) || $eventDate->diffInMonths(now()) > 2)) {
                    $data[$key]['event_date_time'] = null;
                }
            }

            $data = self::withExistingEvent($data, $key, $item, $role, $options, $fromModel);
        }

        return $data;
    }

    /**
     * The venue a row names: one the person importing owns by that name, then one in its city
     * (and country) by name or address, then one the schedule is already connected to.
     */
    private static function matchVenue($role, array $item): ?Role
    {
        $venue = null;

        $normName = NameMatch::normalizeForMatch($item['venue_name'] ?? null);
        $normNameEn = NameMatch::normalizeForMatch($item['venue_name_en'] ?? null);
        $normCity = NameMatch::normalizeForMatch($item['event_city'] ?? null);
        $normAddress = NameMatch::normalizeForMatch($item['event_address'] ?? null);
        $normAddressEn = NameMatch::normalizeForMatch($item['event_address_en'] ?? null);
        // Normalize to lowercase ISO alpha-2 ("ISR" -> "il") so venue matching compares
        // against the alpha-2 values stored on existing venues and doesn't create duplicates.
        $countryCode = ! empty($item['event_country_code'])
            ? CountryUtils::normalizeCountryCode($item['event_country_code'])
            : ($role->country_code ? CountryUtils::normalizeCountryCode($role->country_code) : null);

        // First: if the importing user owns a venue with this name, that's the match.
        // No city/country needed - owner identity is the strongest signal.
        $authUser = auth()->user();
        if ($authUser && ($normName !== '' || $normNameEn !== '')) {
            $venue = $authUser->owner()
                ->where('roles.type', 'venue')
                ->where('roles.is_deleted', false)
                ->where(function ($q) use ($normName, $normNameEn) {
                    $q->when($normName !== '', function ($q2) use ($normName) {
                        $q2->where('roles.name_normalized', $normName);
                    })->when($normNameEn !== '', function ($q2) use ($normNameEn) {
                        $q2->orWhere('roles.name_en_normalized', $normNameEn);
                    });
                })
                ->withCount('events')
                ->orderBy('events_count', 'desc')
                ->orderBy('roles.id', 'asc')
                ->first();
        }

        // Next: Try stricter matching (requires city + name/address; country if available)
        if (! $venue && $normCity !== '') {
            $venue = Role::where('is_deleted', false)
                ->where('type', 'venue')
                ->when($countryCode, function ($q) use ($countryCode) {
                    $q->where('country_code', $countryCode);
                })
                ->where('city_normalized', $normCity)
                ->where(function ($query) use ($normName, $normNameEn, $normAddress, $normAddressEn) {
                    $query->where(function ($q) use ($normName, $normNameEn) {
                        $q->when($normName !== '', function ($q2) use ($normName) {
                            $q2->where('name_normalized', $normName);
                        })
                            ->when($normNameEn !== '', function ($q2) use ($normNameEn) {
                                $q2->orWhere('name_en_normalized', $normNameEn);
                            });
                    })
                        ->orWhere(function ($q) use ($normAddress, $normAddressEn) {
                            $q->when($normAddress !== '', function ($q2) use ($normAddress) {
                                $q2->where('address1_normalized', $normAddress);
                            })
                                ->when($normAddressEn !== '', function ($q2) use ($normAddressEn) {
                                    $q2->orWhere('address1_en_normalized', $normAddressEn);
                                });
                        });
                })
                ->withCount('events')
                ->orderByRaw('CASE WHEN email IS NOT NULL THEN 0 ELSE 1 END')
                ->orderBy('events_count', 'desc')
                ->orderBy('id', 'asc')
                ->first();
        }

        // Fallback: Try connected venues (normalized name or address match)
        if (! $venue && ($normName !== '' || $normNameEn !== '' || $normAddress !== '' || $normAddressEn !== '')) {
            $connectedVenueIds = (new ScheduleConnections($role))->connectedRoleIds('venue');

            if ($connectedVenueIds->isNotEmpty()) {
                $venue = Role::whereIn('id', $connectedVenueIds)
                    ->where(function ($query) use ($normName, $normNameEn, $normAddress, $normAddressEn) {
                        $query->when($normName !== '', function ($q) use ($normName) {
                            $q->where('name_normalized', $normName);
                        })
                            ->when($normNameEn !== '', function ($q) use ($normNameEn) {
                                $q->orWhere('name_en_normalized', $normNameEn);
                            })
                            ->when($normAddress !== '', function ($q) use ($normAddress) {
                                $q->orWhere('address1_normalized', $normAddress);
                            })
                            ->when($normAddressEn !== '', function ($q) use ($normAddressEn) {
                                $q->orWhere('address1_en_normalized', $normAddressEn);
                            });
                    })
                    ->withCount('events')
                    ->orderByRaw('CASE WHEN email IS NOT NULL THEN 0 ELSE 1 END')
                    ->orderBy('events_count', 'desc')
                    ->orderBy('id', 'asc')
                    ->first();
            }
        }

        return $venue;
    }

    /**
     * The performer schedule a name is: one by that name in the schedule's country (one with an
     * email first), then one the schedule is already connected to.
     */
    private static function matchTalent($role, array $performer, $connectedTalentIds): ?Role
    {
        $talent = null;

        // First: Try stricter matching (name + country, prefer with email)
        $talent = Role::where('is_deleted', false)
            ->where(function ($query) use ($performer) {
                $query->where('name', $performer['name'])
                    ->when(! empty($performer['name_en']), function ($q) use ($performer) {
                        $q->orWhere('name_en', $performer['name_en']);
                    });
            })
            ->where('type', 'talent')
            ->where('country_code', $role->country_code)
            ->orderByRaw('CASE WHEN email IS NOT NULL THEN 0 ELSE 1 END')
            ->orderBy('id', 'desc')
            ->first();

        // Fallback: Try connected talents (name match only)
        if (! $talent && $connectedTalentIds->isNotEmpty()) {
            $talent = Role::whereIn('id', $connectedTalentIds)
                ->where(function ($query) use ($performer) {
                    $query->where('name', $performer['name'])
                        ->when(! empty($performer['name_en']), function ($q) use ($performer) {
                            $q->orWhere('name_en', $performer['name_en']);
                        });
                })
                ->orderBy('id', 'desc')
                ->first();
        }

        return $talent;
    }

    /**
     * The event already on the schedule that a row is: the same link (and, for a feed, the same
     * start), or failing that one at the same start at the same address or with that performer.
     */
    private static function withExistingEvent(array $data, $key, array $item, $role, array $options, bool $fromModel): array
    {
        // Check if the event is already imported
        $eventUrl = null;
        $event = null;
        if ($fromModel) {
            $event = Event::where('registration_url', $item['registration_url'])
                ->upcomingOrOngoing()
                ->where('creator_role_id', $role->id)
                ->first();
        } elseif (! empty($item['registration_url']) && ! empty($item['event_date_time'])) {
            // Every date of a series in a feed carries the same link, so the link alone
            // would point each of them at the first.
            $event = Event::where('registration_url', $item['registration_url'])
                ->where('starts_at', Carbon::parse($item['event_date_time'], $options['timezone'] ?? $role->user->timezone)->setTimezone('UTC'))
                ->where('creator_role_id', $role->id)
                ->first();
        }
        if ($event) {
            $data[$key]['event_url'] = $event->getGuestUrl();
            $data[$key]['event_id'] = UrlUtils::encodeId($event->id);
            $data[$key]['is_curated'] = $role->isCurator() && $event->roles->contains($role->id);
        }

        // Check for similar events at the same time
        if (! $event && ! empty($item['event_date_time'])) {
            $timezone = $options['timezone'] ?? $role->user->timezone;
            $eventDate = Carbon::parse($item['event_date_time'], $timezone)->setTimezone('UTC');
            $query = Event::where('starts_at', $eventDate)
                ->upcomingOrOngoing()
                ->where('creator_role_id', $role->id);

            // Check for same venue address
            if (! empty($item['event_address'])) {
                $similarByAddress = (clone $query)
                    ->whereHas('roles', function ($q) use ($item) {
                        $q->where('type', 'venue')
                            ->where('address1', $item['event_address']);
                    })
                    ->first();

                if ($similarByAddress) {
                    $data[$key]['event_url'] = $similarByAddress->getGuestUrl();
                    $data[$key]['event_id'] = UrlUtils::encodeId($similarByAddress->id);
                }
            }

            // Check for same performer name
            if (! empty($item['performers'][0]['name']) && empty($data[$key]['event_url'])) {
                $similarByPerformer = (clone $query)
                    ->whereHas('roles', function ($q) use ($item) {
                        $q->where('type', 'talent')
                            ->where('name', 'like', '%'.$item['performers'][0]['name'].'%')
                            ->when(! empty($item['performers'][0]['name_en']), function ($q) use ($item) {
                                $q->orWhere('name', 'like', '%'.$item['performers'][0]['name_en'].'%');
                            });
                    })
                    ->first();

                if ($similarByPerformer) {
                    $data[$key]['event_url'] = $similarByPerformer->getGuestUrl();
                    $data[$key]['event_id'] = UrlUtils::encodeId($similarByPerformer->id);
                }
            }
        }

        return $data;
    }

    /**
     * The admission price of a parsed row as numbers. "$20", "20.00" and "20 USD" are 20; a range
     * ("60-80", "₪60 - ₪80", "60 to 80"), or a ticket_price_max the model answered, fills
     * ticket_price_max too, which is kept only above the price (App\Services\Ticketing\ElsewherePrice).
     * A starting price with no top ("from 60", "60+", or the model's ticket_price_from) sets
     * ticket_price_from.
     */
    private static function readTicketPrice(array $row, array $item): array
    {
        unset($row['ticket_price_max'], $row['ticket_price_from']);
        if (empty($item['ticket_price'])) {
            return $row;
        }

        $priceValue = (string) $item['ticket_price'];
        if (! preg_match('/[\d,.]+/', $priceValue, $matches)) {
            unset($row['ticket_price']);

            return $row;
        }
        $row['ticket_price'] = (float) str_replace(',', '', $matches[0]);

        $top = null;
        if (preg_match('/^\D*?[\d,.]+\s*\D{0,4}?\s*(?:-|\x{2013}|\x{2014}|~|to)\s*\D{0,4}?\s*([\d,.]+)/iu', $priceValue, $range)) {
            $top = (float) str_replace(',', '', $range[1]);
        } elseif (! empty($item['ticket_price_max']) && preg_match('/[\d,.]+/', (string) $item['ticket_price_max'], $topMatch)) {
            $top = (float) str_replace(',', '', $topMatch[0]);
        }
        if ($top !== null && $top > $row['ticket_price']) {
            $row['ticket_price_max'] = $top;
        } elseif ($row['ticket_price'] > 0) {
            // A starting price with no top: the model said so, or the price itself says "from 60"
            // or "60+". Kept only beside no top (App\Services\Ticketing\ElsewherePrice::settle()).
            $said = $item['ticket_price_from'] ?? '';
            if ($said === true || in_array(strtolower(trim((string) $said)), ['yes', 'true', '1'], true) || ElsewherePrice::saysFrom($priceValue)) {
                $row['ticket_price_from'] = true;
            }
        }

        return $row;
    }

    public static function parseEventParts($imageData = null, $textDescription = null, $aiPrompt = null, int $roleId = 0)
    {
        $config = config('ai_prompts.event_parts');
        $source = ($imageData && $textDescription) ? 'image and text' : ($imageData ? 'image' : 'text');
        $prompt = str_replace(':source', $source, $config['base']);

        if ($aiPrompt) {
            $prompt .= str_replace(':instructions', $aiPrompt, $config['additional_instructions']);
        }

        if ($textDescription) {
            $prompt .= str_replace(':text', $textDescription, $config['text_section']);
        }

        $data = GeminiClient::sendRequest($prompt, $imageData);

        if ($data === null || empty($data)) {
            return [];
        }

        UsageTrackingService::track(UsageTrackingService::GEMINI_PARSE_PARTS, $roleId);

        // Normalize: sendRequest wraps single objects in an array
        $parts = [];
        if (isset($data[0]) && is_array($data[0])) {
            if (isset($data[0]['name'])) {
                $parts = $data;
            } elseif (isset($data[0][0])) {
                $parts = $data[0];
            }
        }

        $normalized = [];
        foreach ($parts as $part) {
            if (! is_array($part) || empty($part['name'])) {
                continue;
            }
            $normalized[] = [
                'name' => trim($part['name']),
                'description' => ! empty($part['description']) ? trim($part['description']) : null,
                'start_time' => ! empty($part['start_time']) ? $part['start_time'] : null,
                'end_time' => ! empty($part['end_time']) ? $part['end_time'] : null,
            ];
        }

        return $normalized;
    }
}
