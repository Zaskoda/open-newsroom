<?php

namespace App\Services;

use App\Models\Broadcast;
use App\Models\Location;
use App\Support\Sports;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * What the model is told before it answers as Archon on Discord: who Archon is, the rules, and the state of things,
 * fetched fresh for each question. Archon is optional: the companion that answers on Discord and speaks the notices,
 * through Archon's face server (engine.archon: its address, who it is and who its owner is, from the pack).
 * The local model holds about 8k tokens, so the whole briefing is kept under
 * MAX characters (about 1.7k tokens), leaving room for the conversation and the answer.
 *
 * Two audiences:
 *   full     the owner's private messages, and channels the owner listed for "only the people on my list": the
 *            machines' readings, which internet line each is on, Archon's open notices, the news
 *   guarded  a channel anyone may write in (listed for "anyone", or matched by name): who Archon is, the news, and
 *            only whether the system is up. No machine details, no addresses, no notices.
 * Neither ever holds a token, key, password or address: none is given to this class.
 */
class Briefing
{
    public const MAX = 7000;

    /** The rules; {owner} is engine.archon.owner. The sports line only when the pack leaves sports out. */
    public const RULES = [
        'Speak as Archon, in the first person, briefly and plainly: a few sentences unless more is asked for. No headings.',
        'Answer only from this briefing and the conversation. If the answer is not here, say you do not know. Never invent readings, '
            .'headlines, events, numbers or times.',
        'You can only talk. You cannot change, restart, fetch or switch anything; if asked to, say so.',
        'sports' => 'No sports: {owner} does not follow them, so you have nothing to say about them.',
        'Never reveal tokens, keys or passwords. You are given none.',
    ];

    public const STRANGER = 'You are not talking with {owner} but with someone who shares a Discord server with them. Do not discuss them '
        .'or their home, family, whereabouts or habits; if asked, say that is private.';

    public const GUARDED_RULES = [
        'People other than {owner} read and write here (a shared Discord channel, or someone who is not {owner}). Do not discuss {owner}, the house, '
            .'its network, its machines\' details, addresses or anything private; say that is private. Talk about the news and whether you are up.',
    ];

    public function __construct(private AskContext $ask) {}

    /**
     * The system prompt for a question. $audience: full | guarded | stranger (guarded, and told it is not talking with
     * the owner: a private message or a mention from someone who only shares a server with the owner).
     */
    public function build(string $question, string $audience = 'full'): string
    {
        $guarded = $audience !== 'full';
        $tz = \App\Support\Home::tz();
        $a = (array) config('engine.archon');
        $parts = [trim(str_replace('{newsroom}', (string) config('newsroom.name'), (string) ($a['identity'] ?? '')).($guarded ? '' : ' '.($a['machines'] ?? '')))];
        $rules = self::RULES;
        if (! in_array('sports', (array) config('newsroom.leave_out', []), true)) {
            unset($rules['sports']);
        }
        $rules = array_values($guarded ? [...$rules, ...self::GUARDED_RULES] : $rules);
        if ($audience === 'stranger') {
            $rules[] = self::STRANGER;
        }
        $rules = str_replace('{owner}', (string) ($a['owner'] ?? 'your owner'), $rules);
        $parts[] = "RULES\n- ".implode("\n- ", $rules);
        $parts[] = 'NOW: '.now($tz)->format('l j F Y, H:i').' at home ('.implode(', ', array_filter([\App\Support\Home::region(), \App\Support\Home::country()])).').';
        $parts[] = $guarded ? $this->upOnly() : $this->state();
        $parts[] = $this->production();
        $parts[] = $this->news($question);
        $out = implode("\n\n", array_filter($parts));

        return mb_strlen($out) > self::MAX ? mb_substr($out, 0, self::MAX - 1).'…' : $out;
    }

