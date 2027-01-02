<?php

// What signing in says when it is refused. English has no file here: its words are Laravel's own
// (vendor/laravel/framework/src/Illuminate/Translation/lang/en/auth.php), which a language without
// one falls back to in silence. ValidationLanguageTest holds them.
return [
    'failed' => 'הפרטים האלה לא תואמים לרשום אצלנו.',
    'password' => 'הסיסמה שגויה.',
    'throttle' => 'יותר מדי ניסיונות התחברות. אפשר לנסות שוב בעוד :seconds שניות.',
];
