<?php

// What resetting a password says. English has no file here: its words are Laravel's own
// (vendor/laravel/framework/src/Illuminate/Translation/lang/en/passwords.php), which a language without
// one falls back to in silence. ValidationLanguageTest holds them.
return [
    'reset' => 'Je wachtwoord is opnieuw ingesteld.',
    'sent' => 'We hebben je de link voor wachtwoordherstel gemaild.',
    'throttled' => 'Wacht even voordat je het opnieuw probeert.',
    'token' => 'Deze link voor wachtwoordherstel is ongeldig of verlopen. Vraag een nieuwe aan.',
    'user' => 'Er is geen account met dit e-mailadres.',
];
