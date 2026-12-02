<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_ai_metadata', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $table->string('language', 8)->default('es')->index();
            $table->string('difficulty_level', 20)->nullable()->comment('basico, intermedio, avanzado');
            $table->json('prerequisites')->nullable();
            $table->json('key_concepts')->nullable();
            $table->text('learning_objective')->nullable();
            $table->string('content_hash', 64)->nullable()->index()->comment('SHA-256 de title + description + content');
            $table->timestamps();

            $table->unique(['post_id', 'language']);
            $table->index(['language', 'difficulty_level']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_ai_metadata');
    }
};
