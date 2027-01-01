<?php

namespace App\View\Accounts;

use App\Models\User;

/**
 * The sign-up page of a selfhost install (auth/register-selfhost), which is one of three things: the
 * setup wizard (the database, then the first account), the first account of an install that was
 * configured before its first page (the Docker image), or one more account where sign-up is open.
 */
final class SelfhostSignup
{
    /** The database is still to be connected, so the account is step 2 of 2. */
    public readonly bool $connectsDatabase;

    /** Whoever signs up now runs the site. */
    public readonly bool $isFirst;

    public function __construct()
    {
        $this->connectsDatabase = selfhost_needs_setup();
        // Short of a database there is nobody to count.
        $this->isFirst = $this->connectsDatabase || ! User::exists();
    }

    /** Settings cannot be saved, which stops the wizard before it touches the database. */
    public function envIsReadOnly(): bool
    {
        return $this->connectsDatabase && ! is_writable(base_path('.env'));
    }

    /** What the page's script needs (resources/js/pages/selfhost-signup.js). */
    public function forScript(?string $language): array
    {
        // The answers are read on this page, so they are asked for in its language.
        $lang = $language ? ['lang' => $language] : [];

        return [
            'language' => $language,
            'connectsDatabase' => $this->connectsDatabase,
            'urls' => [
                'login' => route('login'),
                'test' => route('app.test_database', $lang),
                'migrate' => route('sign_up.migrate', $lang),
            ],
            't' => [
                'building' => __('messages.setting_up_database'),
                'creating' => __('messages.setup_creating_account'),
                'expired' => __('messages.signup_page_expired'),
                'failed' => __('messages.setup_migration_failed'),
                'hasAccount' => __('messages.setup_email_has_account'),
                'interrupted' => __('messages.setup_migration_interrupted', ['button' => __('messages.setup_create_site')]),
                'notTested' => __('messages.setup_db_no_answer'),
                'taken' => __('messages.email_already_registered'),
                'tooMany' => __('messages.too_many_attempts'),
                'wrong' => __('messages.something_went_wrong'),
            ],
        ];
    }
}
