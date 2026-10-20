<?php

declare(strict_types=1);

/*
 * Sign-in messages (#223). `failed` never says whether the address has an
 * account: an unknown address and a wrong password must read the same.
 */
return [

    'failed' => 'Ces identifiants ne correspondent à aucun compte.',
    'password' => 'Le mot de passe est incorrect.',
    'throttle' => 'Trop de tentatives. Réessayez dans :seconds secondes.',

];
