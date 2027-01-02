<?php

// What resetting a password says. English has no file here: its words are Laravel's own
// (vendor/laravel/framework/src/Illuminate/Translation/lang/en/passwords.php), which a language without
// one falls back to in silence. ValidationLanguageTest holds them.
return [
    'reset' => 'La tua password è stata reimpostata.',
    'sent' => 'Ti abbiamo inviato via email il link per reimpostare la password.',
    'throttled' => 'Attendi un momento prima di riprovare.',
    'token' => 'Questo link per reimpostare la password non è valido o è scaduto. Richiedine uno nuovo.',
    'user' => 'Non esiste un account con questo indirizzo email.',
];
