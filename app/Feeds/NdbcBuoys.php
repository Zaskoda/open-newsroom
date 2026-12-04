<?php

namespace App\Feeds;

use App\Models\Point;
use App\Support\Series;
use Illuminate\Support\Carbon;

/**
 * NOAA NDBC buoys in the seas the source lists: wind, waves, pressure, water temperature, every 10–30 minutes.
 * Each buoy is a map point; its readings are time series ("buoy:42055:pres"…), so a pressure drop offshore can warn
 * of a storm hours before the forecast changes. Missing values ("MM") are skipped.
 */
class NdbcBuoys extends Fetcher
{
    public const BUOYS = [
        '42055' => ['Bay of Campeche', 22.140, -93.941],
        '42056' => ['Yucatán Basin', 19.820, -84.945],
        '42001' => ['Mid Gulf of Mexico', 25.926, -89.662],
        '42057' => ['Western Caribbean', 16.908, -81.422],
    ];

    private const FIELDS = ['WSPD' => 'wind', 'GST' => 'gust', 'WVHT' => 'waves', 'DPD' => 'period', 'PRES' => 'pres', 'WTMP' => 'water', 'ATMP' => 'air'];

    public function fetch(): int
    {
        $n = 0;
        foreach (self::BUOYS as $id => [$name, $lat, $lon]) {
            try {
                $rows = preg_split('/\R/', trim($this->get("https://www.ndbc.noaa.gov/data/realtime2/{$id}.txt")->body()));
            } catch (\Throwable) {
                continue;
            }
            $head = preg_split('/\s+/', ltrim($rows[0] ?? '', '#'));
            $latest = [];
            foreach (array_slice($rows, 2, 36) as $row) {   // the last ~6 hours
                $v = array_combine($head, array_pad(preg_split('/\s+/', trim($row)), count($head), 'MM'));
                $at = Carbon::create((int) $v['YY'], (int) $v['MM'], (int) $v['DD'], (int) $v['hh'], (int) $v['mm'], 0, 'UTC');
                foreach (self::FIELDS as $col => $metric) {
                    if (isset($v[$col]) && $v[$col] !== 'MM') {
                        $val = (float) $v[$col] * ($col === 'WSPD' || $col === 'GST' ? 1.94384 : 1);   // m/s → knots
                        Series::record($this->key, "buoy:{$id}:{$metric}", round($val, 1), null, $at);
                        $latest[$metric] ??= ['v' => round($val, 1), 'at' => $at->getTimestamp()];
                        $n++;
                    }
                }
            }
            $summary = collect(['waves' => ' m waves', 'wind' => ' kt wind', 'pres' => ' hPa', 'water' => '°C water'])
                ->filter(fn ($u, $k) => isset($latest[$k]))->map(fn ($u, $k) => $latest[$k]['v'].$u)->implode(' · ');
            Point::updateOrCreate(['source_key' => $this->key, 'external_id' => $id], ['kind' => 'buoy', 'name' => "Buoy {$id} · {$name}",
                'latitude' => $lat, 'longitude' => $lon, 'seen_at' => $latest ? Carbon::createFromTimestamp(max(array_column($latest, 'at'))) : null,
                'data' => ['latest' => $latest, 'summary' => $summary, 'url' => "https://www.ndbc.noaa.gov/station_page.php?station={$id}"]]);
        }

        return $n;
    }
}
