<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Marks imported from the instructor's sheet: "Absent" is kept apart from a mark of 0, exams keep their marks
     * per CLO, new marks stay hidden until the instructor shows them, and one part of the marks scheme can count
     * several activity types ("Lab, Assignment").
     */
    public function up(): void
    {
        Schema::table('activity_submissions', function (Blueprint $table) {
            $table->boolean('is_absent')->default(false)->after('obtained_marks');
        });

        Schema::table('course_activities', function (Blueprint $table) {
            $table->boolean('marks_hidden')->default(false)->after('is_published');
        });

        Schema::table('course_assessments', function (Blueprint $table) {
            $table->string('activity_type', 255)->nullable()->change();
            $table->json('breakdown')->nullable()->after('out_of');
            $table->boolean('marks_hidden')->default(false)->after('breakdown');
        });

        Schema::table('course_exam_marks', function (Blueprint $table) {
            $table->boolean('is_absent')->default(false)->after('obtained');
            $table->json('breakdown')->nullable()->after('is_absent');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('course_exam_marks', function (Blueprint $table) {
            $table->dropColumn(['is_absent', 'breakdown']);
        });

        Schema::table('course_assessments', function (Blueprint $table) {
            $table->dropColumn(['breakdown', 'marks_hidden']);
        });

        Schema::table('course_activities', function (Blueprint $table) {
            $table->dropColumn('marks_hidden');
        });

        Schema::table('activity_submissions', function (Blueprint $table) {
            $table->dropColumn('is_absent');
        });
    }
};
