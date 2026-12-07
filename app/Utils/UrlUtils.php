<?php

namespace App\Utils;

use Sqids\Sqids;

/**
 * The ids people see: every id in an address is encoded here (Sqids over an alphabet shuffled by
 * the app key) and decoded back, with the older base64 form still read (CLAUDE.md: "Always
 * encode IDs visible to users"). The rest of what this class held until lane 18 lives in
 * App\Services\Links, App\Services\Outbound, App\Services\Mail\UnsubscribeLinks and App\View\CancelButton.
 */
class UrlUtils
{
    private static ?Sqids $sqids = null;

    private static function getSqids(): Sqids
    {
        if (self::$sqids === null) {
            // Derive a deterministic alphabet from APP_KEY
            $key = config('app.key');
            $defaultAlphabet = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
            $chars = str_split($defaultAlphabet);

            // Use APP_KEY as seed for a deterministic shuffle
            $hash = hash('sha256', $key);
            for ($i = count($chars) - 1; $i > 0; $i--) {
                $j = hexdec(substr($hash, ($i * 2) % 60, 2)) % ($i + 1);
                [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
            }

            self::$sqids = new Sqids(implode('', $chars), 6);
        }

        return self::$sqids;
    }

    public static function encodeId($value)
    {
        if (! $value) {
            return null;
        }

        return self::getSqids()->encode([$value]);
    }

    public static function decodeId($value)
    {
        if (! $value) {
            return null;
        }

        // ?id[]=1 arrives as an array (and a posted file as an object), and Sqids::decode() is
        // typed string: a TypeError, so a 500 on any page that decodes an id from the request.
        if (! is_scalar($value)) {
            return null;
        }

        // An id that is all digits arrives as a number where it was an array key (tickets[256380]=1).
        $value = (string) $value;

        // Try Sqids decode first (verify round-trip to avoid false positives)
        $decoded = self::getSqids()->decode($value);
        if (! empty($decoded) && self::getSqids()->encode($decoded) === $value) {
            return $decoded[0];
        }

        // Fall back to legacy base64 method for backwards compatibility
        $id = base64_decode($value);
        if (is_numeric($id)) {
            return $id - 389278;
        }

        return null;
    }

    public static function decodeIdOrFail($value)
    {
        $decoded = self::decodeId($value);
        if ($decoded === null) {
            abort(404);
        }

        return $decoded;
    }
}
