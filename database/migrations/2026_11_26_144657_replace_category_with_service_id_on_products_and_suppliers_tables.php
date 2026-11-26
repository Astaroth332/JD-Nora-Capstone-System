<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->foreignId('service_id')
                ->after('brand')
                ->constrained('services')
                ->restrictOnDelete();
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

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('category')->default('')->after('brand');
            $table->dropConstrainedForeignId('service_id');
        });

        Schema::table('suppliers', function (Blueprint $table): void {
            $table->string('category')->default('')->after('supplier_name');
            $table->dropConstrainedForeignId('service_id');
        });
    }
};
