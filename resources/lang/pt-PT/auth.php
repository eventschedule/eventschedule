<?php

// European Portuguese (Portugal): resources/lang/pt and what Portugal says differently, as
// messages.php beside it explains.
return array_replace(require __DIR__.'/../pt/auth.php', function_exists('operator_lang_overrides') ? operator_lang_overrides('pt', 'auth') : [], [
    'password' => 'A palavra-passe está incorreta.',
    'throttle' => 'Demasiadas tentativas de início de sessão. Tente novamente dentro de :seconds segundos.',
]);
