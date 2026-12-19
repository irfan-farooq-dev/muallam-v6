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
            $table->boolean('results_visible')->default(false)->after('roster_only');
        });

        Schema::create('course_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('name', 50);
            $table->decimal('weight', 5, 2);
            $table->string('activity_type', 50)->nullable();
            $table->boolean('weigh_by_marks')->default(false);
            $table->unsignedTinyInteger('drop_lowest')->default(0);
            $table->decimal('out_of', 6, 2)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['course_id', 'sort_order']);
        });

        Schema::create('course_exam_marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_assessment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_roster_entry_id')->constrained()->cascadeOnDelete();
            $table->decimal('obtained', 6, 2);
            $table->timestamps();

            $table->unique(['course_assessment_id', 'course_roster_entry_id'], 'course_exam_marks_assessment_entry_unique');
            $table->index('course_roster_entry_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('course_exam_marks');
        Schema::dropIfExists('course_assessments');

        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn('results_visible');
        });
    }
};
