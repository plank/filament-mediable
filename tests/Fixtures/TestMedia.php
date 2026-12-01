<?php

namespace Plank\FilamentMediable\Tests\Fixtures;

use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use Plank\Mediable\Media;

/**
 * @property-read string|null $title
 * @property-read string|null $caption
 */
class TestMedia extends Media implements TranslatableContract
{
    use Translatable;

    protected $table = 'media';

    public $translatedAttributes = ['title', 'alt', 'caption'];

    protected $attributes = [];

    protected $guarded = ['id'];

    protected $with = ['translations'];

    public $translationModel = TestMediaTranslation::class;
}
