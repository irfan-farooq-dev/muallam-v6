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
            $table->string('degree_program', 150)->nullable()->after('gives_certificates');
            $table->string('batch', 50)->nullable()->after('degree_program');
            $table->unsignedTinyInteger('semester_number')->nullable()->after('batch');
            $table->string('class_section', 100)->nullable()->after('semester_number');
            $table->foreignId('duplicated_from_id')->nullable()->after('class_section')->constrained('courses')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('duplicated_from_id');
            $table->dropColumn(['degree_program', 'batch', 'semester_number', 'class_section']);
        });
    }
};
