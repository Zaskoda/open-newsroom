<?php

namespace App\Feeds;

use App\Models\Snapshot;
use App\Support\Series;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * The slow trends, each against the right "normal": CO₂ at Mauna Loa (vs a year ago), Arctic and Antarctic sea ice
 * (vs the 1991–2020 average for the same day of the year), El Niño (the ONI, ±0.5 °C thresholds), and coral heat
 * stress on a reef (the source's `reef_station`, Belize by default: degree heating weeks and NOAA's bleaching alert level).
 */
class PlanetVitals extends Fetcher
{
    private const BAA = ['No stress', 'Bleaching watch', 'Bleaching warning', 'Alert level 1', 'Alert level 2', 'Alert level 3', 'Alert level 4', 'Alert level 5'];

    public function fetch(): int
    {
        $out = [];
        foreach (['co2' => fn () => $this->co2(), 'ice_north' => fn () => $this->ice('north', 'N'), 'ice_south' => fn () => $this->ice('south', 'S'),
            'enso' => fn () => $this->enso(), 'coral' => fn () => $this->coral()] as $k => $f) {
            try {
                $out[$k] = $f();
            } catch (Throwable $e) {
                $out[$k] = ['error' => mb_substr($e->getMessage(), 0, 200)];
            }
        }
        Snapshot::put($this->key, 'vitals', $out + ['at' => now()->getTimestamp()]);

        return count(array_filter($out, fn ($x) => ! isset($x['error'])));
    }

    private function co2(): array
    {
        $rows = [];
        foreach (preg_split('/\R/', $this->get('https://gml.noaa.gov/webdata/ccgg/trends/co2/co2_daily_mlo.csv')->body()) as $l) {
            $c = str_getcsv($l);
            if (count($c) >= 5 && is_numeric($c[0]) && (float) $c[4] > 0) {
                $rows[sprintf('%04d-%02d-%02d', $c[0], $c[1], $c[2])] = (float) $c[4];
            }
        }
        ksort($rows);
        $date = array_key_last($rows);
        $now = $rows[$date];
        $yearAgo = collect($rows)->filter(fn ($v, $d) => $d <= Carbon::parse($date)->subYear()->toDateString())->last();
        foreach (array_slice($rows, -60, null, true) as $d => $v) {
            Series::record($this->key, 'co2', $v, null, Carbon::parse($d, 'UTC'));
        }

        return ['ppm' => $now, 'date' => $date, 'year_ago' => $yearAgo, 'change' => $yearAgo ? round($now - $yearAgo, 2) : null,
            'series' => collect($rows)->filter(fn ($v, $d) => $d >= now()->subYears(3)->toDateString())->map(fn ($v, $d) => [Carbon::parse($d)->getTimestamp(), $v])->values()->all()];
    }

    private function ice(string $hemi, string $p): array
    {
        $byDoy = [];
        $recent = [];
        foreach (preg_split('/\R/', $this->get("https://noaadata.apps.nsidc.org/NOAA/G02135/{$hemi}/daily/data/{$p}_seaice_extent_daily_v4.0.csv")->body()) as $l) {
            $c = array_map('trim', str_getcsv($l));
            if (count($c) < 4 || ! is_numeric($c[0]) || ! is_numeric($c[3])) {
                continue;
            }
            $d = Carbon::create((int) $c[0], (int) $c[1], (int) $c[2], 0, 0, 0, 'UTC');
            if ($d->year >= 1991 && $d->year <= 2020) {
                $byDoy[$d->dayOfYear][] = (float) $c[3];
            }
            if ($d->gte(now()->subYears(2))) {
                $recent[$d->toDateString()] = (float) $c[3];
            }
        }
        $date = array_key_last($recent);
        $v = $recent[$date];
        $doy = Carbon::parse($date)->dayOfYear;
        $normal = round(array_sum($byDoy[$doy]) / count($byDoy[$doy]), 3);
        Series::record($this->key, "ice_{$hemi}", $v, null, Carbon::parse($date, 'UTC'));

        return ['mkm2' => $v, 'date' => $date, 'normal' => $normal, 'anomaly' => round($v - $normal, 3),
            'series' => collect($recent)->filter(fn ($x, $d) => $d >= now()->subYear()->toDateString())->map(fn ($x, $d) => [Carbon::parse($d)->getTimestamp(), $x])->values()->all(),
            'normal_series' => collect($recent)->filter(fn ($x, $d) => $d >= now()->subYear()->toDateString())
                ->map(fn ($x, $d) => [Carbon::parse($d)->getTimestamp(), round(array_sum($byDoy[Carbon::parse($d)->dayOfYear] ?? [0]) / max(1, count($byDoy[Carbon::parse($d)->dayOfYear] ?? [])), 3)])->values()->all()];
    }

