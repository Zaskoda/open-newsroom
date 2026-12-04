<?php

namespace App\Http\Controllers;

use App\Jobs\AnswerQuestion;
use App\Models\Ask;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Ask the analyst questions about everything the newsroom knows. Answers are queued (slow on local models). */
class AskController extends Controller
{
    public function index(Request $request): Response
    {
        $conversation = $request->query('c') ?: Ask::latest('id')->value('conversation') ?: (string) Str::uuid();

        return Inertia::render('Ask', [
            'conversation' => $conversation,
            'messages' => fn () => Ask::where('conversation', $conversation)->orderBy('id')->get()->map(fn ($a) => [
                'id' => $a->id, 'question' => $a->question, 'answer' => $a->answer, 'status' => $a->status, 'model' => $a->model,
                'seconds' => $a->seconds, 'context' => $a->context, 'at' => $a->created_at->toIso8601String(),
            ])->all(),
            // how many AI jobs are ahead of the oldest waiting question
            'queueAhead' => fn () => ($w = Ask::where('conversation', $conversation)->whereIn('status', ['queued'])->min('created_at'))
                ? DB::table('jobs')->where('queue', 'llm')->where('created_at', '<', strtotime($w))->count() : 0,
            'conversations' => fn () => Ask::selectRaw('conversation, min(question) as first, max(created_at) as last, count(*) as n')
                ->groupBy('conversation')->orderByDesc('last')->limit(15)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $v = $request->validate(['question' => 'required|string|max:1000', 'conversation' => 'required|string|max:36']);
        // at most 3 questions waiting: the analyst answers one at a time, a few minutes each
        if (Ask::whereIn('status', ['queued', 'thinking'])->count() >= 3) {
            return back()->withErrors(['question' => 'Three questions are already waiting for an answer. Ask again when one is done.']);
        }
        $ask = Ask::create(['conversation' => $v['conversation'], 'question' => trim($v['question'])]);
        AnswerQuestion::dispatch($ask->id);

        return redirect('/ask?c='.$v['conversation']);
    }
}
