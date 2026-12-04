<?php

namespace App\Support;

use App\Models\Setting;

/**
 * The modes of the pieces that run advisory first: advise (record what it would do in `advice`), act (do it, and record
 * it as done), and for the broadcast script check also off. The review page (/review) switches them; a switch is a
 * `Setting` ('modes'), read before the env default in config (DATA_FACTS_MODE, BROADCAST_CHECK, STORIES_SCOPE_MODE), so
 * the env values stay the defaults until the page sets one. Every switch is kept with who and when ('mode_switches').
 *
 * Read on every use (one indexed row), not cached: a queue worker runs for hours and must see a switch at once.
 */
class Modes
{
    public const PIECES = [
        'data_facts' => ['label' => 'Data as facts', 'config' => 'engine.data_facts.mode', 'modes' => ['advise', 'act'],
            'about' => 'measurements attached to the story about them, or starting a story (stories:data)'],
        'broadcast_check' => ['label' => 'Broadcast script check', 'config' => 'engine.broadcast.check', 'modes' => ['advise', 'act', 'off'],
            'about' => 'each edition\'s story lines held against the story\'s evidence before recording; act repairs the line'],
        'scopes' => ['label' => 'Scopes', 'config' => 'engine.stories.scope.mode', 'modes' => ['advise', 'act'],
            'about' => 'headlines attached or released by a story\'s scope, pairs proposed by scope, connections shown'],
    ];

    /** The mode of a piece now: the page's switch if there is one, else the config (env) value. */
    public static function get(string $piece): string
    {
        $set = (Setting::get('modes', [])[$piece]['mode'] ?? null);

        return self::normal($piece, $set ?? config(self::PIECES[$piece]['config']));
    }

    public static function acting(string $piece): bool
    {
        return self::get($piece) === 'act';
    }

    /** A value as one of the piece's modes: anything but advise/act is off where the piece has off, else advise. */
    public static function normal(string $piece, mixed $value): string
    {
        $modes = self::PIECES[$piece]['modes'];
        if (in_array($value, ['advise', 'act'], true)) {
            return $value;
        }

        return in_array('off', $modes, true) ? 'off' : 'advise';
    }

    public static function set(string $piece, string $mode, string $by): void
    {
        abort_unless(isset(self::PIECES[$piece]) && in_array($mode, self::PIECES[$piece]['modes'], true), 422);
        $from = self::get($piece);
        $all = Setting::get('modes', []);
        $all[$piece] = ['mode' => $mode, 'at' => now()->toIso8601String(), 'by' => $by];
        Setting::put('modes', $all);
        if ($from !== $mode) {
            $log = Setting::get('mode_switches', []);
            $log[] = ['piece' => $piece, 'from' => $from, 'to' => $mode, 'at' => now()->toIso8601String(), 'by' => $by];
            Setting::put('mode_switches', array_slice($log, -50));
        }
    }

    /** Every piece with its mode, where it comes from, and its last switch (for the review page). */
    public static function all(): array
    {
        $set = Setting::get('modes', []);

        return collect(self::PIECES)->map(fn ($p, $k) => ['key' => $k, 'label' => $p['label'], 'about' => $p['about'], 'modes' => $p['modes'],
            'mode' => self::get($k), 'from' => isset($set[$k]) ? 'page' : 'env', 'default' => self::normal($k, config($p['config'])),
            'switched' => $set[$k] ?? null])->values()->all();
    }

    public static function history(int $n = 12): array
    {
        return array_reverse(array_slice(Setting::get('mode_switches', []), -$n));
    }
}
