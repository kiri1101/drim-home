<?php

declare(strict_types=1);

return [
    'rooms' => [
        [
            'name' => 'Annonces',
            'title' => 'Vous cherchez un logement.',
            'text' => 'Dites-nous le quartier et le budget. Les annonces arrivent avec leurs photos et la carte.',
            'operations' => [
                ['method' => 'GET', 'path' => '/listings', 'does' => 'Parcourir les annonces en ligne'],
                ['method' => 'GET', 'path' => '/listings/{listing}', 'does' => 'Voir une annonce'],
                ['method' => 'GET', 'path' => '/listings/map', 'does' => 'Placer les annonces sur la carte'],
            ],
        ],
        [
            'name' => 'Visites',
            'title' => 'Vous voulez le voir de vos yeux.',
            'text' => 'Choisissez un moment. L’agent reçoit votre demande et vous répond.',
            'operations' => [
                ['method' => 'POST', 'path' => '/visits', 'does' => 'Demander une visite'],
                ['method' => 'POST', 'path' => '/visits/{visit}/accept', 'does' => 'Accepter une demande'],
                ['method' => 'POST', 'path' => '/reviews', 'does' => 'Donner son avis après la visite'],
            ],
        ],
        [
            'name' => 'Messages',
            'title' => 'Vous avez une question.',
            'text' => 'Écrivez à l’agent sans quitter DrymHome, avant ou après la visite.',
            'operations' => [
                ['method' => 'POST', 'path' => '/conversations', 'does' => 'Ouvrir une conversation'],
                ['method' => 'POST', 'path' => '/conversations/{conversation}/messages', 'does' => 'Envoyer un message'],
                ['method' => 'GET', 'path' => '/conversations', 'does' => 'Relire ses échanges'],
            ],
        ],
        [
            'name' => 'Comptes',
            'title' => 'Vous êtes de retour.',
            'text' => 'Connectez-vous et retrouvez vos favoris et vos recherches là où vous les avez laissés.',
            'operations' => [
                ['method' => 'POST', 'path' => '/auth/login', 'does' => 'Se connecter'],
                ['method' => 'GET', 'path' => '/saved-listings', 'does' => 'Retrouver ses favoris'],
                ['method' => 'PATCH', 'path' => '/profile', 'does' => 'Mettre à jour son profil'],
            ],
        ],
        [
            'name' => 'Abonnements',
            'title' => 'Vous êtes agent.',
            'text' => 'Choisissez la formule qui vous convient et suivez votre abonnement ici.',
            'operations' => [
                ['method' => 'GET', 'path' => '/plans', 'does' => 'Comparer les formules'],
                ['method' => 'POST', 'path' => '/subscriptions/{plan}/subscribe', 'does' => 'Prendre une formule'],
                ['method' => 'GET', 'path' => '/subscriptions/current', 'does' => 'Voir son abonnement'],
            ],
        ],
        [
            'name' => 'Documentation',
            'title' => 'Vous construisez avec nous.',
            'text' => 'Pour notre équipe, chaque adresse de l’API est décrite dans Swagger : ce qu’elle attend, ce qu’elle renvoie, et de quoi l’essayer.',
            'operations' => [
                ['method' => 'GET', 'path' => '/locations/tree', 'does' => 'Lister les villes et les quartiers'],
                ['method' => 'GET', 'path' => '/property-types', 'does' => 'Lister les types de logement'],
                ['method' => 'GET', 'path' => '/amenities', 'does' => 'Lister les équipements'],
            ],
        ],
    ],
];
