<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADVICE: what a new piece of the system would do (or did), so it can run in advisory mode first and be reviewed
 * before it is allowed to change anything. General: `piece` names the piece ("data_facts"), `action` what it would do
 * ("attach", "start", "merge"), the subject is what it is about, `detail` the specifics. status = advised | done.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('advice', function (Blueprint $t) {
            $t->id();
            $t->string('piece', 40);
            $t->string('action', 40);
            $t->string('subject_type', 20)->nullable();   // event | story | …
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->json('detail')->nullable();
            $t->string('status', 10)->default('advised');   // advised (advise mode) | done (act mode)
            $t->timestamps();
            $t->index(['piece', 'status', 'created_at']);
            $t->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advice');
    }
};
