<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interlink_tracks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->string('language', 8)->default('es');
            $table->string('slug', 120)->comment('Ej: laravel-base, laravel-livewire, laravel-inertia');
            $table->string('name');
            $table->text('description')->nullable();
            $table->foreignId('root_post_id')->nullable()->constrained('posts')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['category_id', 'language', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interlink_tracks');
    }
};
