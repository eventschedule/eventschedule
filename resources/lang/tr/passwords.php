<?php

// What resetting a password says. English has no file here: its words are Laravel's own
// (vendor/laravel/framework/src/Illuminate/Translation/lang/en/passwords.php), which a language without
// one falls back to in silence. ValidationLanguageTest holds them.
return [
    'reset' => 'Şifreniz sıfırlandı.',
    'sent' => 'Şifre sıfırlama bağlantısını e-postayla gönderdik.',
    'throttled' => 'Tekrar denemeden önce lütfen biraz bekleyin.',
    'token' => 'Bu şifre sıfırlama bağlantısı geçersiz veya süresi dolmuş. Yeni bir tane isteyin.',
    'user' => 'Bu e-posta adresiyle bir hesap yok.',
];
