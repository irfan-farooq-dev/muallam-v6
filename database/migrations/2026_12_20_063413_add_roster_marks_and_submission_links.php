<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * University classes: marks belong to a roster row (students who never sign up still get marks), and
     * activities can be handed in through an outside link such as a Google Form.
     */
    public function up(): void
    {
        Schema::table('activity_submissions', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change();
            $table->foreignId('course_roster_entry_id')->nullable()->after('user_id')->constrained()->cascadeOnDelete();
            $table->unique(['course_activity_id', 'course_roster_entry_id'], 'activity_submissions_activity_entry_unique');
        });

        Schema::table('course_activities', function (Blueprint $table) {
            $table->string('submission_link', 500)->nullable()->after('requires_submission');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('course_activities', function (Blueprint $table) {
            $table->dropColumn('submission_link');
        });

        Schema::table('activity_submissions', function (Blueprint $table) {
            $table->dropUnique('activity_submissions_activity_entry_unique');
            $table->dropConstrainedForeignId('course_roster_entry_id');
        });
    }
};
