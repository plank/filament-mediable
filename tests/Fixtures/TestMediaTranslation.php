<?php

namespace Plank\FilamentMediable\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

class TestMediaTranslation extends Model
{
    protected $table = 'media_translations';

    public $timestamps = false;

    protected $guarded = [];
}
