<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Photos of sample papers for an activity (the highest, an average and the lowest), kept for the course file.
     */
    public function up(): void
    {
        Schema::create('activity_sample_papers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_activity_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_roster_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->string('position', 10);
            $table->string('file_path', 500);
            $table->string('original_name');
            $table->string('mime_type', 100)->nullable();
            $table->timestamps();

            $table->index(['course_activity_id', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('activity_sample_papers');
    }
};
