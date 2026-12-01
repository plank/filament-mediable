<?php

namespace Plank\FilamentMediable\Tests\Fixtures;

use Plank\Mediable\Media;

class PlainMedia extends Media
{
    protected $table = 'media';

    protected $attributes = [];

    protected $guarded = ['id'];
}
