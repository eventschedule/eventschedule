<?php

namespace App\Utils;

use App\Services\Plans\PlatformCurrency;

class MoneyUtils
{
    /**
     * Zero-decimal currencies where Stripe amounts are in whole units (not cents).
     */
    private static $zeroDecimalCurrencies = [
        'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA',
        'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF',
    ];

    private static $displayCodeOverrides = [];

    private static $displaySymbols = [
        'ILS' => '₪',
        'USD' => '$',
        'EUR' => '€',
        'GBP' => '£',
        'JPY' => '¥',
        'ZAR' => 'R',
        'INR' => '₹',
        'AUD' => 'A$',
        'CAD' => 'C$',
        'BRL' => 'R$',
    ];

    public static function decimalsFor($currencyCode): int
    {
        if (! $currencyCode) {
            return 2;
        }

        return in_array(strtoupper($currencyCode), self::$zeroDecimalCurrencies) ? 0 : 2;
    }

    /**
     * Just the number half of format(): the currency's decimal places, a ',' thousands
     * separator, and a trailing '.00' dropped so a whole amount reads '119' not '119.00'.
     *
     * Split out so callers that render a bare figure next to their own currency wording
     * (the {discounted_price} / {original_price} template tokens) produce digits identical
     * to format()'s, instead of a raw float cast that would print '119.2' for 119.20.
     *
     * Not a byte-for-byte extraction. The (float) cast makes this fail quietly where
     * format() used to raise: null was deprecated and is now '0'; '' and 'abc' threw a
     * TypeError and are now '0'; and, the one worth watching, '12abc' becomes '12' while an
     * array or a Money-like object becomes '1'. Deliberate, since this is called from more
     * places now, but pass it a number - do not read it as a pure refactor.
     */
    public static function formatNumber($amount, $currencyCode, bool $keepCents = false): string
    {
        $decimals = self::decimalsFor($currencyCode);

        $formatted = number_format((float) $amount, $decimals, '.', ',');

        // A column of amounts (the Sales list) keeps every one at the currency's own places, so
        // $100.00 sits over $75.50 and the figures line up; everywhere else drops the '.00'.
        if (! $keepCents && $decimals === 2 && str_ends_with($formatted, '.00')) {
            $formatted = substr($formatted, 0, -3);
        }

        return $formatted;
    }

    public static function format($amount, $currencyCode, bool $keepCents = false)
    {
        // Null-safe, because plenty of callers read the code off a nullable relation
        // ($sale->event?->ticket_currency_code). Without this, strtoupper(null) is deprecated
        // on PHP 8.1 and the amount renders as a bare "120.50 " with no currency at all -
        // worse than the wrong symbol. USD matches what the columns default to.
        $upper = strtoupper((string) $currencyCode);

        if ($upper === '') {
            $upper = 'USD';
            $currencyCode = 'USD';
        }
        $formatted = self::formatNumber($amount, $upper, $keepCents);

        if (isset(self::$displaySymbols[$upper])) {
            return self::$displaySymbols[$upper].$formatted;
        }

        $displayCode = self::$displayCodeOverrides[$upper] ?? $currencyCode;

        return $formatted.' '.$displayCode;
    }

    /**
     * What format() decides by, for a page that formats a price in the browser as it is typed
     * (the event form's Tickets line): the symbols, and the currencies with no decimals.
     * Intl.NumberFormat would print "CA$20.00" or "20,00 €" where the server prints "C$20".
     */
    public static function displayRules(): array
    {
        return [
            'symbols' => self::$displaySymbols,
            'codes' => self::$displayCodeOverrides,
            'zero_decimal' => self::$zeroDecimalCurrencies,
        ];
    }

    /**
     * The glyph for a currency, for the few places that need a bare symbol next to a
     * number they format themselves (a budget input's label, a JS-driven counter).
     * Prefer format(), which puts the two together correctly.
     *
     * Falls back to the code itself, matching what format() does for a currency with
     * no glyph: "CHF", not a dollar sign that would name the wrong money.
     */
    public static function symbol(?string $currencyCode): string
    {
        $upper = strtoupper($currencyCode ?? '');

        if ($upper === '') {
            $upper = 'USD';
        }

        return self::$displaySymbols[$upper] ?? self::$displayCodeOverrides[$upper] ?? $upper;
    }

    /**
     * The currencies an owner may pick from, as {value, label} objects.
     *
     * Memoized: this file is otherwise re-read with a raw file_get_contents at every
     * call site, one of them inside a Blade view.
     */
    public static function currencies(): array
    {
        static $currencies = null;

        if ($currencies === null) {
            $json = @file_get_contents(base_path('storage/currencies.json'));
            $currencies = $json ? (json_decode($json) ?: []) : [];
        }

        return $currencies;
    }

    /** Just the codes, for validating a submitted currency. */
    public static function currencyCodes(): array
    {
        return array_column(self::currencies(), 'value');
    }

    public static function getSmallestUnitMultiplier($currencyCode)
    {
        return in_array(strtoupper($currencyCode), self::$zeroDecimalCurrencies) ? 1 : 100;
    }

    public static function getCurrencyForCountry($countryCode)
    {
        $map = [
            'AU' => 'AUD',
            'BR' => 'BRL',
            'GB' => 'GBP',
            'CA' => 'CAD',
            'CH' => 'CHF',
            'CZ' => 'CZK',
            'DK' => 'DKK',
            'HK' => 'HKD',
            'HU' => 'HUF',
            'IN' => 'INR',
            'JP' => 'JPY',
            'KR' => 'KRW',
            'MX' => 'MXN',
            'MY' => 'MYR',
            'IL' => 'ILS',
            'NO' => 'NOK',
            'NZ' => 'NZD',
            'PH' => 'PHP',
            'PL' => 'PLN',
            'RO' => 'RON',
            'SE' => 'SEK',
            'SG' => 'SGD',
            'TH' => 'THB',
            'TR' => 'TRY',
            'ZA' => 'ZAR',
            'ID' => 'IDR',
            // Eurozone
            'DE' => 'EUR',
            'FR' => 'EUR',
            'IT' => 'EUR',
            'ES' => 'EUR',
            'PT' => 'EUR',
            'NL' => 'EUR',
            'AT' => 'EUR',
            'BE' => 'EUR',
            'FI' => 'EUR',
            'IE' => 'EUR',
            'GR' => 'EUR',
            'LU' => 'EUR',
            'MT' => 'EUR',
            'CY' => 'EUR',
            'SK' => 'EUR',
            'SI' => 'EUR',
            'LV' => 'EUR',
            'LT' => 'EUR',
            'EE' => 'EUR',
            'HR' => 'EUR',
        ];

        // The installation's own currency, not a hardcoded USD: an operator whose schedules
        // never fill in a country still gets their money, and setting nothing keeps USD.
        return $map[strtoupper($countryCode ?? '')] ?? PlatformCurrency::code();
    }
}
