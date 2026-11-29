<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How students pay for a paid course (bank account, JazzCash / Easypaisa number, ...) until online payments exist.
 * Shown only to signed-in members who are about to ask to join, and to students waiting for approval.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->text('payment_instructions')->nullable()->after('currency');
        });
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn('payment_instructions');
        });
    }
};
