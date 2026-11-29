<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Links that open a private or restricted post for anyone who also knows its code (e.g. sent on WhatsApp).
 * The code is stored encrypted so the owner can copy it again; an optional expiry ends the link, and the
 * reader can ask the owner for more time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_share_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->string('token', 64)->unique();
            $table->text('code');
            $table->string('channel', 20)->nullable();
            $table->string('recipient', 100)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('extension_requested_at')->nullable();
            $table->string('extension_message', 500)->nullable();
            $table->unsignedInteger('views_count')->default(0);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_share_links');
    }
};
