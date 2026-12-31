<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Course feedback: one row per student and course. Instructors only ever see the answers; who sent them is for admins.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->boolean('feedback_open')->default(false)->after('results_visible');
            $table->string('feedback_token', 40)->nullable()->unique()->after('feedback_open');
            $table->string('feedback_email_domain', 100)->nullable()->after('feedback_token');
            $table->boolean('feedback_roster_only')->default(false)->after('feedback_email_domain');
        });

        Schema::create('course_feedback', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->string('respondent_key');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('course_roster_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email')->nullable();
            $table->boolean('is_from_link')->default(false);
            $table->json('answers');
            $table->timestamp('created_at')->nullable();

            $table->unique(['course_id', 'respondent_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_feedback');

        Schema::table('courses', function (Blueprint $table) {
            $table->dropUnique(['feedback_token']);
            $table->dropColumn(['feedback_open', 'feedback_token', 'feedback_email_domain', 'feedback_roster_only']);
        });
    }
};
