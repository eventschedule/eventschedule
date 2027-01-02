<?php

// What signing in says when it is refused. English has no file here: its words are Laravel's own
// (vendor/laravel/framework/src/Illuminate/Translation/lang/en/auth.php), which a language without
// one falls back to in silence. ValidationLanguageTest holds them.
return [
    'failed' => 'Ces identifiants ne correspondent pas à ceux que nous avons.',
    'password' => 'Le mot de passe est incorrect.',
    'throttle' => 'Trop de tentatives de connexion. Veuillez réessayer dans :seconds secondes.',
];
