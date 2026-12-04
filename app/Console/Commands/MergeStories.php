<?php

namespace App\Console\Commands;

use App\Models\Story;
use App\Services\Stories;
use Illuminate\Console\Command;

/**
 *   php artisan stories:merge 725 719     fold story 725 into story 719 (one event told as two stories)
 *
 * The grouping links headlines by shared words, so one event reported from two angles ("the conservatives win",
 * "the prime minister resigns") can become two stories. This folds one into the other by hand.
 */
class MergeStories extends Command
{
    protected $signature = 'stories:merge {from : the story to fold away} {into : the story that keeps everything}';

    protected $description = 'Fold one story into another (the same event told as two stories)';

    public function handle(Stories $stories): int
    {
        $from = Story::find($this->argument('from'));
        $into = Story::find($this->argument('into'));
        if (! $from || ! $into) {
            $this->error('No such story.');

            return self::FAILURE;
        }
        $moved = Stories::merge($from, $into);
        if (! $moved) {
            $this->warn('Nothing moved (the same story, or one of them is already merged).');

            return self::FAILURE;
        }
        $stories->refresh([$into->id]);
        $this->info("{$moved} items moved: \"{$from->title}\" is now part of \"{$into->title}\".");

        return self::SUCCESS;
    }
}
