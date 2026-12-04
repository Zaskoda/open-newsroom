<?php

namespace App\Support;

use App\Models\Broadcast;
use App\Services\Narrator;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * What the shows written from data share (The Rounds, The Long Way Round, On the Hour): the shape of a line
 * (docs/BROADCAST.md, "Script format") and voicing every line through the Voice studio, as ProduceBroadcast does.
 */
class ShowVoices
{
    /** One line of a script. */
    public static function line(string $speaker, string $text, string $chyron, array $visuals, array $extra = []): array
    {
        $mood = $extra['mood'] ?? Moods::forText($text, 'warm');

        return array_filter(array_merge(['speaker' => $speaker, 'text' => $text, 'chyron' => $chyron, 'visuals' => array_values(array_filter($visuals)),
            'mood' => $mood, 'beats' => Moods::beats($text, $mood), 'gestures' => Moods::gestures($text, $mood)], $extra),
            fn ($v) => $v !== null && $v !== []);
    }

    /**
     * Voice every line (speaker key → person with voice, speaker, speed, name, role, avatar); returns the total seconds.
     * A line whose voice fails keeps a reading-speed duration, so the show still plays (with captions).
     */
    public static function record(Broadcast $b, array &$segments, array $speakers, Narrator $narrator, float $pace = 1.0): float
    {
        $disk = Storage::build(['driver' => 'local', 'root' => storage_path("app/broadcast/{$b->id}")]);
        $total = 0;
        $n = 0;
        foreach ($segments as &$seg) {
            foreach ($seg['lines'] as &$line) {
                $m = $speakers[$line['speaker']];
                try {
                    [$mp3, $secs] = $narrator->speak($line['text'], $m['voice'], $m['speaker'] ?? null, (float) $m['speed'] * $pace);
                    $file = sprintf('%02d.mp3', ++$n);
                    $disk->put($file, $mp3);
                    $line += ['audio' => $file, 'seconds' => round($secs, 1)];
                } catch (Throwable) {
                    $line += ['audio' => null, 'seconds' => round(max(2, str_word_count($line['text']) / 2.6), 1)];
                }
                $line += ['name' => $m['name'], 'role' => $m['role'], 'avatar' => $m['avatar'] ?? null];
                $total += $line['seconds'] + 0.6;
            }
            unset($line);
        }
        unset($seg);

        return $total;
    }

    /** Keep the newest $keep broadcasts of a show (and their audio). */
    public static function prune(string $show, int $keep): void
    {
        foreach (Broadcast::where('show', $show)->orderByDesc('id')->skip($keep)->take(500)->get() as $old) {
            Storage::deleteDirectory("broadcast/{$old->id}");
            $old->delete();
        }
    }
}
