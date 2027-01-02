<?php

// What resetting a password says. English has no file here: its words are Laravel's own
// (vendor/laravel/framework/src/Illuminate/Translation/lang/en/passwords.php), which a language without
// one falls back to in silence. ValidationLanguageTest holds them.
return [
    'reset' => 'Tu contraseña se ha restablecido.',
    'sent' => 'Te hemos enviado por correo el enlace para restablecer la contraseña.',
    'throttled' => 'Espera un momento antes de volver a intentarlo.',
    'token' => 'Este enlace para restablecer la contraseña no es válido o ha caducado. Pide uno nuevo.',
    'user' => 'No hay ninguna cuenta con esa dirección de correo.',
];
