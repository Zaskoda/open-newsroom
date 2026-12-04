<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The companion on Discord: one row per question it took (Services\Converse), with its answer. The unique message id is what
 * makes a restart safe: a message already taken is never taken twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discord_turns', function (Blueprint $t) {
            $t->id();
            $t->string('place', 40)->index();        // dm:<user id> | ch:<channel id>
            $t->string('kind', 8);                   // dm | channel
            $t->string('audience', 8);               // full | guarded (what the briefing may tell)
            $t->string('target', 20);                // the user id (dm) or the channel id the broker is asked about
            $t->string('message_id', 20)->unique();  // the question's Discord id
            $t->string('author_id', 20);
            $t->string('author_name', 100)->nullable();
            $t->text('question');
            $t->text('answer')->nullable();
            $t->string('status', 12)->default('waiting');   // waiting | answering | done | unsent | failed
            $t->boolean('held')->default(false);     // a holding line was sent
            $t->unsignedTinyInteger('attempts')->default(0);   // sends tried (unsent answers are tried again, a few times)
            $t->string('model', 60)->nullable();
            $t->float('seconds')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discord_turns');
    }
};
