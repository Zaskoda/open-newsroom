<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Location;
use App\Models\Point;
use App\Models\Watch;

/**
 * Everything with a position, as map features, by layer. One list feeds the zoomable map, the globe and the place
 * pages, and each layer has one icon and colour everywhere (resources/js/lib/layers.ts).
 * Feature: [id, layer, lat, lon, title, size 0–3, at (unix), url, detail].
 */
class Layers
{
    /** $mesh: include mesh nodes (thousands of them: the Mesh page and place maps want them, the world map doesn't). */
    public static function all(bool $mesh = false): array
    {
        $f = [];
        $ev = fn (string $layer, $q) => $q->whereNotNull('latitude')->orderByDesc('occurred_at')->limit(400)->get()
            ->map(fn ($e) => self::feature("e{$e->id}", $layer, (float) $e->latitude, (float) $e->longitude, $e->title, (int) $e->severity,
                $e->occurred_at->getTimestamp(), $e->url, self::eventDetail($e)))->all();
        $f['quakes'] = $ev('quakes', Event::where('kind', 'earthquake')->where('occurred_at', '>=', now()->subDays(2)));
        $f['storms'] = $ev('storms', Event::where('kind', 'storm')->where('occurred_at', '>=', now()->subHours(12)));
        $f['disasters'] = $ev('disasters', Event::where('kind', 'gdacs')->where('occurred_at', '>=', now()->subDays(7))->where('data->type', '!=', 'DR'));
        foreach (config('engine.layers.extra_events', []) as $layer => $kinds) {   // later phases add theirs here (fires, eonet…)
            $f[$layer] = $ev($layer, Event::whereIn('kind', $kinds)->where('occurred_at', '>=', now()->subDays(3)));
        }
        foreach (Point::when(! $mesh, fn ($q) => $q->where('kind', 'not like', 'mesh_%'))->get()->groupBy('kind') as $kind => $pts) {
            $f[$kind] = $pts->map(fn ($p) => self::feature("p{$p->id}", $kind, $p->latitude, $p->longitude, $p->name, $p->status,
                $p->seen_at?->getTimestamp(), $p->data['url'] ?? null, $p->data['summary'] ?? null))->values()->all();
        }
        $f['places'] = Location::ordered()->get()->map(fn ($l) => self::feature("l{$l->id}", 'places', $l->latitude, $l->longitude, $l->name,
            ['here' => 3, 'regular' => 2, 'favorite' => 1][$l->layer] ?? 0, null, "/locations/{$l->id}", Location::LAYERS[$l->layer] ?? null))->all();
        $f['watches'] = Watch::open()->where('level', '!=', 'quiet')->whereNotNull('latitude')->get()
            ->map(fn ($w) => self::feature("w{$w->id}", 'watches', $w->latitude, $w->longitude, $w->title, $w->level === 'urgent' ? 3 : 2,
                $w->started_at->getTimestamp(), $w->url, $w->why))->all();

        return array_filter($f);
    }

    private static function feature(string $id, string $layer, float $lat, float $lon, string $title, int $size, ?int $at, ?string $url, ?string $detail): array
    {
        return ['id' => $id, 'layer' => $layer, 'lat' => round($lat, 4), 'lon' => round($lon, 4), 'title' => $title, 'size' => $size,
            'at' => $at, 'url' => $url, 'detail' => $detail];
    }

    private static function eventDetail(Event $e): ?string
    {
        return match ($e->kind) {
            'earthquake' => isset($e->data['depth_km']) ? sprintf('%d km deep', $e->data['depth_km']) : null,
            'storm' => $e->data['movement'] ?? null,
            default => $e->data['summary'] ?? ($e->data['place'] ?? null),
        };
    }
}
