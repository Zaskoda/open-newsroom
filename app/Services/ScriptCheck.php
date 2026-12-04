<?php

namespace App\Services;

use App\Jobs\ProduceBroadcast;
use App\Models\Advice;
use App\Models\Story;
use App\Support\Moods;

/**
 * The edition's script checked against the facts before it is recorded (`Jobs\ProduceBroadcast`, between writing and
 * voicing). Every line that belongs to a story (`story_id`) is held against that story's evidence: its facts, its
 * "what we know", its fact cards, what was already told on air about it, and its headlines only when it has neither
 * facts nor cards. A number that is in none of it, or the aggregator Upstract named, is a problem.
 *
 * No model call: in `act` mode a line is repaired by code. The sentence holding the problem is dropped when what is
 * left still says something; otherwise the line is told again from the story's own "what we know" (or its title).
 * Lines without a story (tosses, weather, markets, the analysts) are never touched, and no line is ever left empty.
 * In `advise` mode (the default until the owner has reviewed it) nothing changes: each problem goes into `advice`.
 */
class ScriptCheck
{
    public const PIECE = 'broadcast_check';

    /** What is left after dropping sentences must be at least this long, or two sentences, to stand as a report. */
    private const SUBSTANCE = 80;

    private const LEADS = '/^((?:Also today|In other news|Elsewhere|Turning to another story), )(.*)$/su';

    public function __construct(private StoryCheck $check = new StoryCheck) {}

    /**
     * @return array{segments: array, lines: int, problems: int, repaired: int}
     */
    public function run(array $segments, ?int $broadcastId, string $edition, ?string $mode = null): array
    {
        $mode ??= \App\Support\Modes::get(self::PIECE);   // the review page's switch, else BROADCAST_CHECK
        $stats = ['lines' => 0, 'problems' => 0, 'repaired' => 0];
        if (! in_array($mode, ['advise', 'act'], true)) {
            return ['segments' => $segments] + $stats;
        }
        $evidence = [];
        foreach ($segments as $si => $seg) {
            foreach ($seg['lines'] ?? [] as $li => $line) {
                if (empty($line['story_id']) || ! is_string($line['text'] ?? null) || ! ($s = Story::find($line['story_id']))) {
                    continue;
                }
                $stats['lines']++;
                $ev = $evidence[$s->id] ??= $this->evidence($s);
                $found = $this->problems($line['text'], $ev);
                if (! $found) {
                    continue;
                }
                $stats['problems'] += count($found);
                $fixed = $mode === 'act' ? $this->repair($line['text'], $ev, $s) : null;
                foreach ($found as $p) {
                    Advice::note(self::PIECE, $p['kind'], 'story', $s->id, ['broadcast' => $broadcastId, 'edition' => $edition, 'line' => $line['text']]
                        + array_filter(['number' => $p['number'] ?? null, 'repaired' => $fixed], fn ($v) => $v !== null), $mode === 'act');
                }
                if ($fixed !== null && $fixed !== $line['text']) {
                    $stats['repaired']++;
                    $mood = $line['mood'] ?? 'level';
                    $segments[$si]['lines'][$li] = ['text' => $fixed, 'beats' => Moods::beats($fixed, $mood), 'gestures' => Moods::gestures($fixed, $mood)] + $line;
                }
            }
        }
        if ($stats['lines']) {
            Advice::note(self::PIECE, 'checked', 'broadcast', $broadcastId, ['edition' => $edition, 'mode' => $mode] + $stats, $mode === 'act');
        }

        return ['segments' => $segments] + $stats;
    }

    /** What may be said about a story on air. Headlines count only for a story with no facts and no fact cards. */
    public function evidence(Story $s): string
    {
        $facts = $s->facts()->pluck('text')->implode("\n");
        $cards = $s->cards()->latest()->limit(8)->get()->map->line()->implode("\n");
        $parts = [$s->title, ...array_filter((array) ($s->known ?? []), 'is_string'), $facts, $cards,
            $s->happened_on?->format('l, F j Y'),
            // an update is written against what viewers were told before ("this morning we reported nine; now seven")
            ...collect($s->aired ?? [])->pluck('text')->filter()->all()];
        if ($facts === '' && $cards === '') {
            $parts[] = $s->headlines()->orderByDesc('published_at')->limit(20)->get()->map->englishTitle()->implode("\n");
        }

        return implode("\n", array_filter($parts));
    }

    /** @return array<int, array{kind: string, number?: string}> */
    public function problems(string $text, string $evidence): array
    {
        $out = array_map(fn ($n) => ['kind' => 'number', 'number' => (string) $n], $this->check->unsupportedNumbers($text, $evidence));
        if (stripos($text, 'upstract') !== false) {
            $out[] = ['kind' => 'upstract'];
        }

        return $out;
    }

    /** The line without what the evidence does not support; never empty, never a new model call. */
    public function repair(string $text, string $evidence, Story $s): string
    {
        $lead = preg_match(self::LEADS, $text, $m) ? $m[1] : '';
        $body = $lead !== '' ? $m[2] : $text;
        $kept = array_values(array_filter(preg_split('/(?<=[.!?])\s+/u', trim($body)), fn ($sen) => trim($sen) !== '' && ! $this->problems($sen, $evidence)));
        $left = trim(implode(' ', $kept));
        if (count($kept) < 2 && mb_strlen($left) < self::SUBSTANCE) {
            // too little left: told again from what we know (the bullets that pass), else the title
            $told = collect((array) ($s->known ?? []))->filter(fn ($k) => is_string($k) && trim($k) !== '' && ! $this->problems($k, $evidence))
                ->take(2)->map(fn ($k) => rtrim(trim($k), '.').'.');
            $left = $told->isNotEmpty() ? $told->implode(' ') : rtrim(trim($s->title), '.').'.';
        }
        $left = mb_strtoupper(mb_substr($left, 0, 1)).mb_substr($left, 1);

        return $lead !== '' ? ProduceBroadcast::lead($lead, $left) : $left;
    }
}
