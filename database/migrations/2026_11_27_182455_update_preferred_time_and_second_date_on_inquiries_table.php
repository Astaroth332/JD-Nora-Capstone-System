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
        Schema::table('inquiries', function (Blueprint $table): void {
            $table->date('second_date_choice')->nullable()->change();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE inquiries MODIFY COLUMN preferred_time ENUM('morning', 'afternoon', 'evening', 'anytime') NOT NULL DEFAULT 'anytime'");
        } else {
            Schema::table('inquiries', function (Blueprint $table): void {
                $table->string('preferred_time', 20)->default('anytime')->change();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::table('inquiries')
                ->where('preferred_time', 'afternoon')
                ->update(['preferred_time' => 'anytime']);

            DB::statement("ALTER TABLE inquiries MODIFY COLUMN preferred_time ENUM('morning', 'evening', 'anytime') NOT NULL DEFAULT 'anytime'");
        } else {
            Schema::table('inquiries', function (Blueprint $table): void {
                $table->enum('preferred_time', ['morning', 'evening', 'anytime'])->default('anytime')->change();
            });
        }

        Schema::table('inquiries', function (Blueprint $table): void {
            $table->date('second_date_choice')->nullable(false)->change();
        });
    }
};
