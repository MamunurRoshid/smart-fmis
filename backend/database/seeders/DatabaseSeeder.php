<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Demo accounts (change passwords before any real use).
        $users = [
            ['username' => 'admin',   'name' => 'System Admin',   'email' => 'admin@smartfmis.test',   'role' => 'admin'],
            ['username' => 'officer', 'name' => 'Finance Officer', 'email' => 'officer@smartfmis.test', 'role' => 'officer'],
            ['username' => 'viewer',  'name' => 'Report Viewer',  'email' => 'viewer@smartfmis.test',  'role' => 'viewer'],
        ];

        foreach ($users as $u) {
            User::updateOrCreate(
                ['username' => $u['username']],
                $u + ['password' => 'password123', 'status' => 1] // 'hashed' cast encrypts it
            );
        }

        // Order matters: lookups and codes first, then transactions that point to them.
        $this->call([
            LookupSeeder::class,
            EconomicCodeSeeder::class,
            DemoDataSeeder::class,
        ]);
    }
}
