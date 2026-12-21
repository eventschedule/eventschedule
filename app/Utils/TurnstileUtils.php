<?php

namespace App\Utils;

class TurnstileUtils
{
    /**
     * Check if Turnstile is enabled (both site_key and secret_key are set)
     */
    public static function isEnabled(): bool
    {
        $siteKey = config('services.turnstile.site_key');
        $secretKey = config('services.turnstile.secret_key');

        return ! empty($siteKey) && ! empty($secretKey);
    }

    /**
     * Check if Turnstile should be active for the current request.
     * Disabled on custom domains since the site key is registered for eventschedule.com.
     */
    public static function isActiveForRequest(): bool
    {
        if (! self::isEnabled()) {
            return false;
        }

        if (request()->attributes->get('custom_domain_host')) {
            return false;
        }

        return true;
    }

    /**
     * Whether a schedule's newsletter sign-up asks for the challenge: wherever the install has
     * Turnstile, custom domains included (isActiveForRequest() leaves those out). A sign-up mails
     * whoever's address was typed, and two of the four schedules flooded in 2026-12 were on a domain
     * of their own.
     */
    public static function guardsSignups(): bool
    {
        return self::isEnabled();
    }

    /** The address of the challenge in a frame, or null where the page can draw its own widget. */
    public static function frameUrl(): ?string
    {
        return request()->attributes->get('custom_domain_host') ? app_url(route('turnstile.frame', ['embed' => 'true'], false)) : null;
    }

    /** The answer to a sign-up's challenge, from whichever host it was posted to. */
    public static function passesForSignup(mixed $token): bool
    {
        return in_array(self::signupOutcome($token), ['off', 'passed'], true);
    }

    /**
     * What became of a sign-up's challenge: 'off' (no challenge here), 'passed', 'no_token' (the
     * page sent no answer: the widget never ran, never finished, or a script posted the form
     * without it) or 'rejected' (Cloudflare refused the answer, or could not be asked). Counted per
     * schedule by RoleSubscriberController, because a refusal is otherwise invisible: from
     * 2026-12-08 confirmed sign-ups fell and nothing said whether people or bots were refused.
     */
    public static function signupOutcome(mixed $token): string
    {
        if (! self::guardsSignups() || config('app.is_testing')) {
            return 'off';
        }

        if (! is_string($token) || $token === '') {
            return 'no_token';
        }

        return self::verify($token) ? 'passed' : 'rejected';
    }

    /**
     * Get the site key for frontend use
     */
    public static function getSiteKey(): ?string
    {
        if (! self::isEnabled()) {
            return null;
        }

        return config('services.turnstile.site_key');
    }

    /**
     * Verify a Turnstile token with Cloudflare API
     *
     * @param  string|null  $token  The token from cf-turnstile-response
     * @param  string|null  $remoteIp  The user's IP address
     * @return bool True if verification passed, false otherwise
     */
    public static function verify(?string $token, ?string $remoteIp = null): bool
    {
        // If Turnstile is not enabled, allow the request through
        if (! self::isEnabled()) {
            return true;
        }

        // Empty token is invalid
        if (empty($token)) {
            return false;
        }

        $secretKey = config('services.turnstile.secret_key');
        $url = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

        $data = [
            'secret' => $secretKey,
            'response' => $token,
        ];

        if ($remoteIp) {
            $data['remoteip'] = $remoteIp;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($data),
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);

        // Handle cURL errors
        if ($response === false || $curlError) {
            \Log::warning('Turnstile API connection error', [
                'error' => $curlError,
                'http_code' => $httpCode,
            ]);

            return false;
        }

        // Parse response
        $result = json_decode($response, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            \Log::warning('Turnstile API invalid JSON response', [
                'http_code' => $httpCode,
            ]);

            return false;
        }

        // Check if verification succeeded
        if (isset($result['success']) && $result['success'] === true) {
            return true;
        }

        // Log error codes for debugging (without sensitive data)
        return false;
    }
}
