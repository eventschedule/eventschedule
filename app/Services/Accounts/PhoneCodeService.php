<?php

namespace App\Services\Accounts;

use App\Services\Messaging\SmsService;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The code a person asks for to prove a phone number is theirs: texting it, and checking it.
 *
 * Two roads. A +1 number goes through Twilio Verify where the install has a Verify service
 * (TWILIO_VERIFY_SID): US carriers drop a text from an ordinary number that no approved A2P 10DLC
 * campaign covers (30034), while Twilio answers "sent", so the person waited for a code that never
 * came. Verify texts from Twilio's own registered numbers, writes the code itself and checks it.
 * Every other number, and an install with no Verify service, gets our own code from our own number.
 *
 * Both are one value to the caller: send() returns what to keep, matches() reads it back. Our own
 * code is kept as itself, a Verify send as its sid (VE...).
 */
class PhoneCodeService
{
    private const VERIFICATION_SID = '/^VE[0-9a-fA-F]{32}$/';

    public static function usesVerify(string $phone): bool
    {
        return ! empty(config('services.twilio.verify_sid')) && str_starts_with(trim($phone), '+1');
    }

    /**
     * Text a code to this number. Returns what to keep for matches(), or null when nothing was
     * sent. A failed Verify send is never retried as a plain text: to a +1 number that text is
     * accepted by Twilio and dropped by the carrier, so it would read as sent.
     */
    public static function send(string $phone): ?string
    {
        if (! self::usesVerify($phone)) {
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

            return SmsService::sendSms($phone, __('messages.your_verification_code_is', ['code' => $code])) ? $code : null;
        }

        try {
            $response = self::verify()->post('Verifications', ['To' => trim($phone), 'Channel' => 'sms']);

            $sid = $response->json('sid');
            if ($response->successful() && is_string($sid) && preg_match(self::VERIFICATION_SID, $sid)) {
                return $sid;
            }

            // The status and Twilio's code only: its body repeats the number.
            Log::error('Twilio Verify send failed', [
                'status' => $response->status(),
                'code' => $response->json('code'),
            ]);
        } catch (\Exception $e) {
            Log::error('Twilio Verify send exception', ['error' => get_class($e)]);
        }

        return null;
    }

    /** Is this the code that was texted? $kept is what send() returned. */
    public static function matches(string $kept, string $code): bool
    {
        if (! preg_match(self::VERIFICATION_SID, $kept)) {
            return hash_equals($kept, $code);
        }

        try {
            $response = self::verify()->post('VerificationCheck', ['VerificationSid' => $kept, 'Code' => $code]);

            if ($response->successful()) {
                return $response->json('status') === 'approved';
            }

            // 404 is Twilio's word for a code that expired, was used or was guessed too often.
            if ($response->status() !== 404) {
                Log::error('Twilio Verify check failed', [
                    'status' => $response->status(),
                    'code' => $response->json('code'),
                ]);
            }
        } catch (\Exception $e) {
            Log::error('Twilio Verify check exception', ['error' => get_class($e)]);
        }

        return false;
    }

    private static function verify(): PendingRequest
    {
        return Http::withBasicAuth(config('services.twilio.sid'), config('services.twilio.token'))
            ->asForm()
            ->timeout(15)
            ->baseUrl('https://verify.twilio.com/v2/Services/'.config('services.twilio.verify_sid'));
    }
}
