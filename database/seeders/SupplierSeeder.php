<?php

namespace Database\Seeders;

use App\Models\Service;
use App\Models\Supplier;
use Illuminate\Database\Seeder;

class SupplierSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $servicesByName = Service::query()->pluck('id', 'service_name');

        $suppliers = [
            [
                'supplier_name' => 'Rizal Builders Multi-Supply Corp.',
                'service_id' => null,
                'phone_number' => '09171001001',
                'contact_person' => 'Roberto Santos',
                'email' => 'sales@rizalmultisupply.ph',
                'address' => '112 Manila East Road, Morong, Rizal',
                'is_active' => true,
            ],
            [
                'supplier_name' => 'SunPower Rizal Trading',
                'service_id' => $servicesByName->get('Solar Installation'),
                'phone_number' => '09172002002',
                'contact_person' => 'Elena Cruz',
                'email' => 'orders@sunpowerrizal.ph',
                'address' => '45 National Highway, Baras, Rizal',
                'is_active' => true,
            ],
            [
                'supplier_name' => 'VoltLine Electrical Depot',
                'service_id' => $servicesByName->get('Electrical Services'),
                'phone_number' => '09173003003',
                'contact_person' => 'Miguel Reyes',
                'email' => 'sales@voltlinedepot.ph',
                'address' => '88 Ortigas Ave Ext, Cainta, Rizal',
                'is_active' => true,
            ],
            [
                'supplier_name' => 'Morong Pipe & Sanitary Supply',
                'service_id' => $servicesByName->get('Plumbing & Piping Systems'),
                'phone_number' => '09174004004',
                'contact_person' => 'Liza Mendoza',
                'email' => 'info@morongpipes.ph',
                'address' => '23 Tomas Claudio St, Morong, Rizal',
                'is_active' => true,
            ],
            [
                'supplier_name' => 'Calabarzon Steel & Hardware',
                'service_id' => $servicesByName->get('General Contracting & Civil Works'),
                'phone_number' => '09175005005',
                'contact_person' => 'Danilo Villanueva',
                'email' => 'quotes@calabarzonsteel.ph',
                'address' => '310 National Road, Tanay, Rizal',
                'is_active' => true,
            ],
        ];

        foreach ($suppliers as $data) {
            Supplier::query()->updateOrCreate(
                ['email' => $data['email']],
                $data,
            );
        }
    }
}
