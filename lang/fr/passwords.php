<?php

declare(strict_types=1);

/*
 * Password recovery messages (#223). `sent` is the same whether or not the
 * address has an account, so "forgot password" can't be used to find out.
 */
return [

    'reset' => 'Votre mot de passe a été modifié.',
    'sent' => 'Si un compte existe pour cette adresse, un lien vous a été envoyé.',
    'throttled' => 'Veuillez patienter avant de réessayer.',
    'token' => 'Ce lien de réinitialisation n’est plus valide.',
    'user' => 'Ce lien de réinitialisation n’est plus valide.',

];
