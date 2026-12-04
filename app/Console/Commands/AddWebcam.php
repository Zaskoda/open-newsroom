<?php

namespace App\Console\Commands;

use App\Models\Location;
use Illuminate\Console\Command;

/** Add any public snapshot-image webcam to a location by hand. */
class AddWebcam extends Command
{
    protected $signature = 'webcams:add {location} {image : URL of a JPEG/PNG snapshot} {name}';

    protected $description = 'Attach a webcam image URL to a location';

    public function handle(): int
    {
        $loc = Location::where('name', 'like', '%'.$this->argument('location').'%')->firstOrFail();
        $loc->update(['webcams' => [...($loc->webcams ?? []),
            ['name' => $this->argument('name'), 'image' => $this->argument('image'), 'source' => 'manual', 'distance_km' => null]]]);
        $this->info("Added to {$loc->name}.");

        return self::SUCCESS;
    }
}
