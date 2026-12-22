<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The class an activity was (or will be) held in, highlighted on the attendance sheet.
     */
    public function up(): void
    {
        Schema::table('course_activities', function (Blueprint $table) {
            $table->foreignId('course_class_session_id')->nullable()->after('course_section_id')->constrained()->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('course_activities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('course_class_session_id');
        });
    }
};
