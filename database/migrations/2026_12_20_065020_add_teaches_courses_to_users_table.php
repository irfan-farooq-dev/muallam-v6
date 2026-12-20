<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Whether the member teaches courses (shows the Teaching menu). On for everyone who already has a course.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('teaches_courses')->default(false)->after('show_online_status');
        });

        DB::table('users')->whereIn('id', DB::table('courses')->select('instructor_id'))->update(['teaches_courses' => true]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('teaches_courses');
        });
    }
};
