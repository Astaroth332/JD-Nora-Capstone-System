<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement("ALTER TABLE appointments MODIFY COLUMN status ENUM('pending', 'confirmed', 'ongoing', 'cancelled', 'completed') NOT NULL DEFAULT 'pending'");

        DB::table('appointments')
            ->where('status', 'confirmed')
            ->whereNull('user_id')
            ->update(['status' => 'pending']);

        DB::table('appointments')
            ->where('status', 'confirmed')
            ->whereNotNull('user_id')
            ->update(['status' => 'ongoing']);

        DB::statement("ALTER TABLE appointments MODIFY COLUMN status ENUM('pending', 'ongoing', 'cancelled', 'completed') NOT NULL DEFAULT 'pending'");

        DB::statement("ALTER TABLE inquiries MODIFY COLUMN status ENUM('pending', 'ongoing', 'confirmed', 'quoted', 'cancelled', 'completed') NOT NULL DEFAULT 'pending'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement("ALTER TABLE appointments MODIFY COLUMN status ENUM('pending', 'confirmed', 'ongoing', 'cancelled', 'completed') NOT NULL DEFAULT 'confirmed'");

        DB::table('appointments')
            ->where('status', 'ongoing')
            ->update(['status' => 'confirmed']);

        DB::statement("ALTER TABLE appointments MODIFY COLUMN status ENUM('pending', 'confirmed', 'cancelled', 'completed') NOT NULL DEFAULT 'confirmed'");

        DB::table('inquiries')
            ->where('status', 'ongoing')
            ->update(['status' => 'confirmed']);

        DB::statement("ALTER TABLE inquiries MODIFY COLUMN status ENUM('pending', 'confirmed', 'quoted', 'cancelled', 'completed') NOT NULL DEFAULT 'pending'");
    }
};
