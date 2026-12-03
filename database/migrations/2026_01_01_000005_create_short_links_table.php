<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('short_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained('polls')->cascadeOnDelete();
            // Уникально во всей системе, включая удалённые ссылки (они удаляются мягко)
            $table->string('code', 32)->unique();
            $table->string('name', 64);
            $table->unsignedInteger('max_responses')->nullable();
            $table->dateTime('expires_at')->nullable(); // UTC
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('visits_count')->default(0);
            $table->unsignedInteger('responses_count')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        // Одноразовые токены формы: момент выдачи формы фиксирует сервер
        Schema::create('form_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('short_link_id')->constrained('short_links')->cascadeOnDelete();
            $table->char('token', 40)->unique();
            $table->dateTime('issued_at');
            $table->dateTime('used_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_tokens');
        Schema::dropIfExists('short_links');
    }
};
