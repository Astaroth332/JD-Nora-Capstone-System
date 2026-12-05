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
        Schema::table('products', function (Blueprint $table): void {
            $table->string('category')->default('')->after('brand');
        });

        Schema::table('suppliers', function (Blueprint $table): void {
            $table->string('category')->default('')->after('supplier_name');
        });

        $servicesById = DB::table('services')->pluck('service_name', 'id');

        DB::table('products')
            ->select(['id', 'service_id'])
            ->orderBy('id')
            ->each(function (object $row) use ($servicesById): void {
                $category = $row->service_id !== null
                    ? (string) ($servicesById[$row->service_id] ?? 'General')
                    : 'General';

                DB::table('products')
                    ->where('id', $row->id)
                    ->update(['category' => $category]);
            });

        DB::table('suppliers')
            ->select(['id', 'service_id'])
            ->orderBy('id')
            ->each(function (object $row) use ($servicesById): void {
                $category = $row->service_id !== null
                    ? (string) ($servicesById[$row->service_id] ?? 'General Supply')
                    : 'General Supply';

                DB::table('suppliers')
                    ->where('id', $row->id)
                    ->update(['category' => $category]);
            });

        Schema::table('products', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('service_id');
        });

        Schema::table('suppliers', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('service_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->foreignId('service_id')
                ->nullable()
                ->after('brand')
                ->constrained('services')
                ->nullOnDelete();
            $table->dropColumn('category');
        });

        Schema::table('suppliers', function (Blueprint $table): void {
            $table->foreignId('service_id')
                ->nullable()
                ->after('supplier_name')
                ->constrained('services')
                ->nullOnDelete();
            $table->dropColumn('category');
        });
    }
};
