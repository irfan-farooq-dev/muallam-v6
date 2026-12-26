<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Whether the student's marks sheet was emailed: queued, sent or failed, and when it was last sent.
     */
    public function up(): void
    {
        Schema::table('course_roster_entries', function (Blueprint $table) {
            $table->string('marks_email_status', 10)->nullable()->after('drop_reason');
            $table->timestamp('marks_emailed_at')->nullable()->after('marks_email_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('course_roster_entries', function (Blueprint $table) {
            $table->dropColumn(['marks_email_status', 'marks_emailed_at']);
        });
    }
};
