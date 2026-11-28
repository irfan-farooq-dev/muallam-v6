<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Files (stored privately, downloaded through a permission check) or links attached to a lecture.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lecture_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_lecture_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('kind', 10)->default('file');
            $table->string('file_path', 500)->nullable();
            $table->string('url', 500)->nullable();
            $table->string('original_name')->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lecture_materials');
    }
};
