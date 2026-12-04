<?php

namespace App\Services;

use App\Models\DailyDigest;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Kiosk narration: a short spoken line per slide, like a radio news commentator giving
 * "the summary of the summary". facts() gives each slide's key facts as plain text (from the
 * same data the slide shows); the analyst writes the lines; Piper (a local text-to-speech
 * container) speaks them; `lame` turns the WAV into a small MP3.
 */
class Narrator
{
    /** Slides that get a line (clocks and webcams speak for themselves). */
    public const SLIDES = [
        'daily' => 'Today in brief', 'situation' => 'What changed', 'weather' => 'Weather', 'news' => 'Headlines',
        'hazards' => 'Hazards', 'local' => 'Local',   // named for home by slides()
        'markets' => 'Markets', 'pulse' => 'Pulse: odds & attention',
        'space' => 'Space weather & HF', 'launches' => 'Upcoming launches', 'clocks' => 'Time, sun & moon', 'sky' => 'Sky & calendar',
    ];

    /** SLIDES, with the local slide named for home ("Lisbon & Lisbon District"). */
    public static function slides(): array
    {
        $local = \App\Support\Home::local();
        $region = \App\Support\Home::region();

        return ['local' => $region && $region !== $local ? "{$local} & {$region}" : $local] + self::SLIDES;
    }

    public const DEFAULTS = ['enabled' => true, 'quiet_from' => '22:00', 'quiet_to' => '07:00', 'volume' => 0.8,
        'voices' => ['kokoro-af_heart'], 'unmute_at' => 0];   // unmute_at: an "unmute every kiosk" from admin beats older local mutes   // several = they take turns, a different voice for each new line

    public function __construct(private DashboardData $data) {}

    public static function settings(): array
    {
        return array_merge(self::DEFAULTS, Setting::get('narration', []));
    }

    /**
     * Lines written by code, not the model: times and dates must be exact. slide => text.
     * The clock line only changes at day-part boundaries (morning/afternoon/…), sunrise/sunset and
     * midnight, so it is re-voiced a few times a day.
     */
    public function fixedLines(): array
    {
        $home = app(\App\Views\Pages::class)->home();
        if (! $home) {
            return [];
        }
        $tz = $home['timezone'];
        $now = now($tz);
        $h = $now->hour;
        $greet = match (true) {
            $h >= 5 && $h < 12 => "Good morning from {$home['name']}.",
            $h >= 12 && $h < 18 => "Good afternoon from {$home['name']}.",
            $h >= 18 && $h < 22 => "Good evening from {$home['name']}.",
            default => "It's late at night in {$home['name']}.",
        };
        $parts = [$greet, "It's {$now->format('l')}, the ".self::ordinal($now->day)." of {$now->format('F')}."];

        $days = $home['forecast']['daily'] ?? [];
        $today = collect($days)->first(fn ($d) => Carbon::createFromTimestamp($d['t'], $tz)->isSameDay($now));
        $tomorrow = collect($days)->first(fn ($d) => Carbon::createFromTimestamp($d['t'], $tz)->isSameDay($now->copy()->addDay()));
        if ($today) {
            $rise = Carbon::createFromTimestamp($today['sunrise'], $tz);
            $set = Carbon::createFromTimestamp($today['sunset'], $tz);
            if ($now->lt($rise)) {
                $parts[] = 'The sun rises at '.self::time($rise).'.';
            } elseif ($now->lt($set)) {
                $parts[] = 'Sunset is at '.self::time($set).'.';
            } else {
                $parts[] = 'The sun set at '.self::time($set).($tomorrow ? ' and rises tomorrow at '.self::time(Carbon::createFromTimestamp($tomorrow['sunrise'], $tz)) : '').'.';
            }
        }

        $m = \App\Support\Moon::phase();
        $lit = (int) (round($m['illumination'] * 20) * 5);
        $parts[] = match ($m['name']) {
            'full moon' => 'The moon is full tonight.',
            'new moon' => 'It is a new moon, so the night sky is dark.',
            default => "The moon is a {$m['name']}, about {$lit} percent lit.",
        };
        if ($m['name'] !== 'full moon') {
            $full = Carbon::createFromTimestamp($m['next_full'], $tz);
            $parts[] = $full->isSameDay($now->copy()->addDay()) ? 'Full moon tomorrow.'
                : "The next full moon is on {$full->format('l')} the ".self::ordinal($full->day).'.';
        }

        // a daylight-saving change among Here + Regulars in the next two weeks
        $changes = \App\Models\Location::watched()->get()->map(fn ($l) => ['name' => $l->name] + \App\Services\DashboardData::clock($l->timezone))
            ->filter(fn ($c) => $c['next'] && strtotime($c['next']['at']) < time() + 14 * 86400)->groupBy(fn ($c) => substr($c['next']['at'], 0, 10))->sortKeys();
        if ($changes->isNotEmpty()) {
            $first = $changes->first();
            $d = Carbon::parse($first->first()['next']['at'])->setTimezone($tz);
            $names = $first->pluck('name');
            $parts[] = 'On '.$d->format('l').' the '.self::ordinal($d->day).', clocks change in '
                .($names->count() > 3 ? $names->take(3)->implode(', ').' and '.($names->count() - 3).' other places' : $names->implode(' and ')).'.';
        }

        // top stories: the kiosk programme shows one every third slide; the line is the story's title + first known fact
        $stories = [];
        foreach (\App\Services\Stories::top(14, 0.5)->reject(fn ($s) => \App\Support\Kinds::leftOut($s->kind) || ! $s->written_at)->take(6) as $s) {
            $stories['story-'.$s->id] = 'Top story. '.rtrim($s->title, '.').'. '.($s->known[0] ?? '');
        }

        return ['clocks' => implode(' ', $parts), 'sky' => $this->skyLine($tz)] + $stories;
    }

