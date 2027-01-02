<?php

// What signing in says when it is refused. English has no file here: its words are Laravel's own
// (vendor/laravel/framework/src/Illuminate/Translation/lang/en/auth.php), which a language without
// one falls back to in silence. ValidationLanguageTest holds them.
return [
    'failed' => 'Need andmed ei ühti meie omadega.',
    'password' => 'Parool on vale.',
    'throttle' => 'Liiga palju sisselogimiskatseid. Palun proovi uuesti :seconds sekundi pärast.',
];
