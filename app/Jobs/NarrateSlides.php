<?php

namespace App\Jobs;

use App\Models\Narration;
use App\Services\Analyst;
use App\Services\Narrator;
use App\Support\Activity;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Str;
use Throwable;

/**
 * Writes (and voices) a fresh commentator line for every kiosk slide whose facts changed.
 * One analyst call for all changed slides, then Piper for each line. Unchanged slides keep
 * their line, so a quiet hour costs almost nothing.
 */
class NarrateSlides implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 900;

    public function __construct(public bool $force = false)
    {
        $this->onQueue('llm');
    }

    /** Waits at most 30 min in line; skipped while the analyst is unreachable. See Middleware\Fresh. */
    public function middleware(): array
    {
        return [new \App\Jobs\Middleware\Fresh(30, false)];
    }

    public function handle(Analyst $analyst, Narrator $narrator): void
    {
        if (! Narrator::settings()['enabled'] && ! $this->force) {
            return;
        }
        $facts = $narrator->facts();
        // stories that left the top six: drop their lines and audio
        foreach (Narration::where('slide', 'like', 'story-%')->get() as $n) {
            if (! isset($facts[$n->slide])) {
                $n->audio && Narrator::disk()->delete($n->audio);
                $n->delete();
            }
        }
        $old = Narration::all()->keyBy('slide');
        $changed = collect($facts)->filter(fn ($text, $slide) => $this->force
            || ($old[$slide]->facts_hash ?? null) !== sha1($text) || ! ($old[$slide]->audio ?? null));
        if ($changed->isEmpty()) {
            return;
        }

        Activity::start('llm', 'Kiosk narration', "writing lines for {$changed->count()} slides");
        $summary = 'failed';
        try {
            $fixed = $narrator->fixedLines();
            $forModel = $changed->except(array_keys($fixed));
            $list = $forModel->map(fn ($text, $slide) => "### {$slide} — ".Narrator::slides()[$slide]."\n{$text}")->implode("\n\n");
            $r = $forModel->isEmpty() ? ['content' => '{"lines":[]}', 'model' => null] : $analyst->ask('narration',
                'You are the calm, warm voice of a home news-and-weather display in '.\App\Support\Home::about().'. For EACH '
                .'slide below write one spoken line of 15 to 30 words, like a radio news commentator: the summary of the summary, '
                .'the one thing worth hearing, not a reading of everything on screen. Plain spoken English for a text-to-speech '
                .'voice: no symbols, lists, URLs, emoji or abbreviations; write numbers the way you would say them, rounded '
                .'("about five percent", "thirty-one degrees"). Never invent facts; only use what each slide gives: no reassurance '
                .'or conclusions it does not state (do not say something poses no threat unless the slide says so), and keep '
                .'the strength of each claim (an incursion is not an attack, a report is not a confirmation). The Pulse slide '
                .'is what people bet on and search for: say it as beliefs or curiosity ("markets now give…", "people are searching '
                .'for…"), never as fact. For weather, speak to the people at home. Vary how lines begin.',
                $list, 70 * $forModel->count(),
                ['type' => 'object', 'required' => ['lines'], 'properties' => ['lines' => ['type' => 'array', 'items' => [
                    'type' => 'object', 'required' => ['slide', 'line'], 'properties' => [
                        'slide' => ['type' => 'string', 'enum' => $forModel->keys()->values()->all()],
                        'line' => ['type' => 'string']]]]]], 0.6);
            $lines = collect(json_decode($r['content'], true)['lines'] ?? [])->keyBy('slide')
                ->merge(collect($fixed)->map(fn ($text, $slide) => ['slide' => $slide, 'line' => $text]));

            $done = 0;
            foreach ($changed as $slide => $text) {
                $line = trim($lines[$slide]['line'] ?? '');
                if ($line === '') {
                    continue;
                }
                Activity::step('llm', "voicing: ".(Narrator::slides()[$slide] ?? 'top story'), 0.3 + 0.7 * $done / $changed->count());
                $voice = Narrator::nextVoice();
                [$mp3, $seconds] = $narrator->speak($line, $voice);
                $file = $slide.'-'.Str::random(8).'.mp3';
                Narrator::disk()->put($file, $mp3);
                if ($prev = $old[$slide]->audio ?? null) {
                    Narrator::disk()->delete($prev);
                }
                Narration::updateOrCreate(['slide' => $slide], ['text' => $line, 'facts_hash' => sha1($text),
                    'audio' => $file, 'audio_seconds' => $seconds, 'voice' => $voice, 'model' => isset($fixed[$slide]) ? 'template' : $r['model']]);
                $done++;
            }
            $summary = "{$done} new lines";
        } catch (Throwable $e) {
            $summary = 'failed: '.Str::limit($e->getMessage(), 80);
            throw $e;
        } finally {
            Activity::finish('llm', $summary);
        }
    }
}
