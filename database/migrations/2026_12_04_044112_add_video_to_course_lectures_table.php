<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A recorded lesson: a YouTube link (unlisted videos work) shown in the classroom, and its length in minutes.
     */
    public function up(): void
    {
        Schema::table('course_lectures', function (Blueprint $table) {
            $table->string('video_url', 500)->nullable()->after('summary');
            $table->unsignedSmallInteger('duration_minutes')->nullable()->after('video_url');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('course_lectures', function (Blueprint $table) {
            $table->dropColumn(['video_url', 'duration_minutes']);
        });
    }
};
