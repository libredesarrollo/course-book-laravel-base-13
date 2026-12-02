<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interlink_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->string('track_slug', 120);
            $table->string('language', 8)->default('es');
            $table->json('config')->nullable()->comment('include_tag_id, exclude_tag_ids, root_post_id, auto_approve, post_types');
            $table->string('status', 20)->default('pending')->comment('pending, processing, completed, failed');
            $table->integer('total_posts')->default(0);
            $table->integer('processed_posts')->default(0);
            $table->string('current_step', 60)->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['category_id', 'track_slug', 'language', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interlink_runs');
    }
};
