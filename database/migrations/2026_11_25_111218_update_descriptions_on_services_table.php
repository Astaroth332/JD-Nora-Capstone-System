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
        if (Schema::hasColumn('services', 'description') && ! Schema::hasColumn('services', 'short_description')) {
            Schema::table('services', function (Blueprint $table): void {
                $table->renameColumn('description', 'short_description');
            });
        } elseif (! Schema::hasColumn('services', 'short_description')) {
            Schema::table('services', function (Blueprint $table): void {
                $table->text('short_description')->nullable()->after('service_name');
            });
        }

        if (! Schema::hasColumn('services', 'long_description')) {
            Schema::table('services', function (Blueprint $table): void {
                $table->text('long_description')->nullable()->after('short_description');
            });
        }

        $longDescriptions = [
            'General Contracting & Civil Works' => 'Covers end-to-end residential and commercial building construction, reinforced concrete and masonry works, site clearing and development, and engineered foundations. Our team coordinates structural execution, materials, and site schedules with the client before work begins so every phase meets safety and quality standards.',
            'Carpentry & Fit-Out Works' => 'Delivers custom-built cabinetry, built-in storage, drywall and wood partitions, ceiling systems, doors, windows, flooring, and full interior fit-outs for residential homes and commercial offices. We tailor finishes, layouts, and craftsmanship to match your functional requirements and interior design goals.',
            'Plumbing & Piping Systems' => 'Provides complete installation, upgrading, and repair of potable water supply lines, sanitary drainage, sewer piping, and modern plumbing fixtures and fittings. Every system is pressure-tested and laid out for dependable flow, leak prevention, and easy long-term maintenance.',
            'Electrical Services' => 'Handles residential and commercial electrical wiring, main distribution panel boards, indoor and outdoor lighting, and power outlet installations, alongside diagnostic troubleshooting and safety repairs. All work follows proper load planning and electrical safety practices for reliable day-to-day performance.',
            'Metal Fabrications & Artistry' => 'Crafts custom steel and metal works including entrance gates, security window grills, stair railings, steel staircases, structural steel framing, and decorative architectural accents. Each piece is measured on-site, fabricated with durable welds, and finished to withstand weather and daily use.',
            'CCTV Installation' => 'Offers end-to-end CCTV security camera supply and installation for homes, offices, and commercial properties, including strategic camera placement, cabling, recorder configuration, remote viewing setup, and ongoing maintenance or repair. We assess blind spots and lighting conditions on-site to recommend practical coverage.',
            'Solar Installation' => 'Provides residential and commercial solar panel system installation, inverter and battery integration, system commissioning, and preventive maintenance or troubleshooting. During consultation and site inspection, our team evaluates roof structure and energy usage to size an efficient, long-lasting solar solution.',
        ];

        foreach ($longDescriptions as $serviceName => $longDescription) {
            DB::table('services')
                ->where('service_name', $serviceName)
                ->update(['long_description' => $longDescription]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('services', 'long_description')) {
            Schema::table('services', function (Blueprint $table): void {
                $table->dropColumn('long_description');
            });
        }

        if (Schema::hasColumn('services', 'short_description') && ! Schema::hasColumn('services', 'description')) {
            Schema::table('services', function (Blueprint $table): void {
                $table->renameColumn('short_description', 'description');
            });
        }
    }
};
