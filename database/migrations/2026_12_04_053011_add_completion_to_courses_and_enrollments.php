<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->boolean('gives_certificates')->default(true)->after('pass_mark');
        });

        Schema::table('course_enrollments', function (Blueprint $table) {
            $table->timestamp('completed_at')->nullable()->after('last_studied_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('course_enrollments', function (Blueprint $table) {
            $table->dropColumn('completed_at');
        });

        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn('gives_certificates');
        });
    }
};
