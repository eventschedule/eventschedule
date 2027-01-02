<?php

namespace App\View\Setups;

use App\Models\Role;
use App\Services\GuestPages\Aurora;
use App\Services\GuestPages\GuestTheme;

/**
 * What a schedule's own page is drawn with, for the small copy of it on a setup's page: the ground, the
 * inks, the accent and the light come from where the page itself takes them (layouts/app-guest), in the
 * mode its visitors get, so what somebody says yes to is what goes live.
 */
final class SetupLook
{
    /** @return array{mode: string, css: string, aurora: ?Aurora, font: string, fontCss: ?string} */
    public static function of(Role $role): array
    {
        $mode = GuestTheme::pageMode($role);
        $aurora = $role->background === 'aurora' ? Aurora::for($role) : null;
        $font = str_replace('_', ' ', (string) $role->font_family);
        $font = preg_match('/^[A-Za-z0-9 ]{1,60}$/D', $font) ? $font : 'Rubik';

        return [
            'mode' => $mode,
            'css' => GuestTheme::for($role)->drawnCss($mode, GuestTheme::pagePalette($role)).$aurora?->vars($mode),
            'aurora' => $aurora,
            'font' => $font,
            'fontCss' => $font === 'Rubik' ? null : font_stylesheet_url($font),
        ];
    }
}
