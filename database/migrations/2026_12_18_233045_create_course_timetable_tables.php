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
            $table->foreignId('academic_term_id')->nullable()->after('class_section')->constrained()->nullOnDelete();
        });

        Schema::create('course_timetable_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->string('room', 100)->nullable();
            $table->timestamps();
        });

        Schema::create('course_class_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_lecture_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('timetable_at')->nullable();
            $table->date('held_on');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->string('room', 100)->nullable();
            $table->string('status', 20)->default('scheduled');
            $table->boolean('cancelled_by_term')->default(false);
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->index(['course_id', 'held_on']);
            $table->unique(['course_id', 'timetable_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('course_class_sessions');
        Schema::dropIfExists('course_timetable_slots');

        Schema::table('courses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('academic_term_id');
        });
    }
};
