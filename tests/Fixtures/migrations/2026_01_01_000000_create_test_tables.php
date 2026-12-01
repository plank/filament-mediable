<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->string('disk', 32);
            $table->string('directory');
            $table->string('filename');
            $table->string('extension', 32);
            $table->string('mime_type', 128);
            $table->string('aggregate_type', 32);
            $table->unsignedInteger('size');
            $table->string('title')->nullable();
            $table->text('caption')->nullable();
            $table->string('variant_name')->nullable();
            $table->foreignId('original_media_id')->nullable();
            $table->timestamps();
        });

        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
            $table->timestamps();
        });

        Schema::create('mediables', function (Blueprint $table) {
            $table->foreignId('media_id');
            $table->morphs('mediable');
            $table->string('tag');
            $table->unsignedInteger('order');
        });

        Schema::create('media_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_media_id');
            $table->string('locale');
            $table->string('title');
            $table->string('alt')->nullable();
            $table->text('caption')->nullable();
            $table->unique(['test_media_id', 'locale']);
        });
    }
};
