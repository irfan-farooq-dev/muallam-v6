<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A manual (bank transfer) request remembers the promo code used and the amount the student was asked to pay.
     */
    public function up(): void
    {
        Schema::table('course_enrollments', function (Blueprint $table) {
            $table->foreignId('course_promo_code_id')->nullable()->after('currency')->constrained()->nullOnDelete();
            $table->decimal('amount_due', 10, 2)->nullable()->after('course_promo_code_id');
        });
    }

    public function down(): void
    {
        Schema::table('course_enrollments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('course_promo_code_id');
            $table->dropColumn('amount_due');
        });
    }
};
