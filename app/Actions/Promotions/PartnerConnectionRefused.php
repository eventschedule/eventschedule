<?php

namespace App\Actions\Promotions;

/** Why a boost partner's connection was left as it is. */
enum PartnerConnectionRefused
{
    /** Another partner's Page or ad account, or the platform's own. */
    case HeldElsewhere;
    /** A boost runs on it, or is still being paused at Meta. */
    case BoostsRunning;
    /** Requests are waiting whose budgets were agreed in another currency. */
    case OtherCurrency;
    /** There is no Facebook login to pick a Page and ad account from. */
    case NoLogin;
    /** The platform has not set up what a shared Page and ad account are read with. */
    case NotConfigured;
}