    /** Holidays today/tomorrow, then the next few sky events worth hearing about. */
    private function skyLine(string $tz): string
    {
        $sky = $this->data->sky(45);
        $now = now($tz);
        $when = function (string $date) use ($now, $tz) {
            $d = Carbon::parse($date, $tz);
            $days = (int) $now->copy()->startOfDay()->diffInDays($d->copy()->startOfDay());

            return match (true) {
                $days === 0 => 'today', $days === 1 => 'tomorrow',
                $days < 7 => 'on '.$d->format('l'),
                default => 'on '.$d->format('l').' the '.self::ordinal($d->day).($days > 25 ? ' of '.$d->format('F') : ''),
            };
        };
        $parts = [];
        foreach (['holidays_today' => 'Today is', 'holidays_tomorrow' => 'Tomorrow is'] as $k => $lead) {
            $hol = collect($sky[$k])->groupBy('title')->map(fn ($g, $name) => $name.' in '.$g->map(fn ($h) => explode(' · ', $h['detail'])[0])->unique()->implode(' and the '));
            if ($hol->isNotEmpty()) {
                $parts[] = $lead.' '.$hol->implode(', and ').'.';
            }
        }
        [$pick, $lines] = $this->skyPick($sky, $when);
        $parts[] = $lines->isEmpty() ? 'A quiet stretch in the sky for the next few weeks.' : 'Coming up in the sky: '.lcfirst($lines->implode(' '));

        return implode(' ', $parts);
    }

    /**
     * The sky calendar for the Broadcast's space weather (no holidays: the opening has those): the spoken sentence and
     * the screen's items, or null in a quiet stretch.
     *
     * @return array{text: string, items: string[]}|null
     */
    public function skyEvents(string $tz): ?array
    {
        $sky = $this->data->sky(45);
        $now = now($tz);
        $when = function (string $date) use ($now, $tz) {
            $d = Carbon::parse($date, $tz);
            $days = (int) $now->copy()->startOfDay()->diffInDays($d->copy()->startOfDay());

            return match (true) {
                $days === 0 => 'today', $days === 1 => 'tomorrow',
                $days < 7 => 'on '.$d->format('l'),
                default => 'on '.$d->format('l').' the '.self::ordinal($d->day).($days > 25 ? ' of '.$d->format('F') : ''),
            };
        };
        [$pick, $lines] = $this->skyPick($sky, $when);
        if ($lines->isEmpty()) {
            return null;
        }

        return ['text' => 'Coming up in the sky: '.lcfirst($lines->implode(' ')),
            'items' => $pick->map(fn ($e) => $e['title'].' — '.Carbon::parse($e['date'], $tz)->format('D j M'))->values()->all()];
    }

