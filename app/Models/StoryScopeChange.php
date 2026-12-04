<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line of a scope's history: created, grew from new evidence, widened by a merge or a development, edited by hand. */
class StoryScopeChange extends Model
{
    protected $guarded = [];

    protected $casts = ['detail' => 'array'];

    public const LABELS = ['created' => 'created', 'grew' => 'grew from new evidence', 'merge' => 'widened by a merge',
        'development' => 'widened by a development', 'model' => 'event written', 'hand' => 'edited by hand', 'unmerge' => 'narrowed: a merge undone'];
}
