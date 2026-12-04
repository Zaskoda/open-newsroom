<?php

/*
 * The starter pack: general world news that works with almost no setup. The engine's own defaults (config/newsroom.php,
 * config/cast.php: the cast, six sample places: London, New York, Tokyo, Sydney, Cape Town, Mérida) plus the sources below. Copy this folder to start a
 * pack of your own (docs/PACKS.md) and pick it with NEWSROOM_PACK=<folder>.
 */
return [
    'engine' => [
        'sources' => require __DIR__.'/sources.php',
        // the interests it starts with (the Interests page); add your own groups, topics and sources' topics
        'topic_groups' => [
            'world' => ['label' => 'World', 'topics' => ['world' => 'World news']],
            'tech' => ['label' => 'Technology & science', 'topics' => ['tech' => 'Tech news', 'science' => 'Science', 'space' => 'Space']],
        ],
        'source_topics' => [
            'rss_bbc' => [['world'], 'general'], 'rss_guardian' => [['world'], 'general'], 'rss_aljazeera' => [['world'], 'general'],
            'rss_npr' => [['world'], 'general'], 'rss_dw' => [['world'], 'general'],
            'hackernews' => [['tech'], 'general'], 'rss_nasa' => [['space', 'science'], 'specialized'],
        ],
    ],
    'newsroom' => [
        'name' => 'Open Newsroom',
    ],
];
