<?php

use Plank\Mediable\Media;

return [
    'model' => Media::class,

    'disk' => null,

    'directory' => '',

    'metadata_fields' => [
        'title' => 'text',
    ],

    'required_fields' => ['title'],

    'locales' => null,

    'search_field' => 'title',

    'per_page' => 24,
];
