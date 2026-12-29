<?php

namespace App\Actions\VendorMaps;

use App\Models\Event;

/** What the map's tab sent. Null is a setting it did not send, which stays. */
final readonly class VendorMapSettingsInput
{
    public function __construct(
        public ?string $kind = null,
        public ?bool $enabled = null,
        /** The event was sent: $event, or no event at all when that is null. */
        public bool $sendsEvent = false,
        public ?Event $event = null,
        /** Moving to another event, the owner chose to start fresh. */
        public bool $clearVendors = false,
    ) {}
}
