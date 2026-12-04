<?php

namespace App\Views;

use App\Models\DailyDigest;
use App\Models\Location;
use App\Models\Narration;
use App\Services\DashboardData;
use App\Services\Narrator;

/**
 * What each page shows: page => [prop => closure]. Used twice:
 *   - Publisher runs every closure each minute and writes the results to the published
 *     SQLite (data/public.sqlite) — the VIEWS layer's only data source;
 *   - Published::props() hands the pages lazy readers of that file (live fallback if stale).
 * Admin and Status are not here: they are engine pages and always live.
 */
class Pages
{
    public function __construct(private DashboardData $data) {}

    public function all(): array
    {
        $d = $this->data;

        return [
            // the front page: one clear start, every card answers a question
            'today' => [
                'situation' => fn () => $d->situation(), 'summaries' => fn () => $d->summaries(),
                'daily' => fn () => DailyDigest::where('kind', 'public')->orderByDesc('date')->first()?->only(['content', 'updated_at', 'meta']),
                'here' => fn () => collect($d->locations())->firstWhere('is_home', true),
                'places' => fn () => collect($d->locations())->whereIn('layer', ['here', 'regular'])->values()->all(),
                'hereWarnings' => fn () => ($h = Location::where('is_home', true)->value('id')) ? $d->warnings($h) : [],
                'sky' => fn () => $d->sky(30), 'hazards' => fn () => $d->hazards(24, 2, 5), 'markets' => fn () => $d->markets(),
                'services' => fn () => $d->services(), 'pulse' => fn () => $d->pulse(),
                'interests' => fn () => array_slice(app(\App\Services\Interests::class)->streams(2)['highlights'] ?? [], 0, 6),
                'stories' => fn () => \App\Services\Stories::top(12, 0.3)->reject(fn ($s) => \App\Support\Kinds::leftOut($s->kind))->take(6)
                    ->map(fn ($s) => \App\Services\Stories::present($s))->values()->all(),
                // the analyst's spoken take on the last hour (the kiosk narration line for "What changed")
                'take' => fn () => \App\Models\Narration::where('slide', 'situation')->first()?->only(['text', 'updated_at']),
                'analystUp' => fn () => \App\Services\Analyst::reachable(),
                'watches' => fn () => $d->watches(),
                'hereAround' => fn () => ($h = Location::where('is_home', true)->first()) ? array_diff_key($d->around($h, false), ['layers' => 1]) : null,
            ],
            'stories' => ['stories' => fn () => \App\Services\Stories::top(60, 0.3)->reject(fn ($s) => \App\Support\Kinds::leftOut($s->kind))
                ->map(fn ($s) => \App\Services\Stories::present($s))->values()->all(),
                // ongoing situations whose many angles never became single stories (Mexico is home: its own pages cover it)
                'unconfirmed' => fn () => \App\Services\Stories::unconfirmed()->map(fn ($s) => \App\Services\Stories::present($s))->values()->all(),
                'threads' => fn () => collect(\App\Services\Stories::threads(5))->reject(fn ($t) => $t['country'] === 'Mexico')->values()->all()],
            'hazards' => ['hazards' => fn () => $d->hazards(72, 0, 150), 'warnings' => fn () => $d->warnings(), 'globe' => fn () => $d->globe()],
            'space' => ['space' => fn () => $d->space(), 'launches' => fn () => $d->launches(10), 'globe' => fn () => $d->globe(),
                'summaries' => fn () => $d->summaries()],
            'locations' => ['locations' => fn () => $d->locations(), 'summaries' => fn () => $d->summaries(),
                'hereForecast' => fn () => ($h = Location::where('is_home', true)->value('id')) ? $d->forecast($h) : null],
            'markets' => ['markets' => fn () => $d->markets(), 'trending' => fn () => $d->trending()],
            'daily' => ['days' => function () {
                // the public summary + the analyst's private notes for the same day (its memory), shown side by side
                try {
                    $notes = collect(app(\App\Services\Analyst::class)->memories('daily_notes', ['limit' => 14]))->keyBy('key');
                } catch (\Throwable) {
                    $notes = collect();
                }

                // 'claude' = a comparison summary written by Claude for the same day (shown beside the analyst's)
                $rows = DailyDigest::whereIn('kind', ['public', 'claude'])->orderByDesc('date')->limit(30)->get()->groupBy(fn ($x) => $x->date->toDateString());

                return $rows->take(14)->map(function ($g, $date) use ($notes) {
                    $pub = $g->firstWhere('kind', 'public');
                    $alt = $g->firstWhere('kind', 'claude');

                    return ['date' => $date, 'content' => $pub?->content, 'updated' => $pub?->updated_at->toIso8601String(), 'model' => $pub?->meta['model'] ?? null,
                        'claude' => $alt ? ['content' => $alt->content, 'updated' => $alt->updated_at->toIso8601String(), 'model' => $alt->meta['model'] ?? null] : null,
                        'notes' => $notes[$date]['content'] ?? null];
                })->values()->all();
            }, 'periods' => fn () => DailyDigest::whereIn('kind', ['weekly', 'monthly'])->orderByDesc('date')->limit(24)->get()
                ->map(fn ($x) => ['kind' => $x->kind, 'date' => $x->date->toDateString(), 'to' => $x->meta['to'] ?? null, 'content' => $x->content,
                    'model' => $x->meta['model'] ?? null, 'updated' => $x->updated_at->toIso8601String()])->all()],
            'pulse' => ['pulse' => fn () => $d->pulse()],
            'watches' => ['watches' => fn () => $d->watches(true)],
            'map' => ['layers' => fn () => \App\Support\Layers::all()],
            'sea' => ['sea' => fn () => $d->sea()],
            'air' => ['air' => fn () => $d->air()],
            'mesh' => ['mesh' => fn () => $d->mesh()],
            'planet' => ['planet' => fn () => $d->planet()],
            'supply' => ['supply' => fn () => $d->supply()],
            'travel' => ['travel' => fn () => $d->travel()],
            'interests' => ['streams' => fn () => app(\App\Services\Interests::class)->streams()],
            'cyber' => ['services' => fn () => $d->services(), 'cyber' => fn () => $d->cyber(15)],
            'reports' => ['reports' => fn () => $d->reports()],
            'claims' => ['claims' => fn () => app(\App\Services\Analyst::class)->claims(60)],
            'kiosk_log' => ['log' => fn () => $d->log(40), 'lastCheck' => fn () => $d->lastCheck(), 'watches' => fn () => $d->watches(),
                'home' => fn () => Location::where('is_home', true)->first(['name', 'timezone'])?->toArray()],
            'kiosk' => [
                'daily' => fn () => DailyDigest::where('kind', 'public')->orderByDesc('date')->first()?->only(['content', 'updated_at', 'meta']),
                'situation' => fn () => $d->situation(), 'markets' => fn () => $d->markets(), 'local' => fn () => $d->localNews(8),
                'trending' => fn () => $d->trending(), 'pulse' => fn () => $d->pulse(), 'locations' => fn () => $d->locations(),
                'headlines' => fn () => $d->headlines(10, 3), 'hazards' => fn () => $d->hazards(24, 1, 10), 'globe' => fn () => $d->globe(),
                'space' => fn () => $d->space(), 'launches' => fn () => $d->launches(5), 'summaries' => fn () => $d->summaries(),
                'home' => fn () => $this->home(), 'sky' => fn () => $d->sky(), 'narration' => fn () => Narration::forKiosk(),
                'narrationSettings' => fn () => Narrator::settings(), 'watches' => fn () => $d->watches(),
                'hereAround' => fn () => ($h = Location::where('is_home', true)->first()) ? array_diff_key($d->around($h, false), ['layers' => 1]) : null,
                'planet' => fn () => $d->planet(),
                'stories' => fn () => \App\Services\Stories::top(14, 0.5)->reject(fn ($s) => \App\Support\Kinds::leftOut($s->kind) || ! $s->written_at)->take(6)
                    ->map(fn ($s) => \App\Services\Stories::present($s))->values()->all(),
            ],
        ];
    }

    /** Home location + its hourly forecast (kite chart, weather slide). */
    public function home(): ?array
    {
        $home = Location::where('is_home', true)->first();

        return $home ? ['id' => $home->id, 'name' => $home->name, 'timezone' => $home->timezone,
            'forecast' => $this->data->forecast($home->id)] : null;
    }
}
