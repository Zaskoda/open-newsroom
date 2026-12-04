<?php

/*
 * The cast (Support\Cast): the slots, the data desks and every person, with their voices (one key each: App\Speech maps
 * it per provider) and their looks (the reporter-faces kit). This is the starter cast, which the engine ships; a pack
 * overlays it (keyed: change one person's fields, or add people), and the Cast page saves changes per person on top.
 */
return [
    'anchor_chance' => 0.9,   // the main anchor, else a stand-in who says so

    'shift_chance' => 0.6,    // a desk's shift reporter, else another from the same crew

    /** The slots: what each covers. */
    'roles' => [
        'anchor' => ['role' => 'Anchor', 'covers' => 'The opening, the headlines, handing over, the close'],
        'world' => ['role' => 'World desk', 'covers' => 'Conflicts, diplomacy, disasters'],
        'americas' => ['role' => 'Americas desk', 'covers' => 'Mexico, Yucatán, the US, Latin America'],
        'politics_world' => ['role' => 'World politics', 'covers' => 'Elections, governments and parliaments outside the United States (the Politics segment, first)'],
        'politics_us' => ['role' => 'US politics', 'covers' => 'Washington: the White House, Congress, the courts, the states (the Politics segment, second)'],
        'business' => ['role' => 'Business', 'covers' => 'Markets, economy, crypto'],
        'science' => ['role' => 'Science & health', 'covers' => 'Science, health and medicine, space science'],
        'tech' => ['role' => 'Technology', 'covers' => 'Technology, AI, the internet, your subjects'],
        'trends' => ['role' => 'Culture & trends', 'covers' => 'What people are watching, searching and betting on'],
        'weather' => ['role' => 'Weather', 'covers' => 'The weather at home, the sea, the planet (space weather is Luna Ringtail\'s)'],
        'field' => ['role' => 'Field reporter', 'covers' => 'One followed story each, from edition to edition (assigned by Support/Following)'],
        'data' => ['role' => 'Data analyst', 'covers' => 'Each owns data streams and is on air only when a reading is unusual (Support/Analysts)'],
        'host' => ['role' => 'Show presenter', 'covers' => 'The Long Way Round and On the Hour: shows written from data (config/shows.php)'],
    ],

    /** Desks presented by a data analyst: desk => [person id, the role shown on the lower third]. */
    'data_desks' => ['space' => ['luna', 'Space weather'], 'cyber' => ['penny', 'Cyber report']],

    /**
     * Everyone: id => person. shift: main / stand-in (anchor), morning / midday / evening (desks).
     * why: the pun, and why this animal and voice suit the job (shown on the Cast page).
     */
    'people' => [
        // --- the anchor, and two stand-ins
        'avery' => ['role' => 'anchor', 'shift' => 'main', 'name' => 'Avery Eyrie', 'voice' => 'kokoro-af_heart', 'speed' => 0.92,
            'look' => ['animal' => 'eagle', 'outfit' => 'suit', 'accent' => '#39507a'],
            'why' => "An eyrie is an eagle's nest, and Avery is all bird. Eagle-eyed, steady, the clearest voice in the studio."],
        'howard' => ['role' => 'anchor', 'shift' => 'stand-in', 'name' => 'Howard Hooten', 'voice' => 'kokoro-am_adam', 'speed' => 0.95,
            'look' => ['animal' => 'owl', 'variant' => 'snowy', 'outfit' => 'suit', 'extras' => ['glasses']],
            'why' => 'A wise old owl with a hoot in his name, and a seasoned, low voice for the nights he sits in.'],
        'amanda' => ['role' => 'anchor', 'shift' => 'stand-in', 'name' => 'Amanda Pandit', 'voice' => 'kokoro-af_bella', 'speed' => 0.95,
            'look' => ['animal' => 'panda', 'outfit' => 'blazer'],
            'why' => 'A pandit is a learned expert, and she is a panda. Calm, black-and-white about the facts.'],

        // --- the world desk
        'penelope' => ['role' => 'world', 'shift' => 'morning', 'name' => 'Penelope Waddell', 'voice' => 'kokoro-bf_lily', 'speed' => 0.95,
            'look' => ['animal' => 'penguin', 'outfit' => 'blazer'],
            'why' => 'A penguin waddles, and already dresses for the news. Crisp British voice for the morning world round-up.'],
        'ursula' => ['role' => 'world', 'shift' => 'weekend', 'name' => 'Ursula Polaris', 'voice' => 'kokoro-bf_emma-2--bf_alice-1', 'speed' => 0.95,
            'look' => ['animal' => 'bear', 'variant' => 'polar', 'outfit' => 'vest'],
            'why' => 'Ursa is the bear, Polaris the north star: a polar bear who reports from the ends of the earth.'],
        'wolfgang' => ['role' => 'world', 'shift' => 'evening', 'name' => 'Wolfgang Howell', 'voice' => 'kokoro-bm_fable', 'speed' => 0.95,
            'look' => ['animal' => 'wolf', 'outfit' => 'blazer'],
            'why' => 'A wolf with a howl in his name and a grave British voice for the evening, when the news is heaviest.'],

        // --- the Americas desk
        'dolly' => ['role' => 'americas', 'shift' => 'morning', 'name' => 'Dolly Lama', 'voice' => 'kokoro-af_nova', 'speed' => 0.97,
            'look' => ['animal' => 'llama', 'variant' => 'brown', 'outfit' => 'sweater', 'outfitColor' => '#c0392b'],
            'why' => 'A llama from the Andes, serene as her name suggests, with a bright voice for the morning.'],
        'armando' => ['role' => 'americas', 'shift' => 'weekend', 'name' => 'Armando Dillo', 'voice' => 'kokoro-am_echo', 'speed' => 0.92,
            'look' => ['animal' => 'armadillo', 'outfit' => 'blazer'],
            'why' => 'An armadillo from the Texas-Mexico borderlands, armoured for any story, with a warm, easy voice.'],
        'cappy' => ['role' => 'americas', 'shift' => 'evening', 'name' => 'Cappy Barragán', 'voice' => 'kokoro-am_eric', 'speed' => 0.95,
            'look' => ['animal' => 'capybara', 'outfit' => 'sweater', 'outfitColor' => '#2e7d5b'],
            'why' => "Capybara, Barragán: the world's calmest animal, from South America, with a calm voice to match."],

        // --- business
        'morgan' => ['role' => 'business', 'shift' => 'morning', 'name' => 'Morgan Steerley', 'voice' => 'kokoro-am_fenrir', 'speed' => 0.97,
            'look' => ['animal' => 'bull', 'variant' => 'black', 'outfit' => 'suit'],
            'why' => "A bull (a steer) named for a bank: the market's opening bell is his time of day."],
        'frances' => ['role' => 'business', 'shift' => 'weekend', 'name' => 'Frances Bacon', 'voice' => 'kokoro-af_sky', 'speed' => 0.97,
            'look' => ['animal' => 'pig', 'outfit' => 'suit', 'accent' => '#7a3b5c'],
            'why' => 'A pig, so a piggy bank, and Bacon, so a philosopher: she thinks about where your money goes.'],
        'wally' => ['role' => 'business', 'shift' => 'evening', 'name' => 'Wally Street', 'voice' => 'kokoro-am_liam', 'speed' => 0.95,
            'look' => ['animal' => 'walrus', 'outfit' => 'suit', 'accent' => '#1f4e3d'],
            'why' => 'Walrus, Wall Street. A big, unhurried voice for the closing numbers.'],

        // --- science and health (two editions a day since 2026-11-30: Octavia mornings, Hedy evenings)
        'octavia' => ['role' => 'science', 'shift' => 'morning', 'name' => 'Octavia Inkwell', 'voice' => 'kokoro-af_jessica', 'speed' => 0.95,
            'look' => ['animal' => 'octopus', 'variant' => 'blue', 'outfit' => 'labcoat', 'extras' => ['glasses']],
            'why' => 'Octa- for eight arms and an inkwell to write with: the cleverest animal in the sea, with a precise voice.'],
        // --- politics (since 2026-12-01): two correspondents, each on every edition (one person to a role, like technology)
        'geneva' => ['role' => 'politics_world', 'shift' => 'main', 'name' => 'Geneva Conway', 'voice' => 'kokoro-bf_lily-2--bf_emma-1', 'speed' => 0.96,
            'look' => ['animal' => 'giraffe', 'outfit' => 'blazer', 'outfitColor' => '#2f3e5c', 'accent' => '#c9a227'],
            'why' => 'Geneva, of the conventions and the summits; a giraffe, who takes the long view over every border. A calm British voice for the world\'s politics.'],
        'phil' => ['role' => 'politics_us', 'shift' => 'main', 'name' => 'Phil A. Buster', 'voice' => 'kokoro-am_fenrir-2--am_liam-1', 'speed' => 0.97,
            'look' => ['animal' => 'dog', 'variant' => 'brown', 'outfit' => 'suit', 'accent' => '#8b1e2d'],
            'why' => 'A filibuster, the Senate\'s longest speech; a dog, the newshound who never lets go of a story. An American voice for Washington.'],
        // --- technology: one reporter, on every edition (the desk was split from science on 2026-11-30)
        'axel' => ['role' => 'tech', 'shift' => 'main', 'name' => 'Axel Lotl', 'voice' => 'kokoro-am_onyx', 'speed' => 0.97,
            'look' => ['animal' => 'axolotl', 'outfit' => 'hoodie', 'outfitColor' => '#4a5a8c'],
            'why' => 'An axolotl, the lab favourite that regrows its own limbs: our technology reporter.'],
        // --- science and health, evening
        'hedy' => ['role' => 'science', 'shift' => 'evening', 'name' => 'Hedy Hogarth', 'voice' => 'kokoro-bf_emma-2--bf_isabella-1', 'speed' => 0.97,
            'look' => ['animal' => 'hedgehog', 'outfit' => 'labcoat'],
            'why' => 'A hedgehog named after Hedy Lamarr, the actress who co-invented frequency hopping. Bright British voice.'],

        // --- culture and trends
        'polly' => ['role' => 'trends', 'shift' => 'morning', 'name' => 'Polly Hearsay', 'voice' => 'kokoro-af_kore', 'speed' => 0.97,
            'look' => ['animal' => 'parrot', 'variant' => 'green', 'outfit' => 'tee', 'outfitColor' => '#e67e22'],
            'why' => 'A parrot repeats what she hears: what people are saying, polls and odds. Upbeat voice.'],
        'tom' => ['role' => 'trends', 'shift' => 'weekend', 'name' => 'Tom Scroll', 'voice' => 'kokoro-am_puck', 'speed' => 0.98,
            'look' => ['animal' => 'cat', 'variant' => 'ginger', 'outfit' => 'hoodie', 'outfitColor' => '#b5562f'],
            'why' => 'A tomcat who has scrolled the whole internet (cats run it anyway). Young, quick voice.'],
        'meera' => ['role' => 'trends', 'shift' => 'evening', 'name' => 'Meera Katz', 'voice' => 'kokoro-af_river', 'speed' => 0.97,
            'look' => ['animal' => 'meerkat', 'outfit' => 'blazer', 'outfitColor' => '#8e6c3a'],
            'why' => 'A meerkat stands up and watches everything: what the crowd is looking at tonight.'],

        // --- weather and sky
        'lily' => ['role' => 'weather', 'shift' => 'morning', 'name' => 'Lily Pond', 'voice' => 'kokoro-bf_emma-2--bf_lily-1', 'speed' => 1.0,
            'look' => ['animal' => 'frog', 'variant' => 'tree', 'outfit' => 'sweater'],
            'why' => 'A tree frog loves rain and knows the sky by heart. Soft Scottish voice for the morning forecast.'],
        'drake' => ['role' => 'weather', 'shift' => 'weekend', 'name' => 'Drake Puddleton', 'voice' => 'kokoro-bm_daniel', 'speed' => 0.98,
            'look' => ['animal' => 'duck', 'variant' => 'mallard', 'outfit' => 'sweater', 'outfitColor' => '#3e6e9c'],
            'why' => "A drake is a male duck, and it's lovely weather for ducks. Cheerful northern voice."],
        'aurora' => ['role' => 'weather', 'shift' => 'evening', 'name' => 'Aurora Frost', 'voice' => 'kokoro-bf_alice-2--bf_emma-1', 'speed' => 0.97,
            'look' => ['animal' => 'fox', 'variant' => 'arctic', 'outfit' => 'winter'],
            'why' => 'An arctic fox named for the northern lights: the evening sky, the stars, and the frost. Gentle British voice.'],

        // --- field reporters: one followed story each (Support/Following); names, animals and voices from Fable
        'jag' => ['role' => 'field', 'shift' => 'field', 'name' => 'Jag Wire', 'voice' => 'kokoro-am_adam-2--am_echo-1', 'speed' => 0.97,
            'temperament' => 'breaking', 'home' => ['yucatan'], 'look' => ['animal' => 'jaguar', 'outfit' => 'vest'],
            'why' => 'On the wire: breaking news. A jaguar from Yucatán, with a Spanish-accented voice.'],
        'flora' => ['role' => 'field', 'shift' => 'field', 'name' => 'Flora Mingo', 'voice' => 'kokoro-af_alloy', 'speed' => 0.97,
            'temperament' => 'coasts and wetlands', 'home' => ['yucatan'], 'look' => ['animal' => 'flamingo', 'outfit' => 'vest'],
            'why' => "Stands on one leg and watches: coasts and wetlands, from the flamingo lagoons of the Yucatán coast."],
        'coco' => ['role' => 'field', 'shift' => 'field', 'name' => 'Coco Mundi', 'voice' => 'kokoro-af_aoede', 'speed' => 0.97,
            'temperament' => 'nosy', 'home' => ['yucatan'], 'look' => ['animal' => 'coati', 'outfit' => 'vest'],
            'why' => 'A coatimundi: nosy, into everything, from the Yucatán forest.'],
        'manny' => ['role' => 'field', 'shift' => 'field', 'name' => 'Manny Teague', 'voice' => 'kokoro-am_adam-2--am_eric-1', 'speed' => 0.97,
            'temperament' => 'calm water', 'home' => ['yucatan'], 'look' => ['animal' => 'manatee', 'outfit' => 'vest'],
            'why' => "Calm, slow water: lagoons and rivers, a manatee from the Yucatán's lagoons."],
        'scoop' => ['role' => 'field', 'shift' => 'field', 'name' => 'Scoop Billings', 'voice' => 'kokoro-am_adam-2--am_fenrir-1', 'speed' => 0.97,
            'temperament' => 'scoops', 'home' => ['pacific-mexico'], 'look' => ['animal' => 'pelican', 'variant' => 'brown', 'outfit' => 'vest'],
            'why' => "A bill made for scoops, from Mexico's Pacific coast."],
        'kai' => ['role' => 'field', 'shift' => 'field', 'name' => 'Kai Yote', 'voice' => 'kokoro-am_adam-2--am_liam-1', 'speed' => 0.97,
            'temperament' => 'adaptable', 'home' => ['southwest', 'pacific-coast'], 'look' => ['animal' => 'coyote', 'outfit' => 'vest'],
            'why' => 'A coyote: adaptable, at home in cities and deserts alike.'],
        'otto' => ['role' => 'field', 'shift' => 'field', 'name' => 'Otto Rivers', 'voice' => 'kokoro-am_adam-2--am_onyx-1', 'speed' => 0.97,
            'temperament' => 'water', 'home' => ['pacific-coast'], 'look' => ['animal' => 'otter', 'outfit' => 'vest'],
            'why' => 'An otter: water, coasts and ports.'],
        'finn' => ['role' => 'field', 'shift' => 'field', 'name' => 'Finn Sound', 'voice' => 'kokoro-am_adam-2--am_puck-1', 'speed' => 0.97,
            'temperament' => 'the sea', 'home' => ['pacific-coast'], 'look' => ['animal' => 'orca', 'outfit' => 'vest'],
            'why' => "Puget Sound's orca: the sea and what is in it."],
        'marmie' => ['role' => 'field', 'shift' => 'field', 'name' => 'Marmie Whistler', 'voice' => 'kokoro-bf_alice-2--bf_isabella-1', 'speed' => 0.97,
            'temperament' => 'mountains and snow', 'home' => ['ski-towns', 'north-europe'], 'look' => ['animal' => 'marmot', 'outfit' => 'vest'],
            'why' => "Whistler is named for the marmot's whistle: mountains and snow."],
        'cliff' => ['role' => 'field', 'shift' => 'field', 'name' => 'Cliff Ramsey', 'voice' => 'kokoro-am_echo-2--am_adam-1', 'speed' => 0.97,
            'temperament' => 'difficult ground', 'home' => ['ski-towns'], 'look' => ['animal' => 'bighorn', 'outfit' => 'vest'],
            'why' => 'A bighorn ram, sure-footed on difficult ground.'],
        'monty' => ['role' => 'field', 'shift' => 'field', 'name' => 'Monty Antler', 'voice' => 'kokoro-am_echo-2--am_eric-1', 'speed' => 0.97,
            'temperament' => 'remote', 'home' => ['ski-towns', 'north-europe'], 'look' => ['animal' => 'moose', 'outfit' => 'vest'],
            'why' => 'A moose with a Canadian voice: the north, the cold, the remote.'],
        'buff' => ['role' => 'field', 'shift' => 'field', 'name' => 'Buff Lowell', 'voice' => 'kokoro-bm_lewis', 'speed' => 0.97,
            'temperament' => 'the plains', 'home' => ['ski-towns'], 'look' => ['animal' => 'bison', 'outfit' => 'vest'],
            'why' => 'A bison: the plains, land, long distances.'],
        'echo' => ['role' => 'field', 'shift' => 'field', 'name' => 'Echo Nightly', 'voice' => 'kokoro-af_jadzia', 'speed' => 0.97,
            'temperament' => 'overnight', 'home' => ['texas', 'southwest'], 'look' => ['animal' => 'bat', 'outfit' => 'vest'],
            'why' => "A bat from Austin's bridge: what happened while you slept."],
        'carrie' => ['role' => 'field', 'shift' => 'field', 'name' => 'Carrie Pidgeon', 'voice' => 'kokoro-bf_alice-2--bf_lily-1', 'speed' => 0.97,
            'temperament' => 'the city', 'home' => ['northeast'], 'look' => ['animal' => 'pigeon', 'outfit' => 'vest'],
            'why' => 'A carrier pigeon: messages from the city.'],
        'rocky' => ['role' => 'field', 'shift' => 'field', 'name' => 'Rocky Bandit', 'voice' => 'kokoro-am_echo-2--am_fenrir-1', 'speed' => 0.97,
            'temperament' => 'digging', 'home' => ['northeast'], 'look' => ['animal' => 'raccoon', 'outfit' => 'vest'],
            'why' => 'A raccoon goes through the bins: our investigations.'],
        'sol' => ['role' => 'field', 'shift' => 'field', 'name' => 'Sol Slowe', 'voice' => 'kokoro-bm_george-2--bm_fable-1', 'speed' => 0.97,
            'temperament' => 'slow burn', 'home' => ['andes-amazon'], 'look' => ['animal' => 'sloth', 'outfit' => 'vest'],
            'why' => 'A sloth: trials, inquiries, anything that takes months.'],
        'boris' => ['role' => 'field', 'shift' => 'field', 'name' => 'Boris Bristle', 'voice' => 'kokoro-am_echo-2--am_liam-1', 'speed' => 0.97,
            'temperament' => 'accountability', 'home' => ['north-europe'], 'look' => ['animal' => 'boar', 'outfit' => 'vest'],
            'why' => 'A wild boar from Berlin who bristles at a bad answer: accountability.'],
        'missy' => ['role' => 'field', 'shift' => 'field', 'name' => 'Missy Link', 'voice' => 'kokoro-bf_isabella-2--bf_emma-1', 'speed' => 0.97,
            'temperament' => 'the missing link', 'home' => ['iberia-north-africa', 'north-europe'], 'look' => ['animal' => 'lynx', 'outfit' => 'vest'],
            'why' => 'An Iberian lynx who finds the missing link.'],
        'leona' => ['role' => 'field', 'shift' => 'field', 'name' => 'Leona Pride', 'voice' => 'kokoro-bf_isabella-2--bf_alice-1', 'speed' => 0.97,
            'temperament' => 'power', 'home' => ['southern-africa'], 'look' => ['animal' => 'lioness', 'outfit' => 'vest'],
            'why' => 'A lioness: power, and those who hold it.'],
        'ellie' => ['role' => 'field', 'shift' => 'field', 'name' => 'Ellie Trunkett', 'voice' => 'kokoro-bf_isabella-2--bf_lily-1', 'speed' => 0.97,
            'temperament' => 'long memory', 'home' => ['east-asia', 'southern-africa'], 'look' => ['animal' => 'elephant', 'outfit' => 'vest'],
            'why' => 'An elephant never forgets: the long-running story.'],

        // --- the shows' presenters (docs/SHOWS-BIBLE.md, "People"); faces: the nearest animal the kit has (docs/REPORTERS.md)
        'wanda' => ['role' => 'host', 'shift' => 'long-way', 'name' => 'Wanda Lust', 'voice' => 'kokoro-bf_emma', 'speed' => 0.97,   // p240
            'look' => ['animal' => 'crane', 'outfit' => 'vest', 'outfitColor' => '#8e6c3a'],
            'why' => 'An arctic tern, the longest migration of any animal: she has been everywhere and never tires of it. Presents The Long Way Round.'],
        'robin' => ['role' => 'host', 'shift' => 'hourly-morning', 'name' => 'Robin Earley', 'voice' => 'kokoro-bf_alice', 'speed' => 1.05,   // p229
            'look' => ['animal' => 'roadrunner', 'outfit' => 'sweater', 'outfitColor' => '#c0392b'],
            'why' => 'The early bird: bright, quick, exact. On the Hour from 5 in the morning to 1 in the afternoon.'],
        'dash' => ['role' => 'host', 'shift' => 'hourly-afternoon', 'name' => 'Dash Harewood', 'voice' => 'kokoro-bm_george', 'speed' => 1.05,   // p254
            'look' => ['animal' => 'rabbit', 'variant' => 'grey', 'outfit' => 'blazer', 'outfitColor' => '#3e6e9c'],
            'why' => 'A hare: fast and tidy, never out of breath. On the Hour from 1 in the afternoon to 9 at night.'],
        'nyx' => ['role' => 'host', 'shift' => 'hourly-night', 'name' => 'Nyx Nightjar', 'voice' => 'kokoro-bf_isabella', 'speed' => 0.95,   // p262
            'look' => ['animal' => 'owl', 'outfit' => 'sweater', 'outfitColor' => '#2c3e50'],
            'why' => 'A nightjar: low, calm, awake while you are not. On the Hour from 9 at night to 5 in the morning.'],

        // --- the data analysts (Fable's CAST.md): each owns streams and speaks only when a reading is unusual ---
        'bruno' => ['role' => 'data', 'shift' => 'data', 'name' => 'Bruno Richter', 'voice' => 'kokoro-bm_george-2--bm_daniel-1', 'speed' => 0.96,   // p226
            'look' => ['animal' => 'bear', 'outfit' => 'sweater', 'extras' => ['glasses']],
            'why' => 'The Richter scale: earthquakes, volcanoes and disaster alerts. A brown bear, steady on shaking ground.'],
        'noah' => ['role' => 'data', 'shift' => 'data', 'name' => 'Noah Whale', 'voice' => 'kokoro-am_echo-2--am_onyx-1', 'speed' => 0.96,   // awb, Scottish
            'look' => ['animal' => 'narwhal', 'outfit' => 'sweater'],
            'why' => 'Say it quickly. Buoys, waves, sea temperature and hurricanes, in a Scottish voice.'],
        'luna' => ['role' => 'data', 'shift' => 'data', 'name' => 'Luna Ringtail', 'voice' => 'kokoro-af_heart-2--af_bella-1', 'speed' => 0.96,   // ljm
            'look' => ['animal' => 'lemur', 'outfit' => 'hoodie'],
            'why' => 'Big eyes for the night: the solar wind, geomagnetic storms, the aurora, asteroids.'],
        'penny' => ['role' => 'data', 'shift' => 'data', 'name' => 'Penny Golin', 'voice' => 'kokoro-af_heart-2--af_sarah-1', 'speed' => 0.96,   // axb
            'look' => ['animal' => 'pangolin', 'outfit' => 'hoodie', 'extras' => ['glasses']],
            'why' => 'Armoured. Exploited vulnerabilities, ransomware claims and the threat level.'],
        'parker' => ['role' => 'data', 'shift' => 'data', 'name' => 'Parker Possum', 'voice' => 'kokoro-bm_george-2--bm_lewis-1', 'speed' => 0.96,   // p360
            'look' => ['animal' => 'opossum', 'outfit' => 'tee'],
            'why' => 'Plays dead, so knows an outage when it sees one: the internet, services, mesh networks.'],
        'tally' => ['role' => 'data', 'shift' => 'data', 'name' => 'Tally Tapir', 'voice' => 'kokoro-af_heart-2--af_nova-1', 'speed' => 0.96,   // ksp
            'look' => ['animal' => 'tapir', 'outfit' => 'blazer'],
            'why' => 'Keeps the tally: ships through the chokepoints, fuel and food prices.'],
        'rusty' => ['role' => 'data', 'shift' => 'data', 'name' => 'Rusty Radar', 'voice' => 'kokoro-bm_fable-2--bm_george-1', 'speed' => 0.96,   // p243
            'look' => ['animal' => 'fox', 'outfit' => 'blazer', 'extras' => ['headset']],
            'why' => 'What is in the air: airports, aircraft overhead, military flights.'],
        'dot' => ['role' => 'data', 'shift' => 'data', 'name' => 'Dot Parachain', 'voice' => 'kokoro-af_heart-2--af_sky-1', 'speed' => 0.96,   // lnh
            'look' => ['animal' => 'mouse', 'outfit' => 'hoodie'],
            'why' => 'Polkadot\'s DOT and its parachains: open-protocol governance, releases and public funding. Reports what shipped and what was decided, never prices.'],
    ],
];