    /** The sky events worth hearing about (an eclipse, a season, a meteor shower, a full or new moon) and their sentences. */
    private function skyPick(array $sky, \Closure $when): array
    {
        $ev = collect($sky['events'])->reject(fn ($e) => $e['kind'] === 'holiday');
        $pick = $ev->where('kind', 'eclipse')->take(1)
            ->concat($ev->where('kind', 'season')->take(1))
            ->concat($ev->where('kind', 'meteor')->take(1))
            ->concat($ev->where('kind', 'moon')->whereIn('title', ['Full Moon', 'New Moon'])->take(1))
            ->sortBy('date')->take(3);
        $lines = $pick->map(fn ($e) => match ($e['kind']) {
            'eclipse' => "There is a {$e['title']} {$when($e['date'])}".(str_contains($e['detail'] ?? '', 'likely visible') ? ', and it should be visible from home' : '').'.',
            'season' => 'The '.preg_replace('/ \(.*\)/', '', $e['title']).(str_contains($e['title'], 'shortest') ? ', the shortest day of the year,' : (str_contains($e['title'], 'longest') ? ', the longest day of the year,' : '')).' is '.$when($e['date']).'.',
            'meteor' => 'The '.str_replace(' meteor shower peak', '', $e['title']).' meteor shower peaks '.$when($e['date'])
                .(str_contains($e['detail'], 'good viewing') ? ', with a dark sky for good viewing' : (str_contains($e['detail'], 'washes') ? ', though a bright moon will wash out the fainter ones' : '')).'.',
            default => $when($e['date']) === 'today' ? ($e['title'] === 'Full Moon' ? 'The moon is full today.' : 'It is a new moon today.')
                : ($e['title'] === 'Full Moon' ? 'The next full moon is ' : 'The next new moon is ').$when($e['date']).'.',
        });

        return [$pick, $lines];
    }

    /** 17:41 → "five forty-one", 06:05 → "six oh five", 12:00 → "twelve o'clock" */
    public static function time(\Carbon\CarbonInterface $t): string
    {
        $h = self::words($t->format('g') + 0);
        $m = $t->minute;

        return $m === 0 ? "{$h} o'clock" : $h.' '.($m < 10 ? 'oh '.self::words($m) : self::words($m));
    }

