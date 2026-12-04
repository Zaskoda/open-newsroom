<?php

/*
 * The testing pack (phpunit.xml: NEWSROOM_PACK=testing): what the tests run against, so they never depend on a real
 * newsroom. A made-up home (Riverton, in a zone without daylight saving), the analyst driver and a voice studio (the
 * tests fake both), Bitcoin first in the markets, and the sources the tests name (packs/testing/sources.php).
 */
return [
    'engine' => [
        'sources' => require __DIR__.'/sources.php',
        'narration' => ['tts_url' => 'http://studio.test'],
        'converse' => ['connect_url' => 'http://connect.test'],
        'archon' => ['owner' => 'Sam', 'machine_names' => ['alpha', 'beta', 'gamma'],
            'identity' => 'I am Archon, the voice of {newsroom}. I watch the open web, so Sam, my creator, doesn\'t have to.',
            'machines' => 'My machines: alpha (the language model), beta (the newsroom) and gamma (my face).'],
    ],
    'newsroom' => [
        'name' => 'Test Newsroom',
        'timezone' => 'America/Regina',
        'home' => ['local' => 'Riverton', 'region' => 'Prairie', 'country' => 'Canada', 'area' => 'Riverton, Prairie',
            'about' => 'Millbrook, near Riverton, Prairie'],
        'topics' => ['Prairie', 'Riverton', 'hurricane', 'solar storm', 'AI'],
        'leave_out' => ['sports'],
        'speech' => ['providers' => ['studio']],
        'llm' => ['driver' => 'analyst'],
        'markets' => ['BTC-USD', '^GSPC', '^IXIC', 'CL=F', 'GC=F'],
        'places' => [
            ['Millbrook', 'Prairie', 'CA', 50.45, -104.61, 'America/Regina', true],
            ['London', 'England', 'GB', 51.50853, -0.12574, 'Europe/London', false],
            ['Tokyo', 'Tokyo', 'JP', 35.6895, 139.69171, 'Asia/Tokyo', false],
        ],
    ],
];
