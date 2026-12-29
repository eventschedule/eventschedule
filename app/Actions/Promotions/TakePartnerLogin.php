<?php

namespace App\Actions\Promotions;

use App\Models\BoostPartner;
use App\Services\Admin\AuditService;
use App\Services\Promotions\PartnerConnection;
use App\Services\Promotions\PartnerLogin;

/** A partner logged in with Facebook: the token of the connection it has, or of a new one. */
final class TakePartnerLogin
{
    public function __construct(private readonly CheckPartnerConnection $check) {}

    /** Null when the login is taken and a Page and ad account are still to be picked (ChoosePartnerAssets). */
    public function handle(BoostPartner $partner, PartnerLogin $login, int $userId): PartnerCheck|PartnerConnectionRefused|null
    {
        $token = [
            'meta_token' => $login->token,
            'meta_user_id' => $login->metaUserId,
            'meta_token_expires_at' => $login->expiresAt,
        ];

        // Logging in again over a login (a token near its expiry, or one Meta revoked) is a new
        // token for the same connection while it still reaches the Page and ad account in use: the
        // boosts on them keep running. Another pair can still be picked.
        if ($partner->connection_method === BoostPartner::METHOD_LOGIN && $partner->hasAssets() && $login->reaches($partner)) {
            $partner->forceFill($token)->save();
            AuditService::log(AuditService::BOOST_PARTNER_CONNECT, $userId, 'BoostPartner', $partner->id, null, ['method' => 'login', 'refreshed' => true]);

            return $this->check->handle($partner);
        }

        // Anything else is a new connection, which clears the Page and ad account: never while a
        // boost runs on the old ones, which would then be read and paused with a token that
        // cannot reach them (and, once another account is picked, abandoned while still running).
        if (PartnerConnection::hasLiveWork($partner)) {
            return PartnerConnectionRefused::BoostsRunning;
        }

        // No Page or ad account until the partner picks them from its own: the old IDs belonged to
        // another connection.
        $partner->forceFill($token + [
            'connection_method' => BoostPartner::METHOD_LOGIN,
            'page_id' => null,
            'ad_account_id' => null,
        ] + PartnerConnection::UNREAD)->save();
        AuditService::log(AuditService::BOOST_PARTNER_CONNECT, $userId, 'BoostPartner', $partner->id, null, ['method' => 'login']);

        return null;
    }
}
