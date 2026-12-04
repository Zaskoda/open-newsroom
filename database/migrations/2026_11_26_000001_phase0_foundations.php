<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 0 foundations (see the "new data sources" plan):
 *  points     things with a position that stay put: buoys, airports, mesh nodes, chokepoints, volcanoes, stations
 *             (things that HAPPEN stay in `events`; Geo::near() reads both)
 *  baselines  the normal range of every measured stream, overall and per hour of day
 *  watches    early-warning items: quiet / heads_up / urgent, with why they matter to the owner
 *  locations  + a profile: coastal, nearest sea point, buoy, airport, how far to look
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('points', function (Blueprint $t) {
            $t->id();
            $t->string('kind');                    // buoy, airport, mesh_meshtastic, mesh_meshcore, chokepoint, volcano
            $t->string('source_key');
            $t->string('external_id');
            $t->string('name');
            $t->decimal('latitude', 9, 6);
            $t->decimal('longitude', 9, 6);
            $t->unsignedTinyInteger('status')->default(0);   // 0 normal … 3 bad (colour on maps)
            $t->json('data')->nullable();
            $t->timestamp('seen_at')->nullable();  // last heard / last reading
            $t->timestamps();
            $t->unique(['source_key', 'external_id']);
            $t->index(['kind', 'latitude', 'longitude']);
        });
        Schema::create('baselines', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->unsignedBigInteger('location_id')->nullable();
            $t->unsignedTinyInteger('hour')->nullable();     // UTC hour of day; null = all day
            $t->double('mean');
            $t->double('sd');
            $t->double('p10');
            $t->double('p90');
            $t->unsignedInteger('n');
            $t->timestamp('computed_at');
            $t->unique(['name', 'location_id', 'hour']);
        });
        Schema::create('watches', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();           // stable: the same situation updates one watch
            $t->string('kind');                    // quake, tsunami, storm, weather_warning, space, sea, air, market…
            $t->string('level');                   // quiet, heads_up, urgent
            $t->string('title');
            $t->text('detail')->nullable();
            $t->string('why')->nullable();         // why it matters to the owner ("the coast house is on that coast")
            $t->string('confidence')->default('measured');   // official, measured, reported, unconfirmed
            $t->boolean('official')->default(false);
            $t->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('latitude', 9, 6)->nullable();
            $t->decimal('longitude', 9, 6)->nullable();
            $t->string('url')->nullable();
            $t->json('data')->nullable();
            $t->timestamp('started_at');
            $t->timestamp('seen_at');              // last time a rule said it is still true
            $t->timestamp('ended_at')->nullable();
            $t->string('notified_level')->nullable();
            $t->timestamp('notified_at')->nullable();
            $t->timestamps();
            $t->index(['ended_at', 'level']);
        });
        Schema::table('locations', fn (Blueprint $t) => $t->json('profile')->nullable());
    }

    public function down(): void
    {
        Schema::dropIfExists('points');
        Schema::dropIfExists('baselines');
        Schema::dropIfExists('watches');
        Schema::table('locations', fn (Blueprint $t) => $t->dropColumn('profile'));
    }
};
