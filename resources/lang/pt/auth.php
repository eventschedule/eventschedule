<?php

// What signing in says when it is refused. English has no file here: its words are Laravel's own
// (vendor/laravel/framework/src/Illuminate/Translation/lang/en/auth.php), which a language without
// one falls back to in silence. ValidationLanguageTest holds them.
return [
    'failed' => 'Estes dados não correspondem aos que temos.',
    'password' => 'A senha está incorreta.',
    'throttle' => 'Tentativas de login em excesso. Tente novamente em :seconds segundos.',
];
