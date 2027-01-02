<?php

// What resetting a password says. English has no file here: its words are Laravel's own
// (vendor/laravel/framework/src/Illuminate/Translation/lang/en/passwords.php), which a language without
// one falls back to in silence. ValidationLanguageTest holds them.
return [
    'reset' => 'تمت إعادة تعيين كلمة المرور.',
    'sent' => 'أرسلنا رابط إعادة تعيين كلمة المرور إلى بريدك الإلكتروني.',
    'throttled' => 'يرجى الانتظار قليلًا قبل المحاولة مرة أخرى.',
    'token' => 'رابط إعادة تعيين كلمة المرور غير صالح أو انتهت صلاحيته. اطلب رابطًا جديدًا.',
    'user' => 'لا يوجد حساب بهذا البريد الإلكتروني.',
];
