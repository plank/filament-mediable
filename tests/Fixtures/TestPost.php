<?php

namespace Plank\FilamentMediable\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Plank\Mediable\Mediable;
use Plank\Mediable\MediableInterface;

class TestPost extends Model implements MediableInterface
{
    use Mediable;

    protected $table = 'posts';

    protected $guarded = ['id'];
}
