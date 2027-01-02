<?php

// What signing in says when it is refused. English has no file here: its words are Laravel's own
// (vendor/laravel/framework/src/Illuminate/Translation/lang/en/auth.php), which a language without
// one falls back to in silence. ValidationLanguageTest holds them.
return [
    'failed' => 'Aceste date nu corespund cu cele pe care le avem.',
    'password' => 'Parola este incorectă.',
    'throttle' => 'Prea multe încercări de conectare. Te rugăm să încerci din nou peste :seconds sec.',
];
