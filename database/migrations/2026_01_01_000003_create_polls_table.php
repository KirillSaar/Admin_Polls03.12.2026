<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('polls', function (Blueprint $table) {
            $table->id();
            // Категорию нельзя удалить, пока в ней есть опросы (в т.ч. удалённые мягко)
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 255);
            $table->text('description');
            $table->enum('status', ['draft', 'published', 'closed'])->default('draft');
            $table->dateTime('starts_at')->nullable(); // UTC
            $table->dateTime('ends_at')->nullable();   // UTC
            $table->timestamps();
            $table->softDeletes();

            $table->index('status');
            $table->index('title');
            $table->index('created_at');
            $table->index('deleted_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('polls');
    }
};
