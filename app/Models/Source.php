<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Source extends Model
{
    protected $guarded = [];

    protected $casts = [
        'enabled' => 'boolean',
        'last_polled_at' => 'datetime',
        'last_success_at' => 'datetime',
    ];

    /**
     * Due once per interval, at this source's own offset ("phase") within it.
     * Intervals are aligned to the clock: an hourly source with phase 20 polls at :20 every hour.
     */
    public function isDue(): bool
    {
        $period = max(1, $this->poll_minutes);
        $nowMin = intdiv(now()->timestamp, 60);
        $slotStart = intdiv($nowMin - $this->phase_minutes, $period) * $period + $this->phase_minutes;

        return ! $this->last_polled_at || intdiv($this->last_polled_at->timestamp, 60) < $slotStart;
    }

    /** Human-readable schedule, e.g. "hourly at :20", "every 15 min (+5)". */
    public function schedule(): string
    {
        return match (true) {
            $this->poll_minutes % 60 === 0 && $this->poll_minutes > 60 => sprintf('every %d h at :%02d', $this->poll_minutes / 60, $this->phase_minutes % 60),
            $this->poll_minutes === 60 => sprintf('hourly at :%02d', $this->phase_minutes),
            $this->poll_minutes === 1 => 'every minute',
            default => sprintf('every %d min%s', $this->poll_minutes, $this->phase_minutes ? " (+{$this->phase_minutes})" : ''),
        };
    }

    /** ok | stale | failing — for the status page. */
    public function health(): string
    {
        if ($this->consecutive_failures > 0) {
            return 'failing';
        }
        if (! $this->last_success_at || $this->last_success_at->addMinutes($this->poll_minutes * 3)->isPast()) {
            return 'stale';
        }

        return 'ok';
    }
}
