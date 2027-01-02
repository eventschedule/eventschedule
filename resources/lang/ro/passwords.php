<?php

// What resetting a password says. English has no file here: its words are Laravel's own
// (vendor/laravel/framework/src/Illuminate/Translation/lang/en/passwords.php), which a language without
// one falls back to in silence. ValidationLanguageTest holds them.
return [
    'reset' => 'Parola ta a fost resetată.',
    'sent' => 'Ți-am trimis prin e-mail linkul de resetare a parolei.',
    'throttled' => 'Te rugăm să aștepți puțin înainte de a încerca din nou.',
    'token' => 'Acest link de resetare a parolei este invalid sau a expirat. Cere unul nou.',
    'user' => 'Nu există niciun cont cu această adresă de e-mail.',
];
