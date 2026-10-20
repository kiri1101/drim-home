<?php

declare(strict_types=1);

/*
 * The account emails (#223), the first messages a new renter or agent gets.
 * Wording avoids gendered agreements ("toutes vos sessions ont été fermées",
 * never "vous avez été déconnecté"), because the reader's gender is unknown.
 */
return [

    'greeting' => 'Bonjour :name,',

    'verify_email' => [
        'subject' => 'Confirmez votre adresse e-mail DrymHome',
        'intro' => 'Confirmez cette adresse pour terminer la création de votre compte DrymHome.',
        'action' => 'Confirmer mon adresse',
        'expiry' => 'Ce lien est valable :minutes minutes.',
        'outro' => 'Si vous n’avez pas créé de compte DrymHome, vous n’avez rien à faire : le compte reste inutilisable tant que cette adresse n’est pas confirmée.',
    ],

    'reset_password' => [
        'subject' => 'Réinitialisez votre mot de passe DrymHome',
        'intro' => 'Nous avons reçu une demande de réinitialisation du mot de passe de votre compte DrymHome.',
        'action' => 'Choisir un nouveau mot de passe',
        'expiry' => 'Ce lien est valable :minutes minutes et ne peut servir qu’une fois.',
        'outro' => 'Si vous n’êtes pas à l’origine de cette demande, ignorez cet e-mail : votre mot de passe n’a pas changé.',
    ],

    'password_changed' => [
        'subject' => 'Votre mot de passe DrymHome a été modifié',
        'intro' => 'Le mot de passe de votre compte DrymHome vient d’être modifié, et toutes vos sessions ont été fermées.',
        'if_you' => 'Si c’est vous, vous n’avez rien à faire : reconnectez-vous avec votre nouveau mot de passe.',
        'if_not' => '**Si ce n’est pas vous**, réinitialisez votre mot de passe tout de suite et contactez-nous : quelqu’un d’autre a peut-être eu accès à cette boîte mail.',
    ],

    'confirm_email_change' => [
        'subject' => 'Confirmez votre nouvelle adresse e-mail DrymHome',
        'intro' => 'Vous avez demandé à utiliser cette adresse pour votre compte DrymHome. Confirmez-la pour terminer le changement.',
        'action' => 'Confirmer cette adresse',
        'expiry' => 'Ce lien est valable :minutes minutes.',
        'outro' => 'Tant que vous n’avez pas confirmé, votre compte garde son adresse actuelle et rien ne change.',
    ],

    'email_change_requested' => [
        'subject' => 'Changement d’adresse demandé sur votre compte DrymHome',
        'intro' => 'Quelqu’un a demandé à associer votre compte DrymHome à l’adresse :address.',
        'still' => 'Votre compte utilise toujours cette adresse. Le changement ne prend effet que si la nouvelle adresse est confirmée.',
        'action' => 'Ce n’était pas moi : annuler',
        'if_you' => 'Si c’est vous, vous n’avez rien à faire ici : confirmez depuis la nouvelle adresse.',
        'if_not' => 'Si ce n’est pas vous, annulez le changement puis changez votre mot de passe : quelqu’un d’autre est peut-être connecté à votre compte.',
    ],

];
