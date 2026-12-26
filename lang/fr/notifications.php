<?php

declare(strict_types=1);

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

    'two_factor' => [
        'enabled' => [
            'subject' => 'La connexion en deux étapes est activée',
            'intro' => 'Votre compte administrateur DrymHome demande maintenant un code de votre téléphone à chaque connexion.',
        ],
        'reset' => [
            'subject' => 'La connexion en deux étapes a été remise à zéro',
            'intro' => 'La protection par code de votre compte administrateur DrymHome a été remise à zéro, et toutes vos sessions ont été fermées. Vous devrez l’activer de nouveau à la prochaine connexion.',
        ],
        'recovery_used' => [
            'subject' => 'Un code de secours a été utilisé',
            'intro' => 'Quelqu’un vient de se connecter à votre compte administrateur DrymHome avec un code de secours. Ce code ne fonctionnera plus.',
        ],
        'if_not' => '**Si ce n’est pas vous**, changez votre mot de passe tout de suite et prévenez le superadministrateur.',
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

    'promotion_started' => [
        'subject' => ':plan vous est offert jusqu’au :date',
        'unlimited' => 'Avec « :name », vous publiez autant d’annonces que vous voulez jusqu’au :date. Vous n’avez rien à payer.',
        'limited' => 'Avec « :name », vous pouvez avoir :limit annonces en ligne jusqu’au :date. Vous n’avez rien à payer.',
        'action' => 'Voir mes annonces',
    ],

    'plan_end' => [
        'ending' => [
            'subscription' => 'Votre abonnement :name se termine le :date.',
            'promotion' => '« :name » se termine le :date.',
            'offer' => 'Votre offre :name se termine le :date.',
        ],
        'ended' => [
            'subscription' => 'Votre abonnement :name s’est terminé le :date.',
            'promotion' => '« :name » s’est terminée le :date.',
            'offer' => 'Votre offre :name s’est terminée le :date.',
        ],
        'over' => [
            'subscription' => 'Votre abonnement :name est terminé.',
            'promotion' => '« :name » est terminée.',
            'offer' => 'Votre offre :name est terminée.',
        ],
        'choose_subject' => 'Choisissez les annonces à garder',
        'chosen_subject' => 'Votre choix d’annonces est enregistré',
        'last_call_subject' => 'Dernier jour pour choisir vos annonces',
        'none_kept_subject' => 'Vos annonces vont passer en brouillon',
        'unchanged_subject' => 'Rien ne change pour vos annonces',
        'online_until' => '{1} Votre annonce reste en ligne jusqu’au :date|[2,*] Vos :count annonces restent en ligne jusqu’au :date',
        'free_allows' => '{0} puis la formule gratuite n’en permet aucune.|[1,*] puis la formule gratuite en permet :count.',
        'days_left' => 'Il vous reste :days jours pour choisir. Sans choix de votre part, nous gardons les plus enregistrées, puis celles qui reçoivent le plus de demandes de visite.',
        'choice_saved' => 'Vous garderez :titles. Vous pouvez encore changer d’avis.',
        'tomorrow' => '{1} Demain, 1 de vos :live annonces passera en brouillon.|[2,*] Demain, :count de vos :live annonces passeront en brouillon.',
        'will_keep' => 'Nous garderons :titles.',
        'will_keep_unchosen' => 'Sans choix de votre part, nous garderons :titles.',
        'unchanged' => '{0} Votre compte passera ensuite à la formule gratuite.|{1} Votre annonce reste en ligne avec la formule gratuite.|[2,*] Vos :count annonces restent en ligne avec la formule gratuite.',
        'choose' => 'Choisir mes annonces',
        'change' => 'Changer mon choix',
    ],

    'listings_unpublished' => [
        'subject' => '{1} 1 annonce est passée en brouillon|[2,*] :count annonces sont passées en brouillon',
        'limit' => '{0} Votre formule ne permet aucune annonce en ligne.|{1} Votre formule permet 1 annonce en ligne.|[2,*] Votre formule permet :count annonces en ligne.',
        'kept' => '{0} Vous n’avez plus d’annonce en ligne.|{1} Vous gardez 1 annonce en ligne.|[2,*] Vous gardez :count annonces en ligne.',
        'drafted' => '{1} L’autre est dans vos brouillons et rien n’est supprimé.|[2,*] Les :count autres sont dans vos brouillons et rien n’est supprimé.',
        'all_drafted' => '{1} Votre annonce est dans vos brouillons et rien n’est supprimé.|[2,*] Vos :count annonces sont dans vos brouillons et rien n’est supprimé.',
        'action' => 'Voir mes brouillons',
    ],

];