    public static function words(int $n): string
    {
        $ones = ['zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve',
            'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];
        $tens = [2 => 'twenty', 3 => 'thirty', 4 => 'forty', 5 => 'fifty'];

        return $n < 20 ? $ones[$n] : $tens[intdiv($n, 10)].($n % 10 ? '-'.$ones[$n % 10] : '');
    }

    public static function ordinal(int $n): string
    {
        $special = [1 => 'first', 2 => 'second', 3 => 'third', 5 => 'fifth', 8 => 'eighth', 9 => 'ninth', 12 => 'twelfth',
            20 => 'twentieth', 30 => 'thirtieth'];
        if (isset($special[$n])) {
            return $special[$n];
        }
        if ($n > 20 && $n % 10) {
            return self::words($n - $n % 10).'-'.self::ordinal($n % 10);
        }

        return self::words($n).'th';
    }

    /** slide => facts text. Numbers are rounded so tiny changes don't trigger a new line. */
    public function facts(): array
    {
        $f = $this->fixedLines();   // for fixed lines the facts ARE the line
        $daily = DailyDigest::where('kind', 'public')->orderByDesc('date')->first();
        if ($daily) {
            $f['daily'] = mb_strimwidth(preg_replace('/\s+/', ' ', strip_tags($daily->content)), 0, 1400, '…');
        }

        $sit = $this->data->situation()['latest'] ?? null;
        if ($sit) {
            $f['situation'] = mb_strimwidth($sit['content'], 0, 1200, '…');
        }

        $home = app(\App\Views\Pages::class)->home();
        if ($wx = $home['forecast'] ?? null) {
            $c = $wx['current'];
            $days = collect($wx['daily'] ?? [])->slice(1, 3)->map(fn ($d) => Carbon::createFromTimestamp($d['t'], $home['timezone'])->format('l')
                .": high {$this->r($d['max'])}, low {$this->r($d['min'])}, rain chance {$d['rain']}%")->implode('; ');
            $f['weather'] = "{$home['name']} (home, near ".\App\Support\Home::local().") now: {$this->r($c['temp'])}°C, feels {$this->r($c['feels'])}, humidity "
                .round($c['humidity'], -1)."%, wind {$this->r($c['wind'])} km/h gusting {$this->r($c['gust'])}. Today: high "
                .$this->r($wx['daily'][0]['max'] ?? $c['temp']).", rain chance ".($wx['daily'][0]['rain'] ?? 0)."%, UV "
                .$this->r($wx['daily'][0]['uv'] ?? 0).". Next days: {$days}.";
        }

        $f['news'] = collect($this->data->headlines(10, 3))->pluck('title')->map(fn ($t) => "- $t")->implode("\n");
        $f['local'] = collect($this->data->localNews(8))->pluck('title')->map(fn ($t) => "- $t")->implode("\n");

        $hz = collect($this->data->hazards(24, 1, 10));
        $f['hazards'] = $hz->isEmpty() ? 'No significant earthquakes, storms or disaster alerts in the last 24 hours.'
            : $hz->map(fn ($e) => "- {$e['title']}".($e['message'] ? " ({$e['message']})" : ''))->implode("\n");
        $warn = collect(\App\Models\Snapshot::get('warnings', 'active')?->data ?? [])->whereNotNull('location_id');
        if ($warn->isNotEmpty()) {
            $f['hazards'] .= "\nOfficial warnings at our places: ".$warn->map(fn ($w) => ($w['event_en'] ?? $w['event']).' ('.$w['area'].')')->implode('; ');
        }

        $m = $this->data->markets();
        $f['markets'] = collect($m['quotes'])->map(fn ($q) => sprintf('%s %+.1f%% today', $q['name'], $q['change_pct'] ?? 0))->implode('; ')
            .(isset($m['fear_greed']['value']) ? ". Crypto fear & greed: {$m['fear_greed']['value']} ({$m['fear_greed']['label']})" : '');

        $p = $this->data->pulse();
        $f['pulse'] = "ATTENTION data (beliefs and curiosity, not facts).\nPrediction markets: ".collect($p['markets'])->take(5)
            ->map(fn ($x) => sprintf('"%s" %d%%%s', $x['question'], round($x['prob']), $x['change_24h'] !== null ? sprintf(' (%+d pts)', round($x['change_24h'])) : ''))->implode('; ')
            ."\nRising searches US: ".collect($p['searches']['US'] ?? [])->take(4)->pluck('query')->implode(', ')
            ."\nRising searches Mexico: ".collect($p['searches']['MX'] ?? [])->take(4)->pluck('query')->implode(', ')
            .(($p['bluesky']['hashtags_rising'] ?? null) ? "\nRising on Bluesky: ".collect($p['bluesky']['hashtags_rising'])->take(4)->map(fn ($t) => '#'.$t['key'])->implode(', ') : '');

        $s = $this->data->space();
        $b = $s['bands'] ?? [];
        $kpNow = collect($s['kp'] ?? [])->last()['v'] ?? null;
        $f['space'] = 'Kp index '.($kpNow !== null ? $this->r($kpNow) : 'unknown').', geomagnetic field '.strtolower($b['geomag_field'] ?? 'unknown')
            .', solar flux '.($b['solar_flux'] ?? '?').', sunspots '.($b['sunspots'] ?? '?').'. HF bands by day: '
            .collect($b['bands'] ?? [])->map(fn ($v, $k) => "$k {$v['day']}")->implode(', ')
            .(($s['alerts'] ?? []) ? '. Space weather alerts: '.collect($s['alerts'])->take(2)->map(fn ($a) => mb_strimwidth(is_array($a) ? ($a['title'] ?? json_encode($a)) : $a, 0, 120))->implode('; ') : '');

        $f['launches'] = collect($this->data->launches(4))->map(fn ($l) => "- {$l['name']} by {$l['provider']}, ".Carbon::parse($l['net'])->diffForHumans()
            ." ({$l['status_name']}) from {$l['location']}")->implode("\n");

        return array_filter($f, fn ($v) => trim($v) !== '');
    }

    /** Text → [MP3 bytes, seconds], in the given cast voice, by the first speech provider that answers (App\Speech). */
    public function speak(string $text, ?string $voice = null, ?int $speaker = null, float $speed = 0.95): array
    {
        try {
            [$mp3, $secs] = app(\App\Speech\Speech::class)->say($this->forSpeech($text), $voice ?? self::DEFAULTS['voices'][0], $speaker, $speed);
        } catch (\Throwable $e) {
            \App\Support\Health::voiced(false);   // several in a row: voicing counts as down (health:check)
            throw $e;
        }
        \App\Support\Health::voiced(true);

        return [$mp3, $secs];
    }

    /**
     * Voices to choose from: [{id, accent, name, quality, speakers}] ([] if nothing answers). The voice studio's list
     * when one is set (NARRATION_TTS_URL); otherwise the OpenAI-compatible speech server's (Kokoro-FastAPI lists its
     * voices at /v1/audio/voices), as the cast's `kokoro-…` keys.
     */
    public static function availableVoices(): array
    {
        return \Illuminate\Support\Facades\Cache::remember('narration_voices', 600, function () {
            try {
                if ($studio = config('engine.narration.tts_url')) {
                    return Http::timeout(8)->get(rtrim($studio, '/').'/api/voices')->throw()->json();
                }
                if (in_array('openai', (array) config('newsroom.speech.providers', []), true)) {
                    return self::kokoroVoices(Http::timeout(8)->withToken((string) config('newsroom.speech.openai.key'))
                        ->get(rtrim((string) config('newsroom.speech.openai.url'), '/').'/v1/audio/voices')->throw()->json('voices') ?? []);
                }
            } catch (\Throwable) {
            }

            return [];
        }) ?: [];
    }

    /** Kokoro-FastAPI's voice list (`af_heart`, …) in the voice studio's shape, grouped by the accent its prefix names. */
    public static function kokoroVoices(array $list): array
    {
        $accents = ['a' => 'American', 'b' => 'British', 'e' => 'Spanish', 'f' => 'French', 'h' => 'Hindi', 'i' => 'Italian', 'j' => 'Japanese', 'p' => 'Portuguese', 'z' => 'Chinese'];

        return collect($list)->map(fn ($v) => is_array($v) ? ($v['id'] ?? $v['name'] ?? null) : $v)->filter(fn ($id) => is_string($id) && preg_match('/^[a-z]{2}_[a-z_]+$/', $id))
            ->map(function (string $id) use ($accents) {
                $name = ucwords(str_replace('_', ' ', substr($id, 3)));

                return ['id' => "kokoro-$id", 'accent' => $accents[$id[0]] ?? 'Other', 'name' => $name,
                    'quality' => 'Kokoro', 'speakers' => [['id' => 0, 'name' => $id[1] === 'm' ? 'male' : 'female']]];
            })->values()->all();
    }

    /** The next voice in the rotation (one voice selected = always that one). */
    public static function nextVoice(): string
    {
        $voices = self::settings()['voices'] ?: self::DEFAULTS['voices'];
        $turn = (int) Setting::get('narration_voice_turn', 0);
        Setting::put('narration_voice_turn', ($turn + 1) % 10000);

        return $voices[$turn % count($voices)];
    }

    /** Small fixes so the voice reads symbols and abbreviations naturally. */
    public function forSpeech(string $t): string
    {
        $t = preg_replace('/\b(\d+(?:\.\d+)?)\s?%/', '$1 percent', $t);
        $t = preg_replace('/(\d)\s?°\s?C\b/u', '$1 degrees', $t);
        $t = str_replace(['UTC', 'S&P', '&', 'Kp', 'HF', '±', '~'], ['U T C', 'S and P', 'and', 'K P', 'H F', 'plus or minus', 'about '], $t);

        return trim(preg_replace('/\s+/', ' ', $t));
    }

    public static function disk()
    {
        return Storage::build(['driver' => 'local', 'root' => storage_path('app/narration')]);
    }

    private function r(float|int $v): int
    {
        return (int) round($v);
    }
}
