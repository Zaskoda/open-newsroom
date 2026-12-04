<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Support\Notify;
use Illuminate\Console\Command;

/**
 * The hourly update Archon (optional) says aloud, in its calm voice: what the owner picked on the Admin page (Setting
 * archon_bulletin), from the newsroom's own data. Scheduled only when ARCHON_URL is set. Bitcoin first among money, as everywhere.
 */
class ArchonBulletin extends Command
{
    protected $signature = 'archon:bulletin {--dry : print it, don\'t send}';

    protected $description = "Archon's hourly spoken update (weather, Bitcoin, … as chosen in Admin)";

    /** What can go in it, in the order it is said. */
    public const ITEMS = ['weather' => 'Weather at Here', 'bitcoin' => 'Bitcoin', 'markets' => 'Stock markets', 'top_story' => 'The top story',
        'watches' => 'Open watches', 'next_edition' => 'The next Broadcast edition', 'backlog' => "The model's backlog"];

    public function handle(): int
    {
        $want = Setting::get('archon_bulletin', ['weather', 'bitcoin']);
        if (! $want) {
            return self::SUCCESS;
        }
        $tz = \App\Support\Home::tz();
        $now = now($tz);
        $parts = [];
        $q = collect(app(\App\Services\DashboardData::class)->markets()['quotes'] ?? [])->keyBy('symbol');
        foreach (array_keys(self::ITEMS) as $item) {
            if (! in_array($item, $want, true)) {
                continue;
            }
            $parts[] = match ($item) {
                'weather' => $this->weather(),
                'bitcoin' => ($b = $q['BTC-USD'] ?? null) ? sprintf('Bitcoin is at %s dollars%s.', number_format(round($b['price'], -2)),
                    $b['change_pct'] === null ? '' : (abs($b['change_pct']) < 0.15 ? ', about where it started the day' : sprintf(', %s %s percent today', $b['change_pct'] > 0 ? 'up' : 'down', number_format(abs($b['change_pct']), 1)))) : null,
                'markets' => (new \App\Support\MarketTalk(now()))->line($q->except(['BTC-USD', 'MXN=X', 'CL=F', 'GC=F'])->all()),
                'top_story' => ($s = \App\Services\Stories::top(5, 0.5)->reject(fn ($s) => \App\Support\Kinds::leftOut($s->kind))->first()) ? 'The top story: '.rtrim($s->title, '.').'.' : null,
                'watches' => ($n = \App\Models\Watch::open()->whereIn('level', ['heads_up', 'urgent'])->count()) ? "{$n} watch".($n > 1 ? 'es are' : ' is').' open.' : 'No watches are open.',
                'next_edition' => (function () use ($tz) {
                    [$name, $at] = \App\Models\Broadcast::next($tz);

                    return "The next ".config('newsroom.name')." is the {$name} edition at ".$at->format('g:i').'.';
                })(),
                'backlog' => ($n = \Illuminate\Support\Facades\DB::table('jobs')->count()) ? config('newsroom.notify.analyst_name', 'The language model')." has {$n} job".($n > 1 ? 's' : '').' waiting.' : config('newsroom.notify.analyst_name', 'The language model').' is all caught up.',
            };
        }
        $parts = array_values(array_filter($parts));
        $hour = $now->format('g').($now->hour === 12 ? ' noon' : ($now->hour === 0 ? ' midnight' : " o'clock"));
        $text = "It's {$hour}. ".implode(' ', $parts);
        if ($this->option('dry')) {
            $this->line($text);

            return self::SUCCESS;
        }
        Notify::send(['level' => 'notice', 'title' => "It's ".$now->format('g:i a'), 'text' => implode(' ', $parts), 'speak' => $text, 'voice' => 'calm',
            'icon' => 'clock', 'expression' => 'pleased']);

        return self::SUCCESS;
    }

    private function weather(): ?string
    {
        $home = app(\App\Views\Pages::class)->home();
        $c = $home['forecast']['current'] ?? null;
        if (! $c) {
            return null;
        }
        $label = strtolower(\App\Support\WeatherCodes::label($c['code'] ?? 0));
        $today = $home['forecast']['daily'][0] ?? null;

        return sprintf('In %s it is %d degrees and %s%s.', $home['name'], round($c['temp']), $label, $today ? sprintf(', with a high of %d', round($today['max'])) : '');
    }
}
