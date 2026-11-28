<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One topic in a section: an optional linked blog post (the instructor's own), meeting link and time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_lectures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_section_id')->constrained()->cascadeOnDelete();
            $table->foreignId('post_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->text('summary')->nullable();
            $table->string('meeting_url', 500)->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->boolean('is_free_preview')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['course_section_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_lectures');
    }
};
