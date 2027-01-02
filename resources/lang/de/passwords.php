<?php

// What resetting a password says. English has no file here: its words are Laravel's own
// (vendor/laravel/framework/src/Illuminate/Translation/lang/en/passwords.php), which a language without
// one falls back to in silence. ValidationLanguageTest holds them.
return [
    'reset' => 'Dein Passwort wurde zurückgesetzt.',
    'sent' => 'Wir haben dir den Link zum Zurücksetzen des Passworts per E-Mail geschickt.',
    'throttled' => 'Bitte warte einen Moment, bevor du es erneut versuchst.',
    'token' => 'Dieser Link zum Zurücksetzen des Passworts ist ungültig oder abgelaufen. Fordere einen neuen an.',
    'user' => 'Zu dieser E-Mail-Adresse gibt es kein Konto.',
];
