<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Broadcast extends Model
{
    protected $guarded = [];

    protected $casts = ['segments' => 'array', 'data' => 'array', 'date' => 'date'];

    /**
     * The four editions and when each airs, in the order of the day (next() walks them in this order). the owner's
     * timetable since 2026-11-28: six, noon, six and ten, each produced from a quarter of an hour before
     * (config/engine.php, schedules). The key `overnight` is the nightly edition, at ten: it used to air at 02:00,
     * and the key is kept because the editions already made, the recordings and the cast's shifts carry it. It is
     * still the calmer one (ProduceBroadcast), and it is called "nightly" wherever a person reads or hears it (named()).
     */
    /**
     * The editions produced each day and when they air (home time): a quarter of an hour after production starts.
     * Two a day since 2026-11-30 (the owner: fewer shows, so the analyst has room to read articles): the morning one once
     * the American markets have opened (09:30 in New York is 08:30 at home in winter, 07:30 in summer), and the evening.
     * `midday` and `overnight` can still be produced by hand, and old recordings keep those names.
     */
    public const EDITIONS = ['morning' => '09:15', 'evening' => '17:45'];

    /** An edition's name for people: the key, except that `overnight` is "nightly". */
    public static function named(?string $edition): string
    {
        return $edition === 'overnight' ? 'nightly' : (string) $edition;
    }

    /** The edition that airs next after $after (default now; home time): [name, Carbon]. */
    public static function next(string $tz, ?\Carbon\CarbonInterface $after = null): array
    {
        $now = $after ? $after->copy()->tz($tz) : now($tz);
        foreach ([0, 1] as $day) {
            foreach (self::EDITIONS as $name => $hm) {
                $at = $now->copy()->addDays($day)->setTimeFromTimeString($hm);
                if ($at->gt($now)) {
                    return [$name, $at];
                }
            }
        }

        return ['morning', $now->copy()->addDay()->setTimeFromTimeString(self::EDITIONS['morning'])];
    }

    /**
     * The show being produced right now, if any (a "producing" row younger than health.stuck_after; an older one is a
     * crash, not work). The queue's one worker is busy with it, so model work waits until it is done.
     */
    public static function producing(): ?self
    {
        return self::where('status', 'producing')->where('created_at', '>=', now()->subMinutes((int) config('engine.health.stuck_after', 90)))
            ->orderByDesc('id')->first();
    }

    /** What a person calls what is being made: "the evening edition", or a show's name. */
    public function spokenName(): string
    {
        return $this->show === 'news' ? 'the '.self::named($this->edition).' edition' : $this->title();
    }

    /** The show's name on screen (config/shows.php). */
    public function title(): string
    {
        return $this->data['title'] ?? config("shows.shows.{$this->show}.title") ?? config('newsroom.name');
    }

    /** For pages: everything the kiosk and the Briefing page need, with audio URLs. */
    public function present(): array
    {
        return ['id' => $this->id, 'show' => $this->show, 'title' => $this->title(), 'parent_id' => $this->parent_id, 'edition' => $this->edition, 'date' => $this->date->toDateString(), 'seconds' => round($this->seconds),
            'model' => $this->model, 'brand' => $this->data['brand'] ?? null, 'dressed' => $this->data['dressed'] ?? null, 'produced' => $this->updated_at->toIso8601String(),
            'segments' => collect($this->segments ?? [])->map(fn ($s) => array_merge($s, ['lines' => collect($s['lines'])->map(fn ($l) => array_merge($l,
                ['url' => $l['audio'] ? "/broadcast/{$this->id}/{$l['audio']}" : null]))->all()]))->all()];
    }
}
