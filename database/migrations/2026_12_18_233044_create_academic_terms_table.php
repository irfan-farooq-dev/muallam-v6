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
        Schema::create('academic_terms', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('institution', 150)->nullable();
            $table->date('classes_start_on');
            $table->date('classes_end_on');
            $table->timestamps();
        });

        Schema::create('academic_term_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_term_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('title', 200);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('blocks_classes')->default(false);
            $table->timestamps();

            $table->index(['academic_term_id', 'starts_on']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('academic_term_events');
        Schema::dropIfExists('academic_terms');
    }
};
