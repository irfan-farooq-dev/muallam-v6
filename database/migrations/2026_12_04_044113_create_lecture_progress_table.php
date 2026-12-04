<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lessons a student has marked as done, and where they were last, so they can pick up where they left off.
     */
    public function up(): void
    {
        Schema::create('lecture_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_enrollment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_lecture_id')->constrained()->cascadeOnDelete();
            $table->timestamp('completed_at');
            $table->timestamps();

            $table->unique(['course_enrollment_id', 'course_lecture_id']);
        });

        Schema::table('course_enrollments', function (Blueprint $table) {
            $table->foreignId('last_lecture_id')->nullable()->after('approved_by')->constrained('course_lectures')->nullOnDelete();
            $table->timestamp('last_studied_at')->nullable()->after('last_lecture_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('course_enrollments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('last_lecture_id');
            $table->dropColumn('last_studied_at');
        });

        Schema::dropIfExists('lecture_progress');
    }
};
