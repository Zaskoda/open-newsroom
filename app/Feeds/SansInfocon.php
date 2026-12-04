<?php

namespace App\Feeds;

use App\Models\Snapshot;

/** SANS Internet Storm Center "InfoCON": green (normal) / yellow / orange / red internet threat level. */
class SansInfocon extends Fetcher
{
    public function fetch(): int
    {
        $status = strtolower($this->get()->json('status', 'unknown'));
        $before = Snapshot::get($this->key, 'current')?->data['status'] ?? null;
        Snapshot::put($this->key, 'current', ['status' => $status, 'since' => $before === $status
            ? (Snapshot::get($this->key, 'current')->data['since'] ?? now()->toIso8601String()) : now()->toIso8601String()]);

        return $before !== $status ? 1 : 0;
    }
}
