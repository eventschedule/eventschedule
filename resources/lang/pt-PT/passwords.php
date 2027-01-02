<?php

// European Portuguese (Portugal): resources/lang/pt and what Portugal says differently, as
// messages.php beside it explains.
return array_replace(require __DIR__.'/../pt/passwords.php', function_exists('operator_lang_overrides') ? operator_lang_overrides('pt', 'passwords') : [], [
    'reset' => 'A palavra-passe foi redefinida.',
    'sent' => 'Enviámos por e-mail o link de redefinição de palavra-passe.',
    'token' => 'Este link de redefinição de palavra-passe é inválido ou expirou. Peça um novo.',
]);
