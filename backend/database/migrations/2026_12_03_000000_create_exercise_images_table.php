<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exercise_images', function (Blueprint $table) {
            $table->id('exercise_image_id');
            $table->foreignId('exercise_id')->unique()->constrained('exercises', 'exercise_id')->cascadeOnDelete();
            $table->string('image_path');
            $table->text('source_url');
            $table->string('license_name');
            $table->text('license_url');
            $table->text('attribution')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exercise_images');
    }
};
