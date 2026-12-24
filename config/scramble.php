<?php

use Dedoc\Scramble\Http\Middleware\RestrictedDocsAccess;

return [
    'api_path' => 'api/v1',

    'api_domain' => null,

    'export_path' => 'api.json',

    'info' => [
        'version' => env('API_VERSION', '1.0.0'),

        'description' => 'Drim Home — trustworthy apartment search platform for Cameroon. Escrow-protected visits, verified agents, and real-time chat.',
    ],

    'ui' => [
        'title' => 'Drim Home API',

        'theme' => 'light',

        'hide_try_it' => false,

        'hide_schemas' => false,

        'logo' => '',

        'try_it_credentials_policy' => 'include',

        'layout' => 'responsive',
    ],

    'servers' => null,

    'enum_cases_description_strategy' => 'description',

    'enum_cases_names_strategy' => false,

    'flatten_deep_query_parameters' => true,

    'middleware' => array_filter([
        'web',
        ! in_array(env('APP_ENV', 'production'), ['local', 'testing']) ? 'auth' : null,
        RestrictedDocsAccess::class,
    ]),

    'extensions' => [],
];
