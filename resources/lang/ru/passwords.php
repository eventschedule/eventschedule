<?php

// What resetting a password says. English has no file here: its words are Laravel's own
// (vendor/laravel/framework/src/Illuminate/Translation/lang/en/passwords.php), which a language without
// one falls back to in silence. ValidationLanguageTest holds them.
return [
    'reset' => 'Ваш пароль сброшен.',
    'sent' => 'Мы отправили вам ссылку для сброса пароля по электронной почте.',
    'throttled' => 'Пожалуйста, подождите немного, прежде чем пробовать снова.',
    'token' => 'Эта ссылка для сброса пароля недействительна или устарела. Запросите новую.',
    'user' => 'Аккаунта с таким адресом электронной почты нет.',
];
