<?php

namespace App\Actions\Promotions;

use App\Models\BoostPartner;
use App\Services\Promotions\BoostPartnerNotifier;

/**
 * Somebody took the app off their Facebook account, or asked Meta to have their data deleted: their
 * token goes. Their live boosts become "needs attention" and stop after the grace if the partner
 * does not log in again.
 */
final class ForgetMetaUser
{
    /** @param  bool  $andWho  a deletion: the Facebook id goes with the token */
    public function handle(string $metaUserId, bool $andWho): void
    {
        BoostPartner::where('meta_user_id', $metaUserId)->where('connection_method', BoostPartner::METHOD_LOGIN)->get()
            ->each(function (BoostPartner $partner) use ($andWho) {
                $partner->forceFill(['meta_token' => null] + ($andWho ? ['meta_user_id' => null] : []))->save();
                BoostPartnerNotifier::accessProblem($partner);
            });
    }
}
