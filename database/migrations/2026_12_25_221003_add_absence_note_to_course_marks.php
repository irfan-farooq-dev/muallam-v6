<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Why a student was absent, as written in the instructor's sheet ("SSI Visit", "Leave", "Ill").
     */
    public function up(): void
    {
        Schema::table('activity_submissions', function (Blueprint $table) {
            $table->string('absence_note')->nullable()->after('is_absent');
        });

        Schema::table('course_exam_marks', function (Blueprint $table) {
            $table->string('absence_note')->nullable()->after('is_absent');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('course_exam_marks', function (Blueprint $table) {
            $table->dropColumn('absence_note');
        });

        Schema::table('activity_submissions', function (Blueprint $table) {
            $table->dropColumn('absence_note');
        });
    }
};
