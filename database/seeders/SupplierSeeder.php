<?php

namespace Database\Seeders;

use App\Models\Supplier;
use Illuminate\Database\Seeder;

class SupplierSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $suppliers = [
            [
                'supplier_name' => 'Rizal Builders Multi-Supply Corp.',
                'category' => 'General Hardware',
                'phone_number' => '09171001001',
                'contact_person' => 'Roberto Santos',
                'email' => 'sales@rizalmultisupply.ph',
                'address' => '112 Manila East Road, Morong, Rizal',
                'is_active' => true,
            ],
            [
                'supplier_name' => 'SunPower Rizal Trading',
                'category' => 'Solar Equipment',
                'phone_number' => '09172002002',
                'contact_person' => 'Elena Cruz',
                'email' => 'orders@sunpowerrizal.ph',
                'address' => '45 National Highway, Baras, Rizal',
                'is_active' => true,
            ],
            [
                'supplier_name' => 'VoltLine Electrical Depot',
                'category' => 'Electrical Supply',
                'phone_number' => '09173003003',
                'contact_person' => 'Miguel Reyes',
                'email' => 'sales@voltlinedepot.ph',
                'address' => '88 Ortigas Ave Ext, Cainta, Rizal',
                'is_active' => true,
            ],
            [
                'supplier_name' => 'Morong Pipe & Sanitary Supply',
                'category' => 'Plumbing Supply',
                'phone_number' => '09174004004',
                'contact_person' => 'Liza Mendoza',
                'email' => 'info@morongpipes.ph',
                'address' => '23 Tomas Claudio St, Morong, Rizal',
                'is_active' => true,
            ],
            [
                'supplier_name' => 'Calabarzon Steel & Hardware',
                'category' => 'Steel & Hardware',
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
