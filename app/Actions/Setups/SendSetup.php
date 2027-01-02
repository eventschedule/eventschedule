<?php

namespace App\Actions\Setups;

use App\Models\SetupRequest;
use App\Services\Setups\SetupCodes;
use App\Services\Setups\SetupUploads;
use Illuminate\Validation\ValidationException;

/**
 * Keeps what a visitor sent and mails the address its code. Nothing is read and no account is made:
 * that waits for the code (ConfirmSetup). Where the mail cannot go, nothing is kept.
 */
final class SendSetup
{
    public function __construct(private SetupCodes $codes) {}

    /** @throws ValidationException under `email`, when the address is not one we write to */
    public function run(SendSetupInput $input): SetupRequest
    {
        $pictures = SetupUploads::keep($input->pictures);

        try {
            $request = SetupRequest::create([
                'email' => strtolower(trim($input->email)),
                'words' => $input->words,
                'language_code' => $input->language,
                'timezone' => $input->timezone,
                'door' => $input->door,
                'address' => $input->address,
                'status' => SetupRequest::SENT,
                'pictures' => $pictures ?: null,
            ]);
        } catch (\Throwable $e) {
            SetupUploads::forget($pictures);
            throw $e;
        }

        try {
            $this->codes->send($request);
        } catch (\Throwable $e) {
            SetupUploads::forget($pictures);
            $request->delete();
            throw $e;
        }

        return $request;
    }
}
