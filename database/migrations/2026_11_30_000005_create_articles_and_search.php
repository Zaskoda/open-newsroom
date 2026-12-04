<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ARTICLES: the text of what we read or were sent in a feed, kept a short while (retention.articles, 14 days) so the
 * facts can be checked against it, it can be read from the story page, and it can be searched.
 * SEARCH_INDEX: full-text search over headlines, feed summaries, articles, facts and stories (Services\Search), made the
 * way each database does it: SQLite FTS5 (stems, accents ignored), PostgreSQL a weighted tsvector with a GIN index,
 * MySQL/MariaDB a plain table (matched with LIKE: their FULLTEXT index sees only committed rows).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('articles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('headline_id')->unique();
            $t->string('source_key')->index();
            $t->string('title', 400);
            $t->string('url', 1000)->nullable();
            $t->text('text');
            $t->unsignedInteger('words')->default(0);
            $t->string('from', 8);                    // page (we fetched it) | feed (the outlet sent the full text)
            $t->timestamp('published_at')->nullable()->index();
            $t->timestamps();
        });
        match (DB::getDriverName()) {
            'sqlite' => DB::statement("CREATE VIRTUAL TABLE search_index USING fts5(title, body, kind UNINDEXED, ref UNINDEXED, at UNINDEXED, tokenize = 'porter unicode61 remove_diacritics 2')"),
            default => Schema::create('search_index', function (Blueprint $t) {
                $t->id();
                $t->text('title');
                $t->longText('body');
                $t->string('kind', 16);
                $t->unsignedBigInteger('ref');
                $t->timestamp('at')->nullable();
                $t->index(['kind', 'ref']);
            }),
        };
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE search_index ADD COLUMN doc tsvector GENERATED ALWAYS AS (setweight(to_tsvector('english', coalesce(title, '')), 'A') || setweight(to_tsvector('english', coalesce(body, '')), 'B')) STORED");
            DB::statement('CREATE INDEX search_index_doc ON search_index USING gin (doc)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('search_index');
        Schema::dropIfExists('articles');
    }
};
