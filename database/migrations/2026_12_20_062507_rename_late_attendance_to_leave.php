<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Attendance "L" means leave (counted as absent), not late.
     */
    public function up(): void
    {
        DB::table('class_attendances')->where('status', 'late')->update(['status' => 'leave']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('class_attendances')->where('status', 'leave')->update(['status' => 'late']);
    }
};
