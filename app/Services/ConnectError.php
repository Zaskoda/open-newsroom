<?php

namespace App\Services;

use RuntimeException;

/** Connections refused or could not be reached: its own words, the HTTP status (0: not reached) and its reason word. */
class ConnectError extends RuntimeException
{
    public function __construct(string $message, public int $status = 0, public ?string $reason = null, public int $retryAfter = 0)
    {
        parent::__construct($message);
    }
}
