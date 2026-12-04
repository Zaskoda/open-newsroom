<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The newsroom's data model — everything in one place so it's easy to read.
 *
 *   locations  places you care about (home + others), for clocks / weather / map
 *   sources    one row per data feed: when it was polled, whether it worked
 *   events     things that happen at a place & time (quakes, alerts, storms)
 *   headlines  news items from RSS feeds
 *   metrics    numbers over time (Kp index, solar flux, wind speed per location)
 *   snapshots  "latest state" blobs that get replaced (ISS position, launches, bands)
 *   summaries  text written by the local LLM from the data above
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('region')->nullable();      // state / province
            $t->string('country', 2)->nullable();  // ISO code
            $t->decimal('latitude', 9, 6);
            $t->decimal('longitude', 9, 6);
            $t->string('timezone');                // e.g. Europe/Lisbon
            $t->boolean('is_home')->default(false);
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('sort_order')->default(0);
            $t->timestamps();
        });

        Schema::create('sources', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();           // matches the sources' keys (Support\Sources)
            $t->string('name');
            $t->string('category');                // news, hazards, space, weather, ...
            $t->unsignedInteger('poll_minutes');
            $t->boolean('enabled')->default(true);
            $t->timestamp('last_polled_at')->nullable();
            $t->timestamp('last_success_at')->nullable();
            $t->unsignedInteger('last_item_count')->nullable();
            $t->unsignedInteger('consecutive_failures')->default(0);
            $t->text('last_error')->nullable();
            $t->timestamps();
        });

        Schema::create('events', function (Blueprint $t) {
            $t->id();
            $t->string('source_key');
            $t->string('external_id');             // the feed's own id, for de-duplication
            $t->string('kind');                    // earthquake, gdacs, storm, space_alert
            $t->string('title');
            $t->unsignedTinyInteger('severity')->default(0);  // 0 info … 3 major (for sorting / colour)
            $t->float('magnitude')->nullable();
            $t->decimal('latitude', 9, 6)->nullable();
            $t->decimal('longitude', 9, 6)->nullable();
            $t->timestamp('occurred_at');
            $t->string('url')->nullable();
            $t->json('data')->nullable();          // everything else the feed gave us
            $t->timestamps();
            $t->unique(['source_key', 'external_id']);
            $t->index(['kind', 'occurred_at']);
            $t->index('occurred_at');
        });

        Schema::create('headlines', function (Blueprint $t) {
            $t->id();
            $t->string('source_key');
            $t->string('external_id');
            $t->string('title');
            $t->text('summary')->nullable();
            $t->string('url')->nullable();
            $t->timestamp('published_at');
            $t->timestamps();
            $t->unique(['source_key', 'external_id']);
            $t->index('published_at');
        });

        Schema::create('metrics', function (Blueprint $t) {
            $t->id();
            $t->string('source_key');
            $t->string('name');                    // kp_index, solar_flux, wind_speed, ...
            $t->foreignId('location_id')->nullable()->constrained()->cascadeOnDelete();
            $t->double('value');
            $t->timestamp('observed_at');
            $t->index(['name', 'location_id', 'observed_at']);
        });

        Schema::create('snapshots', function (Blueprint $t) {
            $t->id();
            $t->string('source_key');
            $t->string('key');                     // e.g. "current", "bands", "upcoming"
            $t->json('data');
            $t->timestamp('fetched_at');
            $t->unique(['source_key', 'key']);
        });

        Schema::create('summaries', function (Blueprint $t) {
            $t->id();
            $t->string('kind');                    // world_brief, space_brief, locations_brief
            $t->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $t->text('content');
            $t->string('model');
            $t->string('input_hash', 64);          // skip regenerating when inputs haven't changed
            $t->float('seconds')->nullable();      // how long the LLM took
            $t->unsignedInteger('tokens_in')->nullable();
            $t->unsignedInteger('tokens_out')->nullable();
            $t->timestamps();
            $t->index(['kind', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['summaries', 'snapshots', 'metrics', 'headlines', 'events', 'sources', 'locations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
