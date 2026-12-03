<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Courses already running elsewhere (e.g. a university class): an end date, joining after classes start,
     * and an optional join code that makes the course invite-only.
     */
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->date('end_date')->nullable()->after('start_date');
            $table->boolean('allows_late_joining')->default(false)->after('end_date');
            $table->string('join_code', 12)->nullable()->after('allows_late_joining');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn(['end_date', 'allows_late_joining', 'join_code']);
        });
    }
};
