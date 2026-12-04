<?php

namespace App\Support;

use App\Models\Setting;

/**
 * The Broadcast's cast: every reporter is an animal with a pun for a name, a voice from the Voice studio (since
 * 2026-11-28 Kokoro's natural voices, `kokoro-…`: one each, and blends of two where the single voices ran out; a woman's
 * for a woman, a man's for a man, British for those who were British; Piper says the line if Kokoro is away),
 * and a face from the reporter-faces kit. No animal is used twice.
 *
 * - The anchor is almost always the same (ANCHOR_CHANCE); now and then a stand-in fills in and says so.
 * - Every other desk has three reporters: a weekday morning one, a weekday evening one and a WEEKEND one (the owner,
 *   2026-11-30: two editions a day, so the former midday reporters work Saturdays and Sundays, both editions). An
 *   edition gets its shift's reporter most of the time (SHIFT_CHANCE), otherwise another fills the slot: on weekdays
 *   only the weekday crew fills in. Science & health has two reporters (morning, evening, also at weekends);
 *   technology has one, and so do world politics and US politics (since 2026-12-01): one person to a role is on every
 *   edition.
 * - Two desks are presented by data analysts, whose streams they are (DATA_DESKS): space weather (Luna Ringtail) and
 *   the cyber report (Penny Golin).
 * - Ask and Today are answered by the main anchor (the `analyst` face), who is on every page.
 *
 * The definitions are config (config/cast.php: the starter cast; a pack overlays it); changes made on the Cast page
 * (name, voice, speaker, speed, faces) are saved per person.
 */
class Cast
{
    /** The slots: what each covers (config cast.roles). */
    public static function roleDefs(): array
    {
        return (array) config('cast.roles', []);
    }

    /** Desks presented by a data analyst: desk => [person id, the role shown on the lower third] (config cast.data_desks). */
    public static function dataDesks(): array
    {
        return (array) config('cast.data_desks', []);
    }

    /** Everyone as defined (config cast.people): id => person, before the Cast page's saved changes. */
    public static function defs(): array
    {
        return (array) config('cast.people', []);
    }


    /** Everyone, with saved changes applied: id => person (id, key = role, role label, covers, avatars, …). */
    public static function people(): array
    {
        $saved = Setting::get('broadcast_people', []);

        return collect(self::defs())->map(function ($p, $id) use ($saved) {
            $look = array_merge(['variant' => null, 'outfitColor' => null, 'accent' => null, 'hat' => null, 'hatColor' => null, 'extras' => []], $p['look']);
            $person = array_merge($p, ['id' => $id, 'key' => $p['role'], 'role' => self::roleDefs()[$p['role']]['role'], 'slot' => $p['role'],
                'covers' => self::roleDefs()[$p['role']]['covers'], 'speaker' => $p['speaker'] ?? null, 'avatars' => [$look],
                'intro' => self::intro($p)], array_intersect_key($saved[$id] ?? [], array_flip(['name', 'voice', 'speaker', 'speed', 'avatars'])));
            unset($person['look']);

            return $person;
        })->all();
    }

    /** The slots, each with its people: role => [role, covers, people => [...]]. */
    public static function roles(): array
    {
        $people = collect(self::people());

        return collect(self::roleDefs())->map(fn ($r, $k) => $r + ['key' => $k, 'people' => $people->where('slot', $k)->values()->all()])->all();
    }

    /**
     * Who is on for an edition: role => person. The anchor, or (rarely) a stand-in who says whose chair it is
     * (`filling_in_for`); each desk, its shift's reporter most of the time, otherwise one of the other two.
     */
    public static function forEdition(string $edition, ?\Carbon\CarbonInterface $day = null): array
    {
        $weekend = ($day ?? now(Home::tz()))->isWeekend();
        $out = [];
        foreach (self::roles() as $k => $r) {
            if ($k === 'field' || $k === 'data' || $k === 'host') {
                continue;   // the shows' presenters (config/shows.php) are not in the news editions   // assigned to stories (Support/Following) or on air when their data says something (Support/Analysts)
            }
            $ppl = collect($r['people']);
            if ($ppl->isEmpty()) {
                continue;
            }
            if ($ppl->count() === 1) {   // one reporter (technology): on every edition
                $out[$k] = $ppl->first();

                continue;
            }
            if ($k === 'anchor' && $edition === 'overnight' && ($owl = $ppl->firstWhere('id', 'howard'))) {
                $out[$k] = $owl;   // the overnight edition is Howard Hooten's, the owl: the night is his

                continue;
            }
            if ($k === 'anchor' || $k === 'analyst') {
                $main = $ppl->firstWhere('shift', 'main');
                $p = mt_rand() / mt_getrandmax() < (float) config('cast.anchor_chance', 0.9) || $ppl->count() < 2 ? $main
                    : self::pick($ppl->where('shift', '!=', 'main')) + ['filling_in_for' => $main['name']];
            } else {
                // the weekend reporter on Saturdays and Sundays; else the edition's shift (overnight: the evening shift stays on)
                $home = ($weekend ? $ppl->firstWhere('shift', 'weekend') : null) ?? $ppl->firstWhere('shift', $edition === 'overnight' ? 'evening' : $edition);
                // who fills in: anyone else at weekends; on weekdays the weekday crew only
                $pool = $ppl->reject(fn ($x) => $x['id'] === ($home['id'] ?? null) || (! $weekend && $x['shift'] === 'weekend'));
                $p = $home && (mt_rand() / mt_getrandmax() < (float) config('cast.shift_chance', 0.6) || $pool->isEmpty()) ? $home : self::pick($pool->isNotEmpty() ? $pool : $ppl);
            }
            $out[$k] = $p;
        }
        $people = self::people();
        foreach (self::dataDesks() as $desk => [$id, $role]) {
            if (isset($people[$id])) {
                $out[$desk] = ['role' => $role] + $people[$id];
            }
        }

        return $out;
    }

