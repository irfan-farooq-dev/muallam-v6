<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether posts are shared: one row per use of a public post's share buttons (which button and when, not by whom),
 * and the site a logged view came from ("Facebook", "Google").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_share_clicks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 20);
            $table->timestamp('shared_at')->index();
        });

        Schema::table('post_views', function (Blueprint $table) {
            $table->string('source', 100)->nullable()->after('country_code');
        });
    }

    public function down(): void
    {
        Schema::table('post_views', function (Blueprint $table) {
            $table->dropColumn('source');
        });

        Schema::dropIfExists('post_share_clicks');
    }
};
