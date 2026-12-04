<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Card payments for courses (Stripe Checkout, paid into Muallam's account). Each row keeps its own copy of the
     * course title, amounts and the instructor's share, so the record survives if the course or a member is deleted.
     */
    public function up(): void
    {
        Schema::create('course_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('instructor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('course_enrollment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('course_promo_code_id')->nullable()->constrained()->nullOnDelete();
            $table->string('course_title', 200);
            $table->string('promo_code', 30)->nullable();
            $table->string('provider', 20)->default('stripe');
            $table->string('provider_session_id')->nullable()->unique();
            $table->string('provider_payment_id')->nullable();
            $table->string('status', 20)->default('pending');
            $table->char('currency', 3);
            $table->decimal('list_amount', 10, 2);
            $table->decimal('discount_amount', 10, 2)->default(0);
            $table->decimal('amount', 10, 2);
            $table->decimal('commission_percent', 5, 2)->default(0);
            $table->decimal('platform_fee', 10, 2)->default(0);
            $table->decimal('instructor_amount', 10, 2)->default(0);
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('paid_out_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'paid_at']);
            $table->index(['instructor_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_payments');
    }
};
