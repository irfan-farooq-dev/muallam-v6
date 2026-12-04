<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Instructor-led (dates, classes together) or self-paced (always open, own speed). Existing courses are instructor-led.
     */
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->string('delivery_mode', 20)->default('instructor_led')->after('course_category_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn('delivery_mode');
        });
    }
};
