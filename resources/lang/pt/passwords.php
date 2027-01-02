<?php

// What resetting a password says. English has no file here: its words are Laravel's own
// (vendor/laravel/framework/src/Illuminate/Translation/lang/en/passwords.php), which a language without
// one falls back to in silence. ValidationLanguageTest holds them.
return [
    'reset' => 'A senha foi redefinida.',
    'sent' => 'Enviamos por e-mail o link de redefinição de senha.',
    'throttled' => 'Aguarde um momento antes de tentar novamente.',
    'token' => 'Este link de redefinição de senha é inválido ou expirou. Peça um novo.',
    'user' => 'Não há nenhuma conta com esse endereço de e-mail.',
];
