<?php

namespace App\Support;

use App\Models\Role;
use App\Models\Sale;
use Illuminate\Http\Request;

/** Reads which language a guest's form was sent from (Sale::guestReads() holds the rule). */
final class GuestLanguage
{
    public static function of(Request $request, ?Role $role): ?string
    {
        return Sale::guestReads($role, $request->input('lang'), $request->hasSession() && $request->session()->has('translate'));
    }
}
