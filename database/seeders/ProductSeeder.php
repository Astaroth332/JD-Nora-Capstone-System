<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\Service;
use App\Models\Supplier;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $servicesByName = Service::query()->pluck('id', 'service_name');
        $fallbackServiceId = Service::query()->value('id');

        if ($fallbackServiceId === null) {
            return;
        }

        $suppliersByEmail = Supplier::query()->pluck('id', 'email');

        $products = [
            [
                'product_name' => '550W Monocrystalline Solar Panel',
                'brand' => 'JA Solar',
                'service_id' => $servicesByName->get('Solar Installation', $fallbackServiceId),
                'unit_price' => 12500.00,
                'is_active' => true,
                'supplier_emails' => ['orders@sunpowerrizal.ph', 'sales@rizalmultisupply.ph'],
            ],
            [
                'product_name' => '60A Molded Case Circuit Breaker',
                'brand' => 'Schneider Electric',
                'service_id' => $servicesByName->get('Electrical Services', $fallbackServiceId),
                'unit_price' => 1450.00,
                'is_active' => true,
                'supplier_emails' => ['sales@voltlinedepot.ph', 'sales@rizalmultisupply.ph'],
            ],
            [
                'product_name' => 'PVC Sanitary Pipe 4in (3m)',
                'brand' => 'Moldex',
                'service_id' => $servicesByName->get('Plumbing & Piping Systems', $fallbackServiceId),
                'unit_price' => 420.00,
                'is_active' => true,
                'supplier_emails' => ['info@morongpipes.ph'],
            ],
            [
                'product_name' => 'Deformed Steel Rebar 12mm x 6m',
                'brand' => 'Pag-asa Steel',
                'service_id' => $servicesByName->get('General Contracting & Civil Works', $fallbackServiceId),
                'unit_price' => 295.00,
                'is_active' => true,
                'supplier_emails' => ['quotes@calabarzonsteel.ph', 'sales@rizalmultisupply.ph'],
            ],
        ];

        foreach ($products as $item) {
            $supplierEmails = $item['supplier_emails'];
            unset($item['supplier_emails']);

            $product = Product::query()->updateOrCreate(
                ['product_name' => $item['product_name']],
                $item,
            );

            $supplierIds = collect($supplierEmails)
                ->map(fn (string $email) => $suppliersByEmail->get($email))
                ->filter()
                ->values()
                ->all();

            if ($supplierIds !== []) {
                $product->suppliers()->syncWithoutDetaching($supplierIds);
            }
        }
    }
}
