<?php

// What resetting a password says. English has no file here: its words are Laravel's own
// (vendor/laravel/framework/src/Illuminate/Translation/lang/en/passwords.php), which a language without
// one falls back to in silence. ValidationLanguageTest holds them.
return [
    'reset' => 'Votre mot de passe a été réinitialisé.',
    'sent' => 'Nous vous avons envoyé par e-mail le lien de réinitialisation du mot de passe.',
    'throttled' => 'Veuillez patienter un instant avant de réessayer.',
    'token' => 'Ce lien de réinitialisation du mot de passe est invalide ou a expiré. Demandez-en un nouveau.',
    'user' => 'Aucun compte n\'existe avec cette adresse e-mail.',
];
