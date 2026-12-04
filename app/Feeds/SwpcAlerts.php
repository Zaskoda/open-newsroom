<?php

namespace App\Feeds;

use Illuminate\Support\Carbon;

/** NOAA SWPC alerts, watches and warnings (geomagnetic storms, radio blackouts, radiation). */
class SwpcAlerts extends Fetcher
{
    public function fetch(): int
    {
        $new = 0;
        foreach ($this->get()->json() as $a) {
            $msg = $a['message'] ?? '';
            // The headline is the first line like "ALERT: ...", "WARNING: ...", "WATCH: ...", "SUMMARY: ..."
            preg_match('/^((?:EXTENDED |CANCEL )?(?:ALERT|WARNING|WATCH|SUMMARY)[^:]*):\s*(.+)$/m', $msg, $m);
            $type = $m[1] ?? 'NOTICE';
            $title = trim($m[2] ?? strtok($msg, "\n"));
            // NOAA scales: G (geomagnetic), S (radiation), R (radio blackout), 1 (minor) … 5 (extreme)
            preg_match_all('/\b([GSR])([1-5])\b/', $msg, $scales);
            $scale = $scales[2] ? max(array_map('intval', $scales[2])) : 0;
            $severity = match (true) {
                $scale >= 3 => 3,
                str_contains($type, 'ALERT') || $scale >= 2 => 2,
                str_contains($type, 'WARNING') || str_contains($type, 'WATCH') => 1,
                default => 0,
            };
            $new += $this->upsertEvent(sha1(($a['product_id'] ?? '').($a['issue_datetime'] ?? '')), [
                'kind' => 'space_alert',
                'title' => ucfirst(strtolower($type)).': '.$title,
                'severity' => $severity,
                'occurred_at' => Carbon::parse($a['issue_datetime'] ?? 'now', 'UTC'),
                'url' => 'https://www.swpc.noaa.gov/products/alerts-watches-and-warnings',
                'data' => ['product_id' => $a['product_id'] ?? null, 'type' => $type, 'message' => $msg,
                    'scale' => $scale ?: null],
            ]);
        }

        return $new;
    }
}
