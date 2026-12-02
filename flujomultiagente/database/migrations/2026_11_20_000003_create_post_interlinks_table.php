<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_interlinks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->string('language', 8)->default('es');
            $table->string('track_slug', 120);
            $table->foreignId('prev_post_id')->nullable()->constrained('posts')->nullOnDelete();
            $table->foreignId('next_post_id')->nullable()->constrained('posts')->nullOnDelete();
            $table->text('prev_hook_text')->nullable();
            $table->text('next_hook_text')->nullable();
            $table->integer('sequence_order')->default(0);
            $table->string('status', 20)->default('draft')->comment('draft, approved');
            $table->timestamps();

            $table->unique(['post_id', 'category_id', 'track_slug', 'language']);
            $table->index(['category_id', 'track_slug', 'language', 'status']);
            $table->index('next_post_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_interlinks');
    }
};
