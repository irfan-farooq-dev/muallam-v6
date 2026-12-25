<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The day of an exam, when known.
     */
    public function up(): void
    {
        Schema::table('course_assessments', function (Blueprint $table) {
            $table->date('held_on')->nullable()->after('out_of');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('course_assessments', function (Blueprint $table) {
            $table->dropColumn('held_on');
        });
    }
};
