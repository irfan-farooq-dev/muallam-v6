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
            $table->string('join_email_domain', 100)->nullable()->after('join_code');
            $table->boolean('roster_only')->default(false)->after('join_email_domain');
        });

        Schema::create('course_roster_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('roll_number', 30);
            $table->string('name', 150);
            $table->string('email')->nullable();
            $table->date('dropped_on')->nullable();
            $table->string('drop_reason')->nullable();
            $table->timestamps();

            $table->unique(['course_id', 'roll_number']);
            $table->index(['course_id', 'email']);
            $table->index(['course_id', 'user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('course_roster_entries');

        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn(['join_email_domain', 'roster_only']);
        });
    }
};