    /** Who is "on" right now (the kiosks' faces): the anchor, each desk's reporter for the current shift, and the face that answers Ask (`analyst`: the main anchor). */
    public static function current(?string $tz = null): array
    {
        $now = now($tz ?? Home::tz());
        $shift = (int) $now->format('G') < 13 ? 'morning' : 'evening';   // two editions a day: the morning shift until 1 pm

        $on = collect(self::roles())->filter(fn ($r) => $r['people'])->map(function ($r, $k) use ($shift, $now) {
            $ppl = collect($r['people']);
            if (in_array($k, ['anchor', 'analyst'], true)) {
                return $ppl->firstWhere('shift', 'main') ?? $r['people'][0];
            }

            return ($now->isWeekend() ? $ppl->firstWhere('shift', 'weekend') : null) ?? $ppl->firstWhere('shift', $shift) ?? $r['people'][0];
        })->all();
        // Ask and Today: a pack may give an analyst of its own (role `analyst`); otherwise the main anchor answers
        if (! isset($on['analyst']) && isset($on['anchor'])) {
            $on['analyst'] = $on['anchor'];
        }

        return $on;
    }

    /** Compatibility: role => the person on now. */
    public static function all(): array
    {
        return self::current();
    }

    /** One at random, from PHP's own generator (mt_rand), so a seeded test always gets the same crew; Collection::random can't be seeded. */
    private static function pick(\Illuminate\Support\Collection $xs): array
    {
        $xs = $xs->values();

        return $xs[mt_rand(0, $xs->count() - 1)];
    }

    /** One of a person's faces (random when there are several), or null for the kit's default. */
    public static function pickAvatar(array $person): ?array
    {
        $a = $person['avatars'] ?? [];

        return $a ? $a[array_rand($a)] : null;
    }

    /**
     * One voice per person. A voice is a speaker, whatever the quality: en_US-lessac-high and en_US-lessac-medium are
     * the same person, so they count as one voice.
     */
    public static function voiceKey(string $voice, ?int $speaker): string
    {
        return preg_replace('/-(x_low|low|medium|high)$/', '', $voice).':'.($speaker ?? '');
    }

    /** Who already has this voice (other than $except), or null. */
    public static function holderOf(string $voice, ?int $speaker, ?string $except = null): ?array
    {
        $key = self::voiceKey($voice, $speaker);

        return collect(self::people())->first(fn ($p) => $p['id'] !== $except && self::voiceKey($p['voice'], $p['speaker'] ?? null) === $key);
    }

    /** $id takes this voice; whoever had it gets $id's old one in exchange. */
    public static function takeVoice(string $id, string $voice, ?int $speaker): ?array
    {
        $me = self::people()[$id];
        $holder = self::holderOf($voice, $speaker, $id);
        if ($holder) {
            self::save($holder['id'], ['voice' => $me['voice'], 'speaker' => $me['speaker'] ?? null]);
        }
        self::save($id, ['voice' => $voice, 'speaker' => $speaker]);

        return $holder;
    }

    public static function save(string $id, array $changes): void
    {
        $saved = Setting::get('broadcast_people', []);
        $saved[$id] = array_merge($saved[$id] ?? [], $changes);
        Setting::put('broadcast_people', $saved);
    }

    private static function intro(array $p): string
    {
        $first = strtok($p['name'], ' ');

        return match ($p['role']) {
            'anchor' => "Good evening. I'm {$p['name']}, and this is ".config('newsroom.name').'.',
            'analyst' => "Hi, I'm {$p['name']}. Ask me anything about what ".config('newsroom.name').' knows.',
            'weather' => "Hello, I'm {$p['name']}. Let's look at the sky.",
            'business' => "I'm {$p['name']}. Here's how the markets moved.",
            'host' => "I'm {$p['name']}.",
            default => "Thanks. I'm {$p['name']}, on the ".strtolower(self::roleDefs()[$p['role']]['role']).'.',
        };
    }
}
