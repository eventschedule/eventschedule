<?php

namespace App\Support;

use App\Services\Docs\HelpPage;
use App\Services\Docs\HelpUtils;

/** Where the Help links of the page being drawn lead (HelpUtils holds the map). */
final class HelpLink
{
    private const CHOSEN = 'helpDocPath';

    /**
     * A page that knows better than its address which part of the guide it is: it names it here,
     * while it renders, and the layout's Help link (drawn after the page's body) follows it.
     */
    public static function useDoc(string $docPath): void
    {
        request()->attributes->set(self::CHOSEN, $docPath);
    }

    public static function url(): string
    {
        return HelpUtils::docUrl(self::page());
    }

    /** @return array<string, string> each section and row of the page that has a guide of its own */
    public static function anchorMap(): array
    {
        return HelpUtils::anchorMap(self::page());
    }

    private static function page(): HelpPage
    {
        $request = request();

        return new HelpPage($request->decodedPath(), $request->route('subdomain'), $request->attributes->get(self::CHOSEN));
    }
}
