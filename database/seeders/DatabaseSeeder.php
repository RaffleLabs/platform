<?php

namespace Database\Seeders;

use App\Models\Operator;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CatalogSeeder::class);

        if (app()->environment('local')) {
            $admin = User::firstOrCreate(['email' => 'admin@rafflelabs.test'], ['name' => 'Platform Admin', 'password' => bcrypt('password')]);
            $admin->forceFill(['platform_role' => 'owner'])->save();

            $owner = User::firstOrCreate(['email' => 'owner@northstar.test'], ['name' => 'Sam Turner', 'password' => bcrypt('password')]);
            $op = Operator::firstOrCreate(['slug' => 'northstar'], ['name' => 'Northstar Prizes', 'status' => 'live', 'contact_email' => 'owner@northstar.test']);
            $op->users()->syncWithoutDetaching([$owner->id => ['role' => 'owner']]);

            $this->call(DemoSiteSeeder::class);
        }
    }
}
