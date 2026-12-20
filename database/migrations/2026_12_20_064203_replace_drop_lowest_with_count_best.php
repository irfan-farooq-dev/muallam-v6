<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sessional categories count "the best N" items (best 5 of the quizzes) instead of leaving out the lowest N,
     * so adding another quiz keeps the rule the same.
     */
    public function up(): void
    {
        Schema::table('course_assessments', function (Blueprint $table) {
            $table->unsignedTinyInteger('count_best')->nullable()->after('weigh_by_marks');
        });

        Schema::table('course_assessments', function (Blueprint $table) {
            $table->dropColumn('drop_lowest');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('course_assessments', function (Blueprint $table) {
            $table->unsignedTinyInteger('drop_lowest')->default(0)->after('weigh_by_marks');
        });

        Schema::table('course_assessments', function (Blueprint $table) {
            $table->dropColumn('count_best');
        });
    }
};
