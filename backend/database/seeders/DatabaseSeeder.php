<?php

namespace Database\Seeders;

use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CategorySeeder::class);

        if (app()->environment('local')) {
            // Demo accounts (password: "password").
            User::factory()->admin()->create(['full_name' => 'Admin', 'phone' => '0500000000', 'email' => 'admin@example.com']);
            User::factory()->create(['full_name' => 'Demo Customer', 'phone' => '0500000001', 'email' => 'customer@example.com']);
            Store::factory()->for(
                User::factory()->merchant()->create(['full_name' => 'Demo Merchant', 'phone' => '0500000002', 'email' => 'merchant@example.com']),
                'owner'
            )->create(['store_name' => 'Meubles Demo', 'wilaya' => 'Alger']);

            $this->call(DemoCatalogSeeder::class);
        }
    }
}
