<?php

/*
 * The shows: one place that says what each programme is (docs/PLAN-SHOWS.md, docs/SHOWS-BIBLE.md).
 * `broadcasts.show` holds the key. Jobs, the Shows pages and the recorder all read this; nothing else
 * should hard-code a show's title, schedule or Jellyfin series.
 *
 *   title     its name on screen and in menus
 *   about     one line for the Shows page
 *   when      in words, for people
 *   model     does it need the language model? The new shows do not: they are written from data.
 *   length    the target, in seconds [from, to]
 *   series    the Jellyfin series it is recorded into by itself (null: not recorded on its own)
 *   keep      how many recordings and how many days of editions to keep
 */
return [
    'shows' => [
        'news' => [
            'title' => '{newsroom} News', 'short' => 'News',
            'about' => 'The four editions: the world, your places, markets, the stories we follow.',
            'when' => 'Morning 09:15 (after the American markets open) and evening 17:45',
            'model' => true, 'length' => [600, 780], 'series' => '{newsroom} News', 'keep' => 30,
        ],
        // today's "Your places" programme: the key stays `places` (existing rows), the name is The Rounds
        'places' => [
            'title' => 'The Rounds', 'short' => 'The Rounds',
            'about' => 'A visit to each of your regular places: now, next, and anything notable.',
            'when' => 'After each news edition',
            'model' => false, 'length' => [240, 360], 'series' => null, 'keep' => 30,
            'layers' => ['here', 'regular'],
        ],
        'long-way' => [
            'title' => 'The Long Way Round', 'short' => 'The Long Way Round',
            'about' => 'Everywhere else we care about, in five legs: one sentence a place.',
            'when' => 'Once a day, after the evening Rounds',
            'model' => false, 'length' => [480, 600], 'series' => null, 'keep' => 30,
            'layers' => ['favorite', 'noticed'], 'after' => 'evening', 'presenter' => 'wanda',
            'legs' => ['mountains' => 'The Mountains', 'coasts' => 'The Coasts', 'americas' => 'The Americas',
                'europe-africa' => 'Europe and Africa', 'asia' => 'Asia'],
        ],
        // one-off editions from a fixed script (php artisan shows:special docs/tour/tour.json): no model, no data
        'special' => [
            'title' => 'Specials', 'short' => 'Specials',
            'about' => 'One-off editions written by hand: the tour of Open Newsroom, announcements.',
            'when' => 'When one is made',
            'model' => false, 'length' => [30, 300], 'series' => null, 'keep' => 20,
        ],
        'hourly' => [
            'title' => 'On the Hour', 'short' => 'On the Hour',
            'about' => 'Only what changed in the last hour. A sentence is long.',
            'when' => 'Every hour, on the hour; no episode when nothing changed',
            'model' => false, 'length' => [30, 90], 'series' => '{newsroom} On the Hour', 'keep' => 72,
            'max_items' => 5,
            // how far something must move in one hour to count as a change (percent)
            'moves' => ['BTC-USD' => 1.5, '^GSPC' => 0.7, '^IXIC' => 0.7, 'CL=F' => 1.5, 'GC=F' => 1.5],   // a pack adds its own markets
            'quake' => 6.0,
            // who presents which hours at home (from, to; inclusive, wrapping midnight): docs/SHOWS-BIBLE.md, "People"
            'presenters' => ['robin' => [5, 12], 'dash' => [13, 20], 'nyx' => [21, 4]],
        ],
    ],

    // recordings made of more than one show, as one video
    'recordings' => [
        'tour' => [
            'title' => 'The Grand Tour', 'about' => 'The Rounds, then The Long Way Round: every place, one video.',
            'parts' => ['places', 'long-way'], 'when' => 'Once a day, after the evening Long Way Round',
            'series' => '{newsroom} Places', 'keep' => 30,
        ],
    ],
];
