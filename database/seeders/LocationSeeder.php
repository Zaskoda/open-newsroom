<?php

namespace Database\Seeders;

use App\Models\Location;
use Illuminate\Database\Seeder;

/** The pack's starting places (config newsroom.places). Add more with: php artisan locations:add "City" */
class LocationSeeder extends Seeder
{
    public function run(): void
    {
        $places = config('newsroom.places', []);   // the pack's (packs/<name>/pack.php), else the engine's samples
        foreach ($places as $i => [$name, $region, $country, $lat, $lon, $tz, $home]) {
            Location::updateOrCreate(['name' => $name, 'region' => $region], [
                'country' => $country, 'latitude' => $lat, 'longitude' => $lon, 'timezone' => $tz,
                'is_home' => $home, 'is_active' => true, 'sort_order' => $i,
            ]);
        }
    }
}
