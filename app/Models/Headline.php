<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Headline extends Model
{
    use Concerns\StoresUtc;   // feeds give dates in their own time zones

    protected $guarded = [];

    protected $casts = ['published_at' => 'datetime'];

    /** English title: the translation if there is one, else the original. */
    public function englishTitle(): string
    {
        return $this->title_en ?? $this->title;
    }
}
