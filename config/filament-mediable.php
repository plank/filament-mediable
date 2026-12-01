<?php

use Plank\Mediable\Media;

return [
    'model' => Media::class,

    'disk' => null,

    'directory' => '',

    'metadata_fields' => [
        'title' => 'text',
    ],

    'locales' => null,

    'search_field' => 'title',

    'per_page' => 24,
];
