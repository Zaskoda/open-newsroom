<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FactCard extends Model
{
    protected $guarded = [];

    protected $casts = ['happened_on' => 'date', 'where' => 'array', 'who' => 'array', 'numbers' => 'array', 'says' => 'array'];

    /** Compact one-line form for prompts: summary; when; where; who; numbers; attributed claims. */
    public function line(): string
    {
        $bits = [$this->summary];
        if ($this->happened_on) {
            $bits[] = 'happened: '.$this->happened_on->format('D M j');
        }
        foreach (['when' => $this->when, 'where' => implode(', ', $this->where ?? []), 'who' => implode(', ', $this->who ?? []),
            'numbers' => implode('; ', $this->numbers ?? []), 'says' => implode('; ', $this->says ?? [])] as $k => $v) {
            if ($v) {
                $bits[] = "{$k}: {$v}";
            }
        }

        return implode(' | ', $bits).($this->source_name ? " [{$this->source_name}]" : '');
    }
}
