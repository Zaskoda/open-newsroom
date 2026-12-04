<?php

namespace App\Console\Commands;

use App\Models\Location;
use App\Services\WebcamFinder;
use Illuminate\Console\Command;

/**
 *   php artisan webcams:find                 search near every location
 *   php artisan webcams:find Denver --count=4
 *   php artisan webcams:add "New York" "https://…/image.jpg" "Times Square"     (any public JPEG URL)
 */
class FindWebcams extends Command
{
    protected $signature = 'webcams:find {location? : location name} {--count=3}';

    protected $description = 'Find public road cameras near your locations (Austin, Seattle, Colorado, Arizona)';

    public function handle(WebcamFinder $finder): int
    {
        $locations = Location::ordered()->when($this->argument('location'), fn ($q, $n) => $q->where('name', 'like', "%{$n}%"))->get();
        foreach ($locations as $loc) {
            $cams = $finder->near($loc->latitude, $loc->longitude, (int) $this->option('count'));
            $manual = collect($loc->webcams ?? [])->where('source', 'manual')->values()->all();
            $loc->update(['webcams' => [...$manual, ...$cams]]);
            $this->line(sprintf('<info>%s</info>: %d camera(s)', $loc->name, count($cams) + count($manual)));
            foreach ([...$manual, ...$cams] as $c) {
                $this->line(sprintf('   %-40s %s', mb_strimwidth($c['name'], 0, 40), $c['image']));
            }
        }

        return self::SUCCESS;
    }
}
