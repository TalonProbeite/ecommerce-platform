<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * The recommendation service keeps no local user accounts: users are
     * identified by the JWT issued by the auth service.
     */
    public function run(): void
    {
        $this->call(DemoProductProjectionSeeder::class);
    }
}
