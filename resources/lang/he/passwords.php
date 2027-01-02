<?php

// What resetting a password says. English has no file here: its words are Laravel's own
// (vendor/laravel/framework/src/Illuminate/Translation/lang/en/passwords.php), which a language without
// one falls back to in silence. ValidationLanguageTest holds them.
return [
    'reset' => 'הסיסמה אופסה.',
    'sent' => 'שלחנו באימייל קישור לאיפוס הסיסמה.',
    'throttled' => 'צריך לחכות רגע לפני שמנסים שוב.',
    'token' => 'הקישור לאיפוס הסיסמה לא תקין או שפג תוקפו. אפשר לבקש קישור חדש.',
    'user' => 'אין חשבון עם כתובת האימייל הזו.',
];
