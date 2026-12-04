<?php

namespace App\Models\Concerns;

/**
 * Dates are stored as UTC wall time. Eloquent writes a date's wall time as it stands, so a feed's
 * "19:45 +0800" was stored as 19:45 UTC, eight hours in the future (and NPR's "-0500" five hours in the past):
 * stories looked fresher or staler than they were. This converts to UTC before writing.
 */
trait StoresUtc
{
    public function fromDateTime($value)
    {
        return empty($value) ? $value : $this->asDateTime($value)->utc()->format($this->getDateFormat());
    }
}
