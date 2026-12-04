<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sources the newsroom's owner changes (Support\Sources::all): the pack's list is the base; a row with origin 'user'
 * adds a source or replaces a pack source's definition, 'removed' takes a pack source away. 'pack' rows hold only the
 * polling state, as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sources', function (Blueprint $t) {
            $t->string('origin')->default('pack');   // pack | user | removed
            $t->json('definition')->nullable();      // origin user: the whole entry (class, name, category, poll_minutes, url, …)
        });
    }

    public function down(): void
    {
        Schema::table('sources', function (Blueprint $t) {
            $t->dropColumn(['origin', 'definition']);
        });
    }
};
