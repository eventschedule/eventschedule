<?php

// What signing in says when it is refused. English has no file here: its words are Laravel's own
// (vendor/laravel/framework/src/Illuminate/Translation/lang/en/auth.php), which a language without
// one falls back to in silence. ValidationLanguageTest holds them.
return [
    'failed' => 'Эти данные не совпадают с нашими.',
    'password' => 'Неверный пароль.',
    'throttle' => 'Слишком много попыток входа. Пожалуйста, попробуйте снова через :seconds сек.',
];
