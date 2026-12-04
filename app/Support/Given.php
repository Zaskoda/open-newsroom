<?php

namespace App\Support;

use Exception;

/** Carries a ready-made value out of a "write it with the analyst" block (a script written elsewhere). */
class Given extends Exception
{
    public function __construct(public mixed $value)
    {
        parent::__construct('given');
    }
}
