<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

/**
 * Studio (how it looks and sounds): galleries beside the Backdrops one (docs/PLAN-NAVIGATION.md Phase 3, principle 5:
 * siblings get the same treatment). Looking only: every change is still made on the Cast page, one person at a time.
 */
class StudioController extends Controller
{
    /** Every cast member's faces (Support/Cast: saved avatars, or the kit's default), to see by mood and by outfit. */
    public function faces(): Response
    {
        return Inertia::render('StudioFaces', ['people' => fn () => self::people(), 'roles' => fn () => self::roles()]);
    }

    /** Every cast member's voice with a play button (the preview route), and the voices nobody has yet. */
    public function voices(): Response
    {
        return Inertia::render('StudioVoices', ['people' => fn () => self::people(), 'roles' => fn () => self::roles(),
            // the Voice studio's list ({id, accent, name, quality, speakers: [{id, name}]}); empty when it cannot be reached
            'voices' => fn () => \App\Services\Narrator::availableVoices()]);
    }

    private static function people(): array
    {
        return collect(\App\Support\Cast::people())->map(fn ($p) => ['id' => $p['id'], 'key' => $p['key'], 'slot' => $p['slot'], 'name' => $p['name'], 'role' => $p['role'],
            'shift' => $p['shift'] ?? null, 'avatars' => $p['avatars'] ?? [], 'voice' => $p['voice'], 'speaker' => $p['speaker'] ?? null, 'speed' => (float) ($p['speed'] ?? 1),
            'intro' => $p['intro'] ?? '', 'voiceKey' => \App\Support\Cast::voiceKey($p['voice'], $p['speaker'] ?? null)])->values()->all();
    }

    private static function roles(): array
    {
        return collect(\App\Support\Cast::roleDefs())->map(fn ($r, $k) => ['key' => $k, 'role' => $r['role']])->values()->all();
    }
}