    private function enso(): array
    {
        $rows = [];
        foreach (preg_split('/\R/', $this->get('https://www.cpc.ncep.noaa.gov/data/indices/oni.ascii.txt')->body()) as $l) {
            if (preg_match('/^\s*([A-Z]{3})\s+(\d{4})\s+([\d.]+)\s+(-?[\d.]+)/', $l, $m)) {
                $rows[] = ['season' => "{$m[1]} {$m[2]}", 'oni' => (float) $m[4]];
            }
        }
        $last = end($rows);
        $oni = $last['oni'];
        $state = match (true) {
            $oni >= 2.0 => 'very strong El Niño', $oni >= 1.5 => 'strong El Niño', $oni >= 1.0 => 'moderate El Niño', $oni >= 0.5 => 'weak El Niño',
            $oni <= -1.5 => 'strong La Niña', $oni <= -1.0 => 'moderate La Niña', $oni <= -0.5 => 'weak La Niña', default => 'neutral',
        };

        return ['oni' => $oni, 'season' => $last['season'], 'state' => $state, 'series' => array_slice(array_column($rows, 'oni'), -36),
            'effects' => str_contains($state, 'Niño') ? self::effects()[0] : (str_contains($state, 'Niña') ? self::effects()[1] : 'Neither pushes the weather much either way.')];
    }

    /** What El Niño and La Niña usually mean, said for the newsroom's part of the world (the source's `enso_effects`). */
    private static function effects(): array
    {
        return \App\Support\Sources::get('planet')['enso_effects'] ?? ['El Niño usually means fewer Atlantic hurricanes, a drier Central America, and more heat and coral stress.',
            'La Niña usually means a busier Atlantic hurricane season and a wetter Central America.'];
    }

    /** The reef the coral reading is for, as it is said ("the Mesoamerican reef"; the source's `reef`). */
    public static function reef(): string
    {
        return (string) (\App\Support\Sources::get('planet')['reef'] ?? 'the Mesoamerican reef');
    }

    private function coral(): array
    {
        $last = null;
        $series = [];
        foreach (preg_split('/\R/', $this->get('https://coralreefwatch.noaa.gov/product/vs/data/'.($this->config['reef_station'] ?? 'belize').'.txt')->body()) as $l) {
            $c = preg_split('/\s+/', trim($l));
            if (count($c) >= 10 && preg_match('/^\d{4}$/', $c[0])) {
                $last = $c;
                $series[] = (float) $c[8];
            }
        }
        $dhw = (float) $last[8];
        Series::record($this->key, 'coral_dhw', $dhw, null, Carbon::create((int) $last[0], (int) $last[1], (int) $last[2], 0, 0, 0, 'UTC'));

        return ['date' => sprintf('%s-%s-%s', $last[0], $last[1], $last[2]), 'sst' => (float) $last[5], 'anomaly' => (float) $last[6], 'dhw' => $dhw,
            'alert' => self::BAA[(int) $last[9]] ?? 'level '.$last[9], 'level' => (int) $last[9], 'series' => array_slice($series, -365), 'reef' => self::reef()];
    }
}
