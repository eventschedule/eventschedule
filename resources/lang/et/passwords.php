<?php

// What resetting a password says. English has no file here: its words are Laravel's own
// (vendor/laravel/framework/src/Illuminate/Translation/lang/en/passwords.php), which a language without
// one falls back to in silence. ValidationLanguageTest holds them.
return [
    'reset' => 'Sinu parool on lähtestatud.',
    'sent' => 'Saatsime sulle parooli lähtestamise lingi e-postiga.',
    'throttled' => 'Palun oota veidi, enne kui uuesti proovid.',
    'token' => 'See parooli lähtestamise link on vigane või aegunud. Küsi uus.',
    'user' => 'Selle e-posti aadressiga kontot ei ole.',
];
