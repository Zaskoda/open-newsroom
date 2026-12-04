<?php

namespace App\Support;

/** Story kinds a newsroom leaves out entirely (config newsroom.leave_out; e.g. team sports): never told, ranked 0. */
class Kinds
{
    public static function leftOut(?string $kind): bool
    {
        return $kind !== null && in_array($kind, (array) config('newsroom.leave_out', []), true);
    }
}
