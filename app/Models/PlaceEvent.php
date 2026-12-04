<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/** Something coming up at a place (migration 2026_11_30_000009; Feeds\WikidataEvents, Feeds\Wikivoyage). */
class PlaceEvent extends Model
{
    protected $guarded = [];

    protected $casts = ['starts_on' => 'date', 'data' => 'array'];

    /**
     * When it comes next, as [date|null, month|null, sort key]: a known date, or the 1st of its month (this year, or next
     * if the month has passed). Null when neither is known.
     */
    public function next(CarbonInterface $today): ?array
    {
        if ($this->starts_on) {
            return $this->starts_on->lt($today->copy()->startOfDay()) ? null : [$this->starts_on, null, $this->starts_on->toDateString()];
        }
        if (! $this->month) {
            return null;
        }
        $first = $today->copy()->startOfMonth()->setMonth($this->month);
        if ($this->month < $today->month) {
            $first = $first->addYear();
        }

        return [null, $this->month, $first->toDateString()];
    }
}