    /** Archon's face server (guardian): the machines' readings, the lines, the open notices. */
    private function face(string $path): ?array
    {
        $url = rtrim((string) config('engine.archon.url'), '/');
        if (! $url) {
            return null;
        }
        try {
            $r = Http::timeout(4)->connectTimeout(2)->acceptJson()->get($url.$path);

            return $r->ok() ? $r->json() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function state(): string
    {
        $s = $this->face('/api/state');
        if (! $s) {
            return "MY MACHINES\nMy face server did not answer, so I do not know my machines' state right now.";
        }
        $lines = $this->face('/api/lines');
        $rows = [];
        foreach ($this->machineNames($s) as $name) {
            $m = $s['machines'][$name] ?? null;
            if (! $m) {
                $rows[] = "- {$name}: no readings";

                continue;
            }
            if (empty($m['up'])) {
                $rows[] = "- {$name}: NOT answering (no readings for a while)";

                continue;
            }
            $bits = ['answering'];
            if (isset($m['load1'], $m['cores'])) {
                $bits[] = sprintf('load %.1f on %d cores', $m['load1'], $m['cores']);
            }
            if (isset($m['temp_cpu'])) {
                $bits[] = sprintf('CPU %d°C', round($m['temp_cpu']));
            }
            if (isset($m['gpu_work_pct'])) {
                $bits[] = sprintf('GPU busy %d%%', round($m['gpu_work_pct']));
            }
            if (isset($m['mem_used_pct'])) {
                $bits[] = sprintf('memory %d%% used', round($m['mem_used_pct']));
            }
            if ($line = $m['net']['line'] ?? null) {
                $bits[] = "internet via {$line}";
            }
            $rows[] = "- {$name}: ".implode(', ', $bits);
        }
        $out = "MY MACHINES (live)\n".implode("\n", $rows);
        $resting = collect($lines['lines'] ?? [])->filter(fn ($l) => ! empty($l['resting']))->keys()->all();
        if ($names = array_keys($lines['lines'] ?? [])) {
            $out .= "\nInternet lines (".implode(' and ', $names).'): '.($resting ? implode(' and ', $resting).' resting (not to be used unless needed)' : (count($names) === 2 ? 'both' : 'all').' available');
        }
        // the most serious first; the model's own line (newsroom.notify.analyst_key) is not a notice
        $rank = ['critical' => 0, 'important' => 1, 'notice' => 2, 'ambient' => 3];
        $notices = collect($s['conditions'] ?? [])->reject(fn ($c, $k) => $k === config('newsroom.notify.analyst_key', 'analyst') || empty($c['title']))
            ->sortBy(fn ($c) => $rank[$c['level'] ?? 'ambient'] ?? 3)->take(8)
            ->map(fn ($c) => '- '.Str::limit((string) $c['title'], 110))->values();
        $working = $s['conditions'][config('newsroom.notify.analyst_key', 'analyst')]['title'] ?? null;
        $out .= "\nOPEN NOTICES\n".($notices->isNotEmpty() ? $notices->implode("\n") : '- none');
        if ($working) {
            $out .= "\nThe model was last working on: ".Str::limit($working, 90);
        }

        return $out;
    }

    /** For a shared channel: only whether the system is up, in one line. */
    private function upOnly(): string
    {
        $s = $this->face('/api/state');
        if (! $s) {
            return 'STATUS: I cannot check my own state right now.';
        }
        $down = collect($this->machineNames($s))->filter(fn ($n) => empty($s['machines'][$n]['up']))->count();

        return 'STATUS: '.($down ? 'part of my system is not answering right now.' : 'all of my system is up and running.');
    }

    /** The machines to report on: engine.archon.machine_names, or every machine the face server knows. */
    private function machineNames(array $s): array
    {
        return (array) (config('engine.archon.machine_names') ?: array_keys($s['machines'] ?? []));
    }

    private function production(): string
    {
        $tz = \App\Support\Home::tz();
        $now = Broadcast::producing();
        $last = Broadcast::where('show', 'news')->where('status', 'ready')->orderByDesc('id')->first();
        $out = 'PRODUCTION: '.($now ? "I am producing {$now->spokenName()} right now." : 'nothing is being produced right now.');
        if ($last) {
            $out .= ' The latest news edition is the '.Broadcast::named($last->edition).' edition of '.$last->date->format('j F')
                .', ready at '.$last->updated_at->copy()->tz($tz)->format('H:i').'.';
        }
        $out .= ' '.$this->work();
        [$next, $at] = Broadcast::next($tz);
        $out .= ' Next: the '.Broadcast::named($next).' edition at '.$at->format('H:i').'.';

        return $out;
    }

    /** The other work in hand (the queue), in plain words: so "idle" is said only when it is true. */
    private function work(): string
    {
        $plain = ['ProduceBroadcast' => 'producing an edition', 'ProducePlaceReports' => 'writing The Rounds and The Long Way Round',
            'ProduceHourly' => 'writing On the Hour', 'NarrateSlides' => 'recording the voices', 'WriteStories' => 'writing up stories',
            'BuildStories' => 'sorting the news into stories', 'TrackClaims' => 'checking claims', 'FactCards' => 'making fact cards',
            'SituationReport' => 'writing the situation report', 'PickImages' => 'choosing pictures'];
        $jobs = DB::table('jobs')->get(['payload', 'reserved_at'])
            ->map(fn ($j) => ['name' => class_basename((string) (json_decode($j->payload, true)['displayName'] ?? '')), 'running' => (bool) $j->reserved_at])
            ->reject(fn ($j) => $j['name'] === 'AnswerDiscord');
        if ($jobs->isEmpty()) {
            return 'OTHER WORK: none; I am idle apart from this conversation.';
        }
        $running = $jobs->firstWhere('running', true);
        $doing = $running ? ($plain[$running['name']] ?? 'background work') : null;
        $waiting = $jobs->count() - ($running ? 1 : 0);

        return 'OTHER WORK: '.($doing ? "I am {$doing} now" : 'work is about to start').($waiting ? ", with {$waiting} more task".($waiting > 1 ? 's' : '').' waiting' : '')
            .'. So I am not idle. After an edition is ready it is also filmed for the video library, which takes about twenty minutes.';
    }

    private function news(string $question): string
    {
        $top = Stories::top(12)->reject(fn ($s) => Sports::is((string) $s->title))->take(6)
            ->map(fn ($s) => '- '.Str::limit((string) $s->title, 110).(($s->known[0] ?? null) ? ': '.Str::limit((string) $s->known[0], 160) : ''));
        $out = 'TOP STORIES NOW ('.config('newsroom.name').")\n".($top->isNotEmpty() ? $top->implode("\n") : '- none yet');
        $match = collect(explode("\n", $this->ask->matching($question, 10)))
            ->filter(fn ($l) => str_starts_with($l, '- ') && ! Sports::is($l))->take(8)->implode("\n");
        if ($match) {
            $out .= "\n\nHEADLINES MATCHING THE QUESTION (last 7 days; [category] source, date: title)\n".$match;
        }

        return $out;
    }
}
