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
        Schema::create('service_user', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'service_id']);
        });

        Schema::create('appointment_service', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('appointment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['appointment_id', 'service_id']);
        });

        Schema::table('appointments', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->date('scheduled_date')->nullable()->change();
            $table->time('start_time')->nullable()->change();
            $table->time('end_time')->nullable()->change();
            $table->string('booking_source', 20)->default('fallback')->after('status');
            $table->text('ai_reasoning')->nullable()->after('booking_source');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE appointments MODIFY COLUMN status ENUM('pending', 'ongoing', 'unassigned', 'cancelled', 'completed') NOT NULL DEFAULT 'pending'");
        } else {
            Schema::table('appointments', function (Blueprint $table): void {
                $table->string('status', 32)->default('pending')->change();
            });
        }

        Schema::table('inquiries', function (Blueprint $table): void {
            $table->string('city', 120)->nullable()->index()->after('client_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('inquiries', function (Blueprint $table): void {
            $table->dropIndex(['city']);
            $table->dropColumn('city');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::table('appointments')
                ->where('status', 'unassigned')
                ->update(['status' => 'pending']);

            DB::statement("ALTER TABLE appointments MODIFY COLUMN status ENUM('pending', 'ongoing', 'cancelled', 'completed') NOT NULL DEFAULT 'pending'");
        } else {
            Schema::table('appointments', function (Blueprint $table): void {
                $table->enum('status', ['pending', 'ongoing', 'cancelled', 'completed'])->default('pending')->change();
            });
        }

        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropColumn(['booking_source', 'ai_reasoning']);
            $table->date('scheduled_date')->nullable(false)->change();
            $table->time('start_time')->nullable(false)->change();
            $table->time('end_time')->nullable(false)->change();
        });

        Schema::dropIfExists('appointment_service');
        Schema::dropIfExists('service_user');
    }
};
