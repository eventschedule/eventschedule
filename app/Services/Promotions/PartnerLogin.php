<?php

namespace App\Services\Promotions;

use App\Models\BoostPartner;
use Illuminate\Support\Carbon;

/** What a Facebook Login for Business gave: a token, whose it is, and what it reaches. */
final readonly class PartnerLogin
{
    public function __construct(
        public string $token,
        public string $metaUserId,
        public ?Carbon $expiresAt,
        /** @var array<int, array{id: string, name: string}> */
        public array $pages,
        /** @var array<int, array{id: string, name: string, currency: ?string}> */
        public array $adAccounts,
    ) {}

    /** Whether the Page and ad account a partner uses are among what this token reaches. */
    public function reaches(BoostPartner $partner): bool
    {
        return in_array((string) $partner->ad_account_id, array_column($this->adAccounts, 'id'), true)
            && in_array((string) $partner->page_id, array_column($this->pages, 'id'), true);
    }
}
