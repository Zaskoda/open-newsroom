<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Images are LINKED, never downloaded: the URL and what we know about it (size, caption) to judge it by.
    public function up(): void
    {
        Schema::table('headlines', function (Blueprint $t) {
            $t->string('image_url', 1000)->nullable();
            $t->string('image_alt', 500)->nullable();
            $t->unsignedInteger('image_w')->nullable();
            $t->unsignedInteger('image_h')->nullable();
        });
        Schema::table('stories', fn (Blueprint $t) => $t->json('image')->nullable());   // the chosen image + its credit
    }

    public function down(): void
    {
        Schema::table('headlines', fn (Blueprint $t) => $t->dropColumn(['image_url', 'image_alt', 'image_w', 'image_h']));
        Schema::table('stories', fn (Blueprint $t) => $t->dropColumn('image'));
    }
};
