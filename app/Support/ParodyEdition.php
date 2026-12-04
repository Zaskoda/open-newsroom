<?php

namespace App\Support;

/**
 * "The Good News Special": a made-up edition that celebrates, with no restraint at all, the success of Open Newsroom.
 * Every headline is invented; nothing in it is news. It plays in the player at /shows/demo/play-parody (silent: no
 * audio) and is what the README's screenshots and the tour's studio screens are taken from, so no real headline,
 * place or person is ever in a picture of the project. Hold one frame with ?line=N&at=0.5.
 *
 * The cast here are the reporters who are on air least: the bench gets its moment.
 */
class ParodyEdition
{
    public static function edition(): array
    {
        $day = 86400;
        $t0 = strtotime('today 12:00 UTC');
        $line = fn (string $speaker, string $name, string $role, string $text, array $visual, array $extra = []) => [
            'speaker' => $speaker, 'name' => $name, 'role' => $role, 'text' => $text, 'audio' => null, 'url' => null,
            'seconds' => max(3, round(str_word_count($text) / 2.6, 1)), 'visuals' => [$visual], 'mood' => 'excited',
        ] + $extra;
        $amanda = fn (string $text, array $visual, array $extra = []) => $line('anchor', 'Amanda Pandit', 'The Good News Special', $text, $visual, $extra);
        $everywhere = ['Mexico', 'United States of America', 'Brazil', 'United Kingdom', 'France', 'Kenya', 'India', 'Japan', 'Australia', 'Canada'];

        $segments = [
            ['key' => 'open', 'title' => 'The Good News Special', 'lines' => [
                $amanda("Good evening. I'm Amanda Pandit, and tonight, in black and white: everything is going wonderfully.",
                    ['type' => 'opening', 'edition' => 'evening', 'time' => '19:00', 'weekday' => 'Friday', 'day' => 1, 'month' => 'April', 'part' => 'evening',
                        'prepared_label' => 'Prepared with unreasonable optimism'],
                    ['chyron' => 'A special report on very good news', 'mood' => 'warm']),
                $amanda('Our top story: an open source project has made waves, and surfers report the best swell in years.',
                    ['type' => 'headline', 'title' => 'Open source project makes waves; surfers report best swell in years', 'countries' => $everywhere],
                    ['chyron' => 'Open source project makes waves']),
                $amanda('And breaking news, from Jag Wire.',
                    ['type' => 'brand'], ['gestures' => [[0, 'handOver']]]),
            ]],
            ['key' => 'breaking', 'title' => 'Breaking', 'lines' => [
                $line('field:jag', 'Jag Wire', 'Breaking news', "Amanda, I can confirm it: nothing is broken. I repeat: nothing. We will keep watching it break no further.",
                    ['type' => 'title', 'title' => 'Breaking: nothing broken', 'places' => ['Mérida', 'Everywhere else']],
                    ['chyron' => 'Breaking: nothing broken', 'mood' => 'urgent']),
            ]],
            ['key' => 'sea', 'title' => 'The sea', 'lines' => [
                $line('data:noah', 'Noah Whale', 'The sea', 'Out at sea, the swell of good news has reached nine point eight metres. The usual is under two. The buoys are thrilled.',
                    ['type' => 'finding', 'stream' => 'Swell of good news', 'place' => 'The open sea', 'value' => '9.8', 'unit' => ' m', 'unusual' => 'Highest ever recorded',
                        'band' => [0.5, 2.0], 'series' => array_map(fn ($i) => [$t0 - (20 - $i) * 3600, round(1.0 + 0.04 * $i + ($i > 14 ? ($i - 14) * 1.4 : 0), 2)], range(0, 20)),
                        'confidence' => 'measured'],
                    ['chyron' => 'Making waves, measured']),
            ]],
            ['key' => 'weather', 'title' => 'Weather', 'lines' => [
                $line('weather', 'Marmie Whistler', 'Weather', 'The forecast: a high-pressure system of contributors settles over the region. Scattered stars by evening, and a hundred percent chance of pull requests.',
                    ['type' => 'weather', 'place' => 'Everywhere', 'current' => ['temp' => 23, 'feels' => 23, 'code' => 0, 'is_day' => true, 'humidity' => 40, 'dir' => 180],
                        'days' => array_map(fn ($i) => ['t' => $t0 + $i * $day, 'max' => 24 + $i, 'min' => 16 + $i, 'code' => [0, 1, 0, 0][$i], 'rain' => 0,
                            'sunrise' => $t0 - 5 * 3600 + $i * $day, 'sunset' => $t0 + 7 * 3600 + $i * $day], range(0, 3))],
                    ['chyron' => 'Forecast: 100% chance of pull requests']),
                $line('weather', 'Marmie Whistler', 'Weather', 'In the mountains, no snow to speak of. Only snowballing adoption.',
                    ['type' => 'tiles', 'heading' => 'In the mountains', 'tiles' => [
                        ['label' => 'Snow', 'value' => '0', 'unit' => ' cm', 'note' => 'none needed'],
                        ['label' => 'Adoption', 'value' => '▲', 'note' => 'snowballing', 'warn' => true],
                        ['label' => 'Avalanche risk', 'value' => 'Low', 'note' => 'of good ideas: high'],
                        ['label' => 'Visibility', 'value' => 'Open', 'note' => 'all the source'],
                    ]],
                    ['chyron' => 'Snowballing adoption in the mountains']),
            ]],
            ['key' => 'markets', 'title' => 'Markets', 'lines' => [
                $line('business', 'Frances Bacon', 'Business', 'Markets: Bitcoin is up on the news. Forks outperform spoons, and stars are up sharply. Everyone is bringing home the bacon. Not me. Please.',
                    ['type' => 'markets', 'quotes' => [
                        ['name' => 'Bitcoin', 'price' => 121000, 'change_pct' => 4.2, 'notes' => ['Fear and greed: pure joy']],
                        ['name' => 'Forks', 'price' => 1204, 'change_pct' => 38.0],
                        ['name' => 'Spoons', 'price' => 12.5, 'change_pct' => -0.2],
                        ['name' => 'Stars', 'price' => 4096, 'change_pct' => 412.0],
                        ['name' => 'Pull requests', 'price' => 2048, 'change_pct' => 64.0],
                        ['name' => 'Goodwill', 'price' => 9999, 'change_pct' => 7.7],
                    ]],
                    ['chyron' => 'Forks outperform spoons', 'mood' => 'amused']),
            ]],
            ['key' => 'world', 'title' => 'The world', 'lines' => [
                $line('politics_world', 'Geneva Conway', 'World politics', 'At the summit, a lasting peace. Tabs and spaces have agreed a ceasefire, and a long merge conflict has ended. Both sides agreed to rebase.',
                    ['type' => 'list', 'heading' => 'Agreed at the summit', 'items' => [
                        'Tabs and spaces agree a lasting ceasefire',
                        'Merge conflict ends peacefully; both sides agree to rebase',
                        'Every timezone recognised; none asked to wake for standup',
                        'Dark mode declared a human right',
                    ]],
                    ['chyron' => 'Merge conflict ends peacefully']),
                $line('politics_us', 'Phil A. Buster', 'US politics', "In Washington, the Senate passed it unanimously, after a debate of one sentence. I'll keep this short, too. Done.",
                    ['type' => 'title', 'title' => 'Senate passes it unanimously after one-sentence debate', 'places' => ['Washington']],
                    ['chyron' => 'A historically short speech', 'mood' => 'amused']),
            ]],
            ['key' => 'numbers', 'title' => 'The numbers', 'lines' => [
                $line('data:parker', 'Parker Possum', 'The internet', "Outages tonight: none. I checked twice. I even stopped playing dead to make sure.",
                    ['type' => 'tiles', 'heading' => 'Outages tonight', 'tiles' => [
                        ['label' => 'Services down', 'value' => '0'],
                        ['label' => 'Feeds failing', 'value' => '0'],
                        ['label' => 'Uptime', 'value' => '100', 'unit' => '%'],
                        ['label' => 'Possums awake', 'value' => '1', 'note' => 'a first', 'warn' => true],
                    ]],
                    ['chyron' => 'Uptime so high the possum woke up', 'mood' => 'surprised']),
                $line('data:bruno', 'Bruno Richter', 'The ground', 'And on the ground: people report that the earth moved. Our instruments agree. It was the news.',
                    ['type' => 'finding', 'stream' => 'Ground shaking', 'place' => 'Wherever it was installed', 'value' => '9.9', 'unit' => ' on the scale of delight',
                        'unusual' => 'The earth moved', 'band' => [0, 1], 'series' => array_map(fn ($i) => [$t0 - (12 - $i) * 3600, $i < 10 ? 0.2 + ($i % 3) * 0.1 : 3.3 * ($i - 9)], range(0, 12)),
                        'confidence' => 'official'],
                    ['chyron' => 'Readers report the earth moved']),
            ]],
            ['key' => 'following', 'title' => 'Following', 'lines' => [
                $line('field:sol', 'Sol Slowe', 'Following', 'After a very long inquiry into why everyone likes it, the findings are in. It is just good. I will now rest.',
                    ['type' => 'title', 'title' => 'Long inquiry finds newsroom "just good"', 'places' => ['The inquiry room']],
                    ['chyron' => 'Inquiry concludes, slowly', 'mood' => 'warm']),
                $line('field:missy', 'Missy Link', 'Following', 'And the missing link has been found. It was in the README the whole time.',
                    ['type' => 'title', 'title' => 'Missing link found in the README', 'places' => ['Line one']],
                    ['chyron' => 'Missing link found', 'mood' => 'curious']),
                $line('field:flora', 'Flora Mingo', 'Following', 'On the coast near Mérida, the flamingos stood on one leg in solidarity. Then on the other, out of joy.',
                    ['type' => 'map', 'places' => ['Celestún', 'Yucatán'], 'countries' => ['Mexico'], 'pins' => [['name' => 'Celestún', 'lat' => 20.86, 'lon' => -90.4]]],
                    ['chyron' => 'Flamingos stand in solidarity']),
                $line('data:dot', 'Dot Parachain', 'Open protocols', 'What shipped this week: one newsroom, four databases, and a cast that works for free. Decided by consensus, which took four minutes.',
                    ['type' => 'list', 'heading' => 'What shipped', 'items' => [
                        'The first public cut — main',
                        'SQLite, PostgreSQL, MariaDB and MySQL — all four',
                        'Self-hosting declared "very much at home" — scientists',
                        'A cast that works for free — the cast, reluctantly',
                    ]],
                    ['chyron' => 'Consensus reached in four minutes']),
            ]],
            ['key' => 'close', 'title' => 'Good night', 'lines' => [
                $amanda("That's the good news. All of it. Tomorrow: more. I'm Amanda Pandit. Good night.",
                    ['type' => 'rundown', 'heading' => 'Tonight', 'items' => ['Open source project makes waves', 'Breaking: nothing broken', 'Forks outperform spoons',
                        'A lasting peace', 'The earth moved'], 'at' => 4],
                    ['chyron' => 'Good night, and good news', 'mood' => 'warm']),
            ]],
        ];
        foreach ($segments as &$s) {
            $s['visual'] = $s['lines'][0]['visuals'][0];
        }

        return ['id' => 999003, 'show' => 'special', 'parent_id' => null, 'edition' => 'evening', 'date' => now()->toDateString(),
            'seconds' => (int) collect($segments)->flatMap(fn ($s) => $s['lines'])->sum('seconds'), 'model' => null,
            'title' => 'The Good News Special', 'produced' => now()->toIso8601String(), 'segments' => $segments];
    }
}
