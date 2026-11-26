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
        if (! Schema::hasColumn('services', 'image_path')) {
            Schema::table('services', function (Blueprint $table): void {
                $table->string('image_path')->nullable()->after('is_active');
            });
        }

        $imageMap = [
            'General Contracting & Civil Works' => 'images/services/general-contracting-civil-works.jpg',
            'Carpentry & Fit-Out Works' => 'images/services/carpentry-fit-out-works.jpg',
            'Plumbing & Piping Systems' => 'images/services/plumbing-piping-systems.jpg',
            'Electrical Services' => 'images/services/electrical-services.jpg',
            'Metal Fabrications & Artistry' => 'images/services/metal-fabrications-artistry.jpg',
            'CCTV Installation' => 'images/services/cctv-installation.jpg',
            'Solar Installation' => 'images/services/solar-installation.jpg',
        ];

        foreach ($imageMap as $serviceName => $imagePath) {
            DB::table('services')
                ->where('service_name', $serviceName)
                ->update(['image_path' => $imagePath]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('services', 'image_path')) {
            Schema::table('services', function (Blueprint $table): void {
                $table->dropColumn('image_path');
            });
        }
    }
};
