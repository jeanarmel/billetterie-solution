<?php

namespace Database\Seeders;

use App\Support\CatalogCache;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            DemoAccountsSeeder::class,
            BulkDataSeeder::class,
        ]);

        // Les insertions en masse ne déclenchent pas les événements de modèle
        CatalogCache::flush();
    }
}
