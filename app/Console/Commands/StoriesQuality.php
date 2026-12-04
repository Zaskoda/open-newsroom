<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 *   php artisan stories:quality            the last 24 hours
 *   php artisan stories:quality --hours=72
 *
 * How well the story desk is doing: what the code checks caught in the analyst's writing, which stories were merged,
 * what is still waiting, and sources whose dates look wrong (a feed stamping items hours ahead or behind skews ranking).
 * The numbers come from Services\StoryQuality, which the review page (/review) shows too.
 */
class StoriesQuality extends Command
{
    protected $signature = 'stories:quality {--hours=24}';

    protected $description = 'Report on the quality of the stories: checks failed, merges, waiting, odd source dates';

    public function handle(): int
    {
        $r = app(\App\Services\StoryQuality::class)->report((int) $this->option('hours'));
        $st = $r['stories'];
        $this->info('Stories, last '.$this->option('hours').' hours');
        $this->line(sprintf('  written: %d (%d by hand) · live now: %d · waiting to be written in the top 20: %d', $st['written'], $st['by_hand'], $st['live'], $st['waiting']));
        $this->line('  kinds: '.collect($st['kinds'])->map(fn ($k) => $k['kind'].' '.$k['n'])->implode(', '));

        $c = $r['checks'];
        $this->info('Checks on the analyst\'s writing');
        $this->line(sprintf('  failed first time: %d · fixed by the retry: %d · saved but flagged: %d · earlier text kept: %d', $c['failed'], $c['fixed'], $c['flagged'], $c['kept_old']));
        foreach ($c['reasons'] as $reason => $n) {
            $this->line("    {$n} × {$reason}");
        }
        foreach ($c['bad'] as $b) {
            $this->line("    story {$b['story_id']} ({$b['outcome']}): ".mb_substr($b['problem'], 0, 110));
        }

        $m = $r['merges'];
        $this->info('The same event told twice');
        $this->line(sprintf('  pairs judged: %d · same (merged): %d · related: %d · unrelated: %d', $m['judged'], $m['same'], $m['related'], $m['unrelated']));
        foreach ($m['folded'] as $s) {
            $this->line("    {$s['id']} \"".mb_substr($s['title'], 0, 60)."\" → {$s['into']}");
        }

        // measured events and the stories (Services\DataFacts): what it attached or started, or would in advise mode
        $d = $r['data'];
        $this->info('Data and stories (mode: '.$d['mode'].')');
        $this->line(sprintf('  significant events now (48 h): %d · attached: %d · stories started: %d · data stories merged into news: %d · advice pending: %d',
            $d['significant'], $d['attached'], $d['started'], $d['merged'], $d['pending']));
        foreach ($d['latest'] as $a) {
            $x = $a->detail;
            $this->line("    {$a->action} {$a->subject_type} {$a->subject_id}: ".mb_substr(match ($a->action) {
                'attach' => ($x['event'] ?? '').' → '.($x['story'] ?? ''), 'start' => $x['title'] ?? '', 'merge' => ($x['from'] ?? '').' → '.($x['into_title'] ?? ''),
                default => $x['title'] ?? '' }, 0, 110));
        }

        // scopes and the graph (Services\Scopes, Services\StoryGraph)
        $sc = $r['scopes'];
        $this->info('Scopes and the graph (mode: '.$sc['mode'].')');
        $this->line(sprintf('  live confirmed stories: %d · with a scope: %d (event by the model %d, by code %d, by hand %d, locked fields %d)',
            $sc['live'], $sc['with_scope'], $sc['by_model'], $sc['by_code'], $sc['by_hand'], $sc['locked']));
        $count = fn ($k) => $sc[$k]['all'].($sc[$k]['done'] ? " ({$sc[$k]['done']} done)" : '');
        $this->line('  headlines it would attach: '.$count('attach').' · would release: '.$count('release').' · pairs it would propose: '.$count('propose_pair')
            .' · suspect scopes: '.$count('scope_suspect'));
        foreach ($sc['latest'] as $a) {
            $x = $a->detail;
            $this->line("    {$a->action} {$a->subject_id} ".($a->action === 'attach' ? '→' : 'from')." story {$x['story_id']} ({$x['score']}): ".mb_substr($x['headline'] ?? '', 0, 90));
        }
        $changes = collect($sc['changes']);
        $this->line('  scope changes: '.($changes->isEmpty() ? 'none' : $changes->map(fn ($n, $k) => (\App\Models\StoryScopeChange::LABELS[$k] ?? $k).' '.$n)->implode(', ')));
        $this->line(sprintf('  clusters: %d, holding %d stories', $sc['clusters']['count'], $sc['clusters']['stories']));
        foreach ($sc['clusters']['top'] as $cl) {
            $this->line("    {$cl['size']} × {$cl['label']}: ".mb_substr(implode(' | ', array_column(array_slice($cl['stories'], 0, 3), 'title')), 0, 110));
        }
        $this->line(sprintf('  connections asked about: %d · accepted: %d · rejected by the check or the model: %d', $sc['bears']['asked'], $sc['bears']['accepted'], $sc['bears']['rejected']));
        foreach ($sc['bears']['latest'] as $l) {
            $this->line("    {$l['a']} ↔ {$l['b']}: ".mb_substr($l['note'], 0, 110));
        }

        // the edition's script against the facts, before recording (Services\ScriptCheck)
        $bc = $r['broadcast'];
        $this->info('Broadcast scripts (check: '.$bc['mode'].')');
        $this->line(sprintf('  editions checked: %d · story lines checked: %d · problems: %d · repaired: %d', $bc['editions'], $bc['lines'], $bc['problems'], $bc['repaired']));
        foreach ($bc['latest'] as $a) {
            $x = $a->detail;
            $this->line('    '.($x['edition'] ?? '?')." edition, story {$a->subject_id}: ".($a->action === 'number' ? "the number {$x['number']} is in none of its evidence" : 'Upstract named')
                .' · "'.mb_substr($x['line'] ?? '', 0, 80).'…"'.(isset($x['repaired']) ? ' → repaired' : ''));
        }

        $this->info('Source dates');
        if (! $r['dates']) {
            $this->line('  no source dates its items in the future');
        }
        foreach ($r['dates'] as $o) {
            $this->warn(sprintf('  %s: %d of %d items dated after we fetched them (on average %+.1f h)', $o['source'], $o['ahead'], $o['n'], $o['hours']));
        }

        return self::SUCCESS;
    }
}
