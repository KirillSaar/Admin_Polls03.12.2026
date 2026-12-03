<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained('polls')->cascadeOnDelete();
            $table->enum('type', ['single', 'multiple', 'scale', 'text']);
            $table->string('text', 255);
            $table->boolean('is_required')->default(true);
            $table->unsignedInteger('position');
            $table->unsignedTinyInteger('min_choices')->nullable(); // только multiple
            $table->unsignedTinyInteger('max_choices')->nullable(); // только multiple
            $table->unsignedTinyInteger('scale_max')->nullable();   // только scale: 5 или 10
            $table->timestamps();

            $table->index(['poll_id', 'position']);
        });

        Schema::create('question_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained('questions')->cascadeOnDelete();
            $table->string('text', 128);
            $table->unsignedInteger('position');
            $table->timestamps();

            // Коллация utf8mb4_unicode_ci — уникальность без учёта регистра
            $table->unique(['question_id', 'text']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_options');
        Schema::dropIfExists('questions');
    }
};
