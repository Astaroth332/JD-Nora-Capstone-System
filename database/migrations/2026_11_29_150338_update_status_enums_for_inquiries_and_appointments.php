<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('inquiries')
            ->whereIn('status', ['ongoing', 'quoted', 'completed'])
            ->update(['status' => 'confirmed']);

        DB::table('inquiries')
            ->where('status', 'pending')
            ->orderBy('id')
            ->each(function (object $inquiry): void {
                $statuses = DB::table('appointments')
                    ->where('inquiry_id', $inquiry->id)
                    ->pluck('status');

                if ($statuses->isEmpty()) {
                    return;
                }

                if ($statuses->every(fn (string $status): bool => $status === 'cancelled')) {
                    DB::table('inquiries')
                        ->where('id', $inquiry->id)
                        ->update(['status' => 'cancelled']);

                    return;
                }

                if (! $statuses->contains('unassigned')) {
                    DB::table('inquiries')
                        ->where('id', $inquiry->id)
                        ->update(['status' => 'confirmed']);
                }
            });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE inquiries MODIFY COLUMN status ENUM('pending', 'confirmed', 'cancelled') NOT NULL DEFAULT 'pending'");
            DB::statement("ALTER TABLE appointments MODIFY COLUMN status ENUM('unassigned', 'pending', 'ongoing', 'quoted', 'completed', 'cancelled') NOT NULL DEFAULT 'pending'");
        } else {
            Schema::table('inquiries', function (Blueprint $table): void {
                $table->string('status', 32)->default('pending')->change();
            });

            Schema::table('appointments', function (Blueprint $table): void {
                $table->string('status', 32)->default('pending')->change();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::table('appointments')
                ->where('status', 'quoted')
                ->update(['status' => 'completed']);

            DB::statement("ALTER TABLE appointments MODIFY COLUMN status ENUM('pending', 'ongoing', 'unassigned', 'cancelled', 'completed') NOT NULL DEFAULT 'pending'");
            DB::statement("ALTER TABLE inquiries MODIFY COLUMN status ENUM('pending', 'ongoing', 'confirmed', 'quoted', 'cancelled', 'completed') NOT NULL DEFAULT 'pending'");
        } else {
            Schema::table('inquiries', function (Blueprint $table): void {
                $table->string('status', 32)->default('pending')->change();
            });

            Schema::table('appointments', function (Blueprint $table): void {
                $table->string('status', 32)->default('pending')->change();
            });
        }
    }
};
