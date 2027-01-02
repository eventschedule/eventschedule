<?php

// What signing in says when it is refused. English has no file here: its words are Laravel's own
// (vendor/laravel/framework/src/Illuminate/Translation/lang/en/auth.php), which a language without
// one falls back to in silence. ValidationLanguageTest holds them.
return [
    'failed' => 'بيانات الدخول هذه لا تطابق سجلاتنا.',
    'password' => 'كلمة المرور غير صحيحة.',
    'throttle' => 'عدد كبير جدًا من محاولات تسجيل الدخول. يرجى المحاولة مرة أخرى بعد :seconds ثانية.',
];
