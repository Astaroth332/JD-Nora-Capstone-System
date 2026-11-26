<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (User::query()->where('email', 'test@example.com')->doesntExist()) {
            User::factory()->create([
                'fname' => 'Test',
                'lname' => 'User',
                'email' => 'test@example.com',
            ]);
        }

        $this->call([
            SupplierSeeder::class,
            ProductSeeder::class,
        ]);
    }
}
