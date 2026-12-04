<?php

/*
 * The starter pack's sources: general world news that works with no keys and no setup. Six are on; the rest ship
 * switched off ('off' => true): turn one on with `php artisan sources on <key>`, add your own with
 * `php artisan sources add <key> rss <url>`. Feed types are the classes in app/Feeds; see docs/SOURCES.md.
 */

use App\Feeds;

return [
    // --- on: the world, what people are reading, the ground, the sky over your places ---------------------------
    'wiki_current' => [
        'class' => Feeds\WikiCurrentEvents::class, 'name' => 'Wikipedia: Current events', 'role' => 'curated',
        'category' => 'news', 'poll_minutes' => 30, 'url' => 'https://en.wikipedia.org/wiki/Portal:Current_events',
    ],
    'wikipedia' => [
        'class' => Feeds\WikipediaTop::class, 'name' => 'Wikipedia: most-read articles',
        'category' => 'attention', 'poll_minutes' => 360, 'url' => 'https://wikimedia.org/api/rest_v1/metrics/pageviews/top',
    ],
    'rss_bbc' => [
        'class' => Feeds\Rss::class, 'name' => 'BBC World', 'short' => 'BBC', 'category' => 'news', 'poll_minutes' => 10,
        'url' => 'https://feeds.bbci.co.uk/news/world/rss.xml',
    ],
    'rss_guardian' => [
        'class' => Feeds\Rss::class, 'name' => 'The Guardian World', 'short' => 'Guardian', 'category' => 'news', 'poll_minutes' => 10,
        'url' => 'https://www.theguardian.com/world/rss',
    ],
    'usgs_quakes' => [
        'class' => Feeds\UsgsQuakes::class, 'name' => 'USGS earthquakes (M2.5+, past day)',
        'category' => 'hazards', 'poll_minutes' => 5, 'url' => 'https://earthquake.usgs.gov/earthquakes/feed/v1.0/summary/2.5_day.geojson',
    ],
    'weather' => [
        'class' => Feeds\OpenMeteo::class, 'name' => 'Open-Meteo: weather for your places',
        'category' => 'weather', 'poll_minutes' => 15, 'url' => 'https://api.open-meteo.com/v1/forecast',
    ],

    // --- off: more news ---------------------------------------------------------------------------------------
    'rss_aljazeera' => [
        'class' => Feeds\Rss::class, 'name' => 'Al Jazeera', 'short' => 'Al Jazeera', 'category' => 'news', 'poll_minutes' => 10, 'off' => true,
        'url' => 'https://www.aljazeera.com/xml/rss/all.xml',
    ],
    'rss_npr' => [
        'class' => Feeds\Rss::class, 'name' => 'NPR World', 'short' => 'NPR', 'category' => 'news', 'poll_minutes' => 10, 'off' => true,
        'url' => 'https://feeds.npr.org/1004/rss.xml',
    ],
    'rss_dw' => [
        'class' => Feeds\Rss::class, 'name' => 'DW (Germany)', 'short' => 'DW', 'category' => 'news', 'poll_minutes' => 30, 'off' => true,
        'url' => 'https://rss.dw.com/rdf/rss-en-world',
    ],

    // --- off: technology, science, the planet ------------------------------------------------------------------
    'hackernews' => [
        'class' => Feeds\HackerNews::class, 'name' => 'Hacker News front page', 'role' => 'social', 'category' => 'tech', 'poll_minutes' => 60, 'off' => true,
        'url' => 'https://hacker-news.firebaseio.com/v0/topstories.json',
    ],
    'rss_nasa' => [
        'class' => Feeds\Rss::class, 'name' => 'NASA: news releases', 'category' => 'interests', 'group' => 'science', 'poll_minutes' => 120,
        'off' => true, 'url' => 'https://www.nasa.gov/news-release/feed/', 'role' => 'firsthand',
    ],
    'eonet' => [
        'class' => Feeds\Eonet::class, 'name' => 'NASA EONET: fires, storms, volcanoes, floods', 'category' => 'hazards', 'poll_minutes' => 30,
        'off' => true, 'url' => 'https://eonet.gsfc.nasa.gov/api/v3/events',
    ],
    'swpc_kp' => [
        'class' => Feeds\SwpcKp::class, 'name' => 'NOAA space weather: the K-index', 'category' => 'space', 'poll_minutes' => 15, 'off' => true,
        'url' => 'https://services.swpc.noaa.gov/products/noaa-planetary-k-index.json',
    ],
    'air' => [
        'class' => Feeds\AirQuality::class, 'name' => 'Open-Meteo: air quality for your places', 'category' => 'weather', 'poll_minutes' => 60,
        'off' => true, 'url' => 'https://air-quality-api.open-meteo.com/v1/air-quality',
    ],

    // --- off: attention and markets ----------------------------------------------------------------------------
    'mastodon' => [
        'class' => Feeds\MastodonTrends::class, 'name' => 'Mastodon trends (mastodon.social)', 'role' => 'social', 'category' => 'attention', 'poll_minutes' => 60,
        'off' => true, 'url' => 'https://mastodon.social',
    ],
    'markets' => [
        'class' => Feeds\YahooMarkets::class, 'name' => 'Markets (Yahoo Finance)', 'category' => 'markets', 'poll_minutes' => 60, 'off' => true,
        'symbols' => [   // symbol => [label, group]
            '^GSPC' => ['S&P 500', 'US'], '^IXIC' => ['Nasdaq', 'US'], '^FTSE' => ['FTSE 100', 'Europe'], '^N225' => ['Nikkei 225', 'Asia'],
            'CL=F' => ['Crude oil (WTI)', 'Commodities'], 'GC=F' => ['Gold', 'Commodities'], 'EURUSD=X' => ['EUR / USD', 'FX'],
            'BTC-USD' => ['Bitcoin', 'Crypto'],
        ],
    ],
];
