<?php

namespace App\Jobs;

use App\Models\DiscordTurn;
use App\Services\Analyst;
use App\Services\Briefing;
use App\Services\Converse;
use App\Services\Lookup;
use App\Support\Activity;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Archon answers on Discord: every waiting question of one place, oldest first (so one person's questions are always
 * answered in order, whichever job gets there). On the queue with the other model work, one at a time, never during
 * a show's production (the worker is busy with it). The order: the owner's own people first (`llm`), then editions,
 * then everyone else (`default`, and stepping aside for an edition waiting to be produced).
 */
class AnswerDiscord implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** An unasked remark that only says it knows nothing is not worth sending. */
    private const NOTHING = '/\b(I (do not|don\'t) (know|have)|no (records?|information|data)\b|contains no|nothing (matching|related|on)|I (cannot|can\'t) (find|say)|not in my)/i';

    /** The three layers kept apart in an answer (the looked-up text labels each: facts, SIGNALS ONLY, MEASURED). */
    public const LAYERS = 'Keep three things apart when you answer and say which each is: what is ESTABLISHED (facts read in an article, or measured), what is only being TALKED ABOUT (headlines, SIGNALS ONLY, claims), and what is MEASURED but not yet reported.';

    public int $timeout = 900;

    /** Back in line while the model server is unreachable (Middleware\Fresh) or an edition waits; one real error ends it. */
    public int $tries = 30;

    public int $maxExceptions = 1;

    /** $first: one of the owner's people asked (null, from jobs queued before this existed: a DM was first). */
    public function __construct(public string $place, public ?bool $first = null) {}

    public function middleware(): array
    {
        return [new Middleware\Fresh(null, true)];
    }

    public function handle(Analyst $analyst, Briefing $briefing, Converse $converse, ?Lookup $lookup = null): void
    {
        if (! ($this->first ?? str_starts_with($this->place, 'dm:')) && $this->editionWaiting()) {
            $this->release(60);   // editions first; the holding line has told them

            return;
        }
        $c = config('engine.converse');
        while ($turn = DiscordTurn::where('place', $this->place)->where('status', 'waiting')->orderBy('id')->first()) {
            $turn->update(['status' => 'answering']);
            Activity::start('llm', 'Answering on Discord', Str::limit($turn->question, 60));   // and Archon's face shows it
            $t0 = microtime(true);
            try {
                $system = $briefing->build($turn->question, $turn->audience);
                if ($turn->unasked) {
                    $system .= "\n\nYOU WERE NOT ASKED. People in this channel are talking among themselves, and the last message was not addressed to you. Stay out of it unless the briefing above holds a specific, relevant fact that adds to what was just said. If it does, say it in one or two sentences as a passing remark: no greeting, no question back, no offer of help. Never say that you do not know, that you have nothing, or what your records lack: that is what SILENT is for. If the briefing holds nothing that fits, or you are unsure, reply with exactly the one word SILENT.";
                }
                $said = $this->conversation($turn, (int) $c['history']);
                // a question put to it: the model first says what should be looked up, and the newsroom looks (Services\Lookup)
                if ($c['lookup'] ?? true) {
                    $lookup ??= app(Lookup::class);
                    // what the message calls for by itself (a place named, rockets), and, when it was asked, what the model asks for
                    $plan = $lookup->with($turn->unasked ? [] : $lookup->plan($said), $lookup->auto($turn->question));
                    if ($plan['search'] || $plan['data'] || $plan['places']) {
                        Activity::step('llm', 'looking up: '.Str::limit(implode(', ', [...$plan['search'], ...$plan['data']]), 60), 0.4);
                        $found = $lookup->run($plan, $turn->question, $turn->audience);
                        $system .= $found ? "\n\n".$found : '';
                        $turn->update(['looked_up' => $plan]);
                    }
                }
                // how to say it: the three layers kept apart, and the house style (the planner above is not writing: it has neither)
                $system .= "\n\n".self::LAYERS.' '.config('engine.house_style.rules');
                $r = $analyst->ask('ask', $system, $said, (int) $c['max_tokens'], null, 0.3);
                $answer = trim(preg_replace('/<think>.*?<\/think>/s', '', (string) $r['content']));
                if ($turn->unasked && ($answer === '' || preg_match('/\bSILENT\b/', $answer) || preg_match(self::NOTHING, $answer))) {
                    $turn->update(['status' => 'silent', 'model' => $r['model'] ?? null, 'seconds' => round(microtime(true) - $t0, 1)]);
                    Activity::finish('llm', 'nothing to add');

                    continue;   // it had nothing to add: nothing is sent
                }
                if ($answer === '') {
                    throw new \RuntimeException('the model gave an empty answer');
                }
                $turn->update(['answer' => $answer, 'model' => $r['model'] ?? null, 'seconds' => round(microtime(true) - $t0, 1), 'status' => 'unsent']);
                Activity::finish('llm', 'answered in '.round(microtime(true) - $t0).'s');
            } catch (Throwable $e) {
                Activity::finish('llm', 'failed');
                logger()->warning("converse: no answer for {$this->place}: {$e->getMessage()}");
                $turn->update(['status' => 'failed', 'seconds' => round(microtime(true) - $t0, 1)]);
                if ($turn->unasked) {
                    continue;   // nobody asked: nobody is told
                }
                $converse->sayFailed($turn, 'Sorry, I couldn\'t answer that: my language model didn\'t give me an answer. Please ask again later.');

                continue;
            }
            $converse->deliver($turn);
        }
    }

    /** Out of tries (the model server away too long): the waiting questions get one plain apology. */
    public function failed(?Throwable $e): void
    {
        foreach (DiscordTurn::where('place', $this->place)->whereIn('status', ['waiting', 'answering'])->get() as $t) {
            $t->update(['status' => 'failed']);
            app(Converse::class)->sayFailed($t, 'Sorry, I couldn\'t answer: my language model has been away too long. Please ask again later.');
        }
    }

    /** The question with the last few turns of this place, so a follow-up makes sense. */
    private function conversation(DiscordTurn $turn, int $n): string
    {
        $who = fn (DiscordTurn $t) => $turn->kind === 'dm' ? 'Them' : ($t->author_name ?: 'Someone');
        $earlier = DiscordTurn::where('place', $turn->place)->where('id', '<', $turn->id)->where('status', 'done')
            ->orderByDesc('id')->limit($n)->get()->reverse()
            ->map(fn ($t) => $who($t).': '.Str::limit($t->question, 400)."\nArchon: ".Str::limit((string) $t->answer, 600))->implode("\n\n");

        return ($earlier ? "EARLIER IN THIS CONVERSATION\n{$earlier}\n\n" : '')."NOW\n".$who($turn).': '.$turn->question;
    }

    /** An edition waiting in the queue (not yet started): a channel's question lets it go first. */
    private function editionWaiting(): bool
    {
        return DB::table('jobs')->whereNull('reserved_at')->where('payload', 'like', '%ProduceBroadcast%')->exists();
    }
}
