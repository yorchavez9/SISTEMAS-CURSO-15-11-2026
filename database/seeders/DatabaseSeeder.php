<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Datos base que necesita cualquier instalación.
     * Para datos de prueba en desarrollo: `php artisan db:seed --class=DemoSeeder`.
     */
    public function run(): void
    {
        $this->call([PermissionSeeder::class, UnitSeeder::class]);
    }
}
