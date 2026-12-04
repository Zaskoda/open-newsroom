<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Ask extends Model
{
    protected $fillable = ['conversation', 'question', 'answer', 'status', 'context', 'model', 'seconds'];
}
