<?php

namespace Tests\Feature;

use App\Models\Story;
use App\Models\StoryScope;
use App\Services\Scopes;
use App\Services\StoryGraph;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The membership test and the clusters against REAL data: production's scopes and "would attach" suggestions of
 * 2026-11-30 (advise mode), copied here. Of 400 sampled suggestions 32 stay inside their story under the rarity rules,
 * all of them right on review; the wrong ones below are the commonest patterns (a common name + a country + the dates,
 * an organisation counted as a place, a country counted as a name, a surname that is an ordinary word).
 */
class ScopesRealDataTest extends TestCase
{
    use RefreshDatabase;

    /** story id => [event, who, where], as production had them (who and where still with the old wrong kinds). */
    private const REAL_SCOPES = [
        248 => ['Ukraine claims laser downed Russian drone in world first', ['Russian warship', 'Kyiv', 'cargo vessel', 'Ukraine\'s security service'], ['Ukraine', 'Russia', 'off Libya', 'Kyiv', 'undisclosed location', 'Libya']],
        260 => ['The US Army detonated nearly 5 tons of lead azide at the Iowa Army Ammunition Plant in Mid', ['federal appeals court'], ['Iowa', 'US', 'Middletown', 'Iowa Army Ammunition Plant', 'United States of America']],
        300 => ['Macy\'s Thanksgiving Day Parade Postponed Due To Storm', ['Macy\'s', 'AccuWeather', 'Forecasters', 'millions of Americans'], ['New York City', 'United States', 'United States of America', 'Virginia', 'US east coast', 'US south-east']],
        453 => ['US FCC approves SpaceX plan for one million space satellites', ['SpaceX', 'US Federal Communications Commission', 'Elon Musk', 'U.S. government', 'scientists', 'space industry', 'University of Auckland', 'University of Canterbury', 'Monash University', 'Professor Laura Revell', 'Michael Brown'], ['United States', 'space', 'Low Earth Orbit', 'United States of America', 'U.S']],
        493 => ['Nvidia CEO Jensen Huang to testify before Congress on China spy allegations', ['Nvidia', 'Alice Huang'], ['Southeast Asia', 'Chinese data center', 'China', 'Malaysia', 'Washington', 'D.C', 'United States', 'United States of America']],
        513 => ['Israeli strikes kill four in Gaza while sparing Hamas leader\'s son', ['Hamas', 'Khalil al-Hayya', 'Izzeldeen al-Hayya', 'Basem Naim', 'Israeli Defence Minister Israel Katz', 'Palestinian Wafa news agency', 'Khaled Abu Nada', 'Israeli military', 'Benjamin Netanyahu', 'Palestinian medics', 'U.S. President Donald Trump'], ['Gaza', 'northern Gaza', 'Rafah', 'Khan Younis', 'Palestine', 'Bir al-Naaja area', 'Jabalia refugee camp', 'Muawiya Mosque', 'al-Bahr Street', 'al-Mawasi area']],
        560 => ['Trump open to pardoning Jensen Huang if needed: ‘It’s always an option’', ['Alice Huang', 'Jim Himes', 'Jensen Huang', 'Nvidia', 'US lawmakers', 'Alice Huang\'s father'], ['China', 'United States of America', 'US House intelligence committee', 'CNN', 'Villa Patriótica N.º 5', 'Nanzhushan', 'Hunan', 'Israel']],
        570 => ['Zelenskyy Compares Trump Calling Putin Friend To Hitler', ['Volodymyr Zelenskyy', 'Donald Trump', 'Vladimir Putin', 'Dmitry Peskov', 'Jared Kushner', 'Steve Witkoff'], ['Ukraine', 'Kyiv', 'United States', 'Russia', 'Severodvinsk', 'Russia\'s northwestern Archangelsk region', 'Libya', 'Mar-a-Lago', 'China', 'European Union']],
        580 => ['Hackers breach US Air Force Cloud One platform', ['Hackers', 'Reuters', 'Cyber Command', 'Leidos', 'SAIC', 'U.S. Air Force', 'US Air Force'], ['US Air Force Cloud One platform', 'Washington', 'United States', 'United States of America', 'U.S. Air Force Cloud One platform', 'North America', 'U.S. Air Force locations around the world']],
        581 => ['UK DWP confirms cyberattack disrupts pension and benefits services', ['Department for Work and Pensions', 'National Cyber Security Center', 'Government Cyber Coordination Center', 'Prime Minister\'s office', 'National Cyber Security Centre'], ['United Kingdom', 'Department for Work and Pensions']],
        583 => ['Coalition talks between Benjamin Netanyahu and Gadi Eisenkot concluded without progress on', ['Benjamin Netanyahu', 'Gadi Eisenkot', 'Yashar party', 'Likud', 'Yair Golan', 'Yousef Jabareen', 'Al Jazeera', 'Likud party'], ['Israel', 'Tel Aviv', 'Bethlehem', 'occupied West Bank', 'Palestine']],
        593 => ['Norse Atlantic Airways operating unit files for bankruptcy amid fuel costs', ['Norse Atlantic ASA', 'Norse Atlantic\'s Norwegian operating unit', 'Norse CEO Eivind Roald', 'AerCap Holdings', 'BOC Aviation', 'Norse Atlantic', 'Norse Atlantic Airways AS', 'Norse Atlantic UK subsidiary', 'Eivind Roald'], ['Norway', 'Oslo', 'Arendal', 'Europe', 'Middle East', 'Gulf', 'United Kingdom', 'Iran']],
        604 => ['Duran Duran guitarist Andy Taylor dies at 65 after cancer battle', ['Andy Taylor', 'Duran Duran', 'Simon Le Bon', 'Sir Rod Stewart', 'Gary Kemp', 'Tracey Taylor', 'Tracy Wilson-Taylor', 'Nick Rhodes', 'John Taylor'], ['United Kingdom', 'Birmingham', 'home', 'northeast of England']],
        606 => ['Mexico Files Formal Complaint Over New DEA Cartel Tip Lines', ['President Claudia Sheinbaum', 'Foreign Affairs Minister Roberto Velasco', 'U.S. Ambassador Ron Johnson', 'DEA Administrator Terry Cole', 'Mexico News Daily', 'Mexico', 'United States', 'Drug Enforcement Administration', 'Foreign Minister Juan Ramon de la Fuente', 'US ambassador to Mexico'], ['Mexico City', 'United States', 'Sinaloa', 'Mexico', 'U.S. Embassy in Mexico', 'United States of America']],
        609 => ['US forces disable merchant ship attempting to breach Iran blockade', ['Mohammad Mokhber', 'US Central Command', 'Iranian state media', 'Shahram Irani', 'U.S. Central Command', 'M/V Pacific Archer'], ['Iran', 'Gulf of Oman', 'Bandar Abbas', 'United States of America', 'Oman']],
        616 => ['OpenAI countersues Apple over alleged trade secret theft', ['OpenAI', 'Apple', 'io Products', 'Sir Jony Ive'], ['California', 'USA', 'United States of America', 'OpenAI', 'Apple']],
        628 => ['Saudi Coalition Official Says Yemen War Could End Tomorrow', ['Saudi Arabia', 'Saudi-led coalition', 'Houthi fighters', 'Houthi-run Health Ministry', 'Houthi news agency Saba', 'Houthi news outlet Almasirah'], ['Yemen', 'Saudi Arabia', 'Riyadh', 'Sanaa', 'Red Sea', 'Pakistan']],
        631 => ['Sanchez\'s big gamble: Will Spain swing from Socialists to hard right?', ['Pedro Sánchez', 'Popular Party', 'Vox party', 'Alberto Núñez Feijóo', 'Santiago Abascal', 'Donald Trump', 'Diario de Prairie'], ['Spain', 'Madrid', 'Abroad']],
        652 => ['Jess Wilson sworn in as Victoria\'s premier after Liberal election win', ['Ben Carroll', 'Jess Wilson', 'Victorian Coalition', 'Labor', 'Greens', 'Brad Battin', 'Liberal Party', 'Labor Party', 'Gabrielle Williams', 'Kos Samaras'], ['Australia', 'Victoria', 'Melbourne']],
        655 => ['International Court Rejects Argentina Bid to Halt Falklands Oil Drilling', ['Argentina', 'United Kingdom', 'International Tribunal for the Law of the Sea', 'Rockhopper', 'Navitas', 'Javier Milei', 'UK Foreign Secretary Ed Miliband', 'UK Attorney General Ellie Reeves', 'Rockhopper Exploration'], ['Falkland Islands', 'North Malvinas Basin', 'South Atlantic', 'Argentina', 'International Tribunal for the Law of the Sea', 'United Kingdom', 'Israel']],
        662 => ['China insists on reunification after Taiwan election gains', ['China\'s Taiwan Affairs Office', 'Kuomintang', 'China', 'Taiwan\'s Democratic Progressive Party', 'Taiwan President Lai Ching-te', 'KMT Chairwoman Cheng Li-wun', 'Democratic Progressive Party', 'Taiwan\'s Mainland Affairs Council', 'Taiwan\'s Defence Ministry', 'Beijing'], ['Taiwan', 'Taichung', 'Taipei', 'Beijing', 'Kaohsiung University of Science and Technology', 'China']],
        670 => ['Protesters Clash With Police In Tirana As They Demand PM Resignation', ['Protesters', 'Police', 'Edi Rama'], ['Tirana', 'Albania']],
        671 => ['Netanyahu Offers to Step Aside for Eisenkot in Unity Deal', ['Benjamin Netanyahu', 'Gadi Eisenkot', 'Israel\'s president', 'The Democrats', 'Yisrael Beiteinu', 'Likud party', 'Yashar party'], ['Israel', 'Jerusalem', 'Israeli government', 'United States of America']],
        674 => ['More than 100 aftershocks follow magnitude 5.0 earthquake off Los Angeles', ['The Japan Times', 'Los Angeles Fire Department', 'California governor\'s Office of Emergency Services', 'Delta Airlines', 'City Mayor Karen Bass', 'US Geological Survey', 'Caltech research associate Lucy Jones'], ['Los Angeles', 'Manhattan Beach', 'California', 'United States', 'United States of America', 'Los Angeles International Airport', 'Los Angeles area', 'Southern California coast']],
        686 => ['SpaceX denies report that Iran used Starlink to attack US forces', ['Iran', 'U.S. forces', 'SpaceX', 'Elon Musk', 'U.S. Defence Department', 'The Washington Post'], ['Iran', 'United States', 'Israel', 'United States of America']],
        698 => ['Beach Boys co-founder Mike Love dies at 85', ['Mike Love', 'Beach Boys', 'Katie Altman', 'Al Jardine', 'Brian Wilson', 'Janice Hahn', 'Carnie Wilson'], ['Los Angeles', 'Malibu', 'United States', 'Australia', 'United States of America', 'US media outlets', 'California']],
        705 => ['Former Philippine President Rodrigo Duterte pleaded not guilty to three ICC counts of crim', ['Rodrigo Duterte', 'International Criminal Court', 'Sara Duterte', 'Amnesty International'], ['International Criminal Court', 'The Hague', 'ICC courtroom', 'Netherlands', 'Philippines']],
        716 => ['Spain votes in snap election dominated by housing and far-right gains', ['Pedro Sanchez', 'Alberto Núñez Feijóo', 'Santiago Abascal', 'Correos', 'The Hindu: international', 'People\'s Party', 'Vox party', 'Donald Trump'], ['Spain', 'Madrid', 'Canary Islands', 'Matadorna', 'Andalusia']],
        719 => ['Spanish Prime Minister Pedro Sanchez resigns as PSOE leader after election loss to the Peo', ['Pedro Sanchez', 'People\'s Party', 'Vox', 'Alberto Núñez Feijóo', 'Antonia Kerringan', 'Spanish Prime Minister', 'Prime Minister Pedro Sanchez', 'Maricarmen Abascal', 'Beatriz Duro', 'Cristina Gomez', 'Vox party', 'Donald Trump'], ['Spain', 'Madrid', 'Ceuta', 'Washington', 'Ankara', 'Rota', 'Morón', 'PP headquarters', 'PSOE', 'United States of America']],
        726 => ['Thousands of migrants reach Crete in days, overwhelming reception sites', ['Greece\'s migration minister', 'coast guard', 'migrants', 'Greek coast guard', 'migrants from Bangladesh', 'migrants fleeing violence in Sudan'], ['Crete', 'Greece', 'Gavdos', 'Libya', 'Greek island', 'Mediterranean Sea', 'France']],
        730 => ['Zelensky Rejects US Peace Deal Citing War Costs Amid Drone Strikes', ['Al Jazeera', 'Volodymyr Zelenskyy', 'Russian authorities', 'Moscow', 'Kyiv', 'United States', 'Russia', 'Vladimir Putin', 'Donald Trump'], ['Ukraine', 'Russia-Ukraine border', 'United States', 'Libya', 'European borders', 'Russia', 'United States of America']],
        744 => ['The Israeli Cabinet approved the entry of an initial pilot of the US-backed International ', ['Israeli Cabinet', 'Hamas', 'International Stabilization Force', 'Israeli foreign ministry', 'U.S', 'President Donald Trump\'s Board of Peace', 'Donald Trump', 'Board of Peace'], ['Gaza', 'Israel', 'Rafah', 'Palestine', 'United States of America']],
        766 => ['US destroys Iranian sea drone laying mines in Strait of Hormuz', ['Iran', 'Iran-backed Houthi militants', 'US military', 'Financial Times', 'UK Ministry of Defence', 'Suffolk Police', 'Ministry of Defence Police', 'US Air Force'], ['Iran', 'Strait of Hormuz', 'Saudi gas facilities', 'RAF Lakenheath', 'Britain', 'United States of America', 'United Kingdom']],
        768 => ['Estonia closes its border with Russia for six months after a foiled arson attempt on a dro', ['Estonia', 'Russia', 'Moscow', 'Kristen Michal', 'Estonia\'s ERR public broadcaster'], ['Estonia', 'border with Russia', 'Russia', 'Tallinn', 'Narva', 'Estonia-Russia border', 'Switzerland']],
        785 => ['Paris Court of Appeal upheld Nicolas Sarkozy\'s five-year prison sentence for seeking Libya', ['Nicolas Sarkozy', 'Louis Sarkozy', 'Paris appeals court', 'Carla Bruni', 'Carla Bruni-Sarkozy', 'France\'s highest criminal court'], ['Paris', 'France', 'Court of Appeal of Paris', 'Libya']],
        793 => ['6.8-magnitude earthquake shakes several regions of Mexico: no casualties in CDMX', ['Diario de Prairie', 'Servicio Sismológico Nacional', 'Sistema de Alerta Sísmica Mexicano', 'Myriam Urzúa', 'Claudia Sheinbaum'], ['Mexico', 'Chiapas', 'CDMX', 'Tonalá', 'Ciudad de México', 'Oaxaca', 'Veracruz']],
        802 => ['Pakistan deploys 100 troops from the Lahore Corps to Saudi Arabia under the Mecca Joint De', ['NPR World', 'Pakistan\'s military', 'Saudi Arabia', 'Yemen\'s Houthis', 'Yemen\'s Iran-backed Houthi rebels', 'Turkey', 'Yemen\'s Houthi rebels', 'Mohamed Ali al-Houthi', 'Omar al-Bukhaiti'], ['Saudi Arabia', 'Yemen', 'Pakistan', 'Turkey', 'Istanbul', 'Islamabad', 'Riyadh']],
        806 => ['ICE agent drags man out of shop, sprays people trying to intervene', ['man'], ['Lamont', 'California', 'grocery store', 'United States of America']],
        807 => ['Sweden\'s outgoing conservative prime minister Ulf Kristersson secured support from the Cen', ['Ulf Kristersson', 'Magdalena Andersson', 'Elisabeth Thand Ringqvist'], ['Sweden', 'Swedish Parliament']],
        808 => ['New Mexico recaptures pregnant inmate who took control of police vehicle', ['BBC World', 'Rebecca Taylor', 'State police', 'US Marshals Service', 'Department of Corrections'], ['United States of America', 'New Mexico', 'Albuquerque']],
        810 => ['Anthropic is pausing the release of advanced AI models to improve safety', ['Al Jazeera', 'Anthropic', 'Dario Amodei', 'Alex Turner', 'Michael Monaghan', 'Founders 100 ETF', 'US Congress'], ['Anthropic', 'United States']],
        811 => ['Fort Hood Shooter Prepares Final Plea to Avoid Firing Squad Execution', ['Nidal Hasan', 'Anthony Mattivi', 'Donald Trump'], ['Fort Hood', 'United States of America']],
    ];

    /** story id => [from, terms, includes, excludes] of the stories the membership tests use. */
    private const REAL_TERMS = [
        260 => ['2026-11-23', ['azide', 'iowa', 'ammunition', 'middletown', 'stockpile', 'unstable', 'tons', 'army', 'toxic', 'degraded', 'airborne', 'detonation'], ['EPA reports no elevated lead levels', 'initial tests show no contamination', 'Army detonated unstable explosives', 'federal appeals court ruled safeguards adequate'], ['earlier postponements due to contamination fears', 'public safety concerns about toxic dust', 'wider situation of lead dust dispersal', 'locals reacting to the blast']],
        493 => ['2026-11-25', ['shipments', 'blackwell', 'southeast', 'khanna', 'testify', 'alice', 'testimony', 'asia', 'chips', 'shanghai', 'chinese', 'lawmakers'], [], []],
        513 => ['2026-11-25', ['hayya', 'hamas', 'khalil', 'gaza', 'izzeldeen', 'israeli', 'khaled', 'ceasefire', 'education', 'nada', 'israel', 'strike'], [], []],
        560 => ['2026-11-25', ['denny', 'plaque', 'booth', 'alice', 'diner', 'chain', 'huang', 'jensen', 'restaurant', 'jose', 'affair', 'nvidia'], [], []],
        570 => ['2026-11-26', ['hitler', 'zelenskyy', 'zelensky', 'putin', 'friendship', 'strange', 'volodymyr', 'friend', 'kyiv', 'vladimir', 'ukrainian', 'chamberlain'], [], []],
        583 => ['2026-11-26', ['eisenkot', 'unity', 'netanyahu', 'premiership', 'gadi', 'benjamin', 'caretaker', 'rotating', 'deadlock', 'yashar', 'israeli', 'israel'], ['Eisenkot rejected rotating premiership', 'No future talks planned', '120-seat parliament divided', 'Neither bloc secured majority'], ['Trump warns against Iran strike', 'Yashar party election results', 'Likud party internal disputes', 'Yousef Jabareen Bethlehem visit']],
        606 => ['2026-11-26', ['sheinbaum', 'complaint', 'claudia', 'somos', 'formal', 'sinaloa', 'mexican', 'cartel', 'mananera', 'mexico', 'iepac', 'line'], [], []],
        616 => ['2026-11-27', ['countersues', 'openai', 'apple', 'suppliers', 'poaching', 'secrets', 'chatgpt', 'stealing', 'maker', 'coercing', 'trade', 'hardware'], [], []],
        631 => ['2026-11-26', ['sanchez', 'pedro', 'wing', 'spain', 'abroad', 'gamble', 'left', 'defy', 'swing', 'socialists', 'hero', 'lose'], [], []],
        652 => ['2026-11-28', ['wilson', 'victorian', 'jess', 'sworn', '51st', 'premier', 'labor', 'victoria', 'tracker', 'liberal', 'coalition', 'millennial'], [], []],
        671 => ['2026-11-28', ['eisenkot', 'netanyahu', 'gadi', 'unity', 'rival', 'coalition', 'closer', 'losing', 'benjamin', 'power', 'shot', 'wing'], [], []],
        674 => ['2026-11-27', ['aftershocks', 'earthquake', 'magnitude', 'manhattan', 'angeles', 'quake', 'geological', 'beach', 'rattle', 'epicenter', 'usgs', 'preliminary'], [], []],
        686 => ['2026-11-27', ['starlink', 'patently', 'spacex', 'musk', 'elon', 'wapo', 'false', 'iran', 'satellite', 'retraction', 'internet', 'pentagon'], [], []],
        698 => ['2026-11-27', ['mike', 'beach', 'publicist', 'boys', 'altman', 'love', 'frontman', 'sang', 'founder', 'singer', 'katie', 'surfin'], [], []],
        716 => ['2026-11-28', ['spaniards', 'dominated', 'contentious', 'incumbent', 'gains', 'pedro', 'referendum', 'sanchez', 'spain', 'crises', 'election', 'snap'], [], []],
        719 => ['2026-11-26', ['sanchez', 'nunez', 'pedro', 'feijoo', 'franco', 'alberto', 'socialist', 'spanish', 'defeat', 'wing', 'spain', 'psoe'], ['Sanchez will not collect deputy credentials', 'Caretaker committee leads PSOE until May', 'PP and Vox secure 185 seats majority', 'Donald Trump comments on Sanchez defeat'], ['Earlier housing relief bill failure', 'Coalition talks between PP and Vox', 'Social cuts or privatizations threats', 'First far-right government since Franco']],
        726 => ['2026-11-27', ['crete', 'greek', 'gavdos', 'migrants', 'greece', 'boats', 'influx', 'rescued', 'canary', 'rescuers', 'coastguard', 'ashore'], [], []],
        730 => ['2026-11-29', ['mediated', 'zelenskyy', 'volodymyr', 'zelensky', 'peace', 'ukrainian', 'ceasefire', 'russia', 'ukraine', 'ready', 'kyiv', 'accept'], [], []],
        744 => ['2026-11-29', ['deployment', 'gaza', 'cabinet', 'disarm', 'hamas', 'stabilization', 'multinational', 'stabilisation', 'peacekeepers', 'peace', 'disarming', 'israel'], ['Israeli Cabinet approves ISF entry', 'Force aims to disarm Hamas', 'Establish temporary base in Rafah', 'Israel continues working with U.S'], ['Hazem Qassem ceasefire statement', 'Previous Netanyahu withdrawal', 'Kosovo Albania Morocco signing', 'January entry timeline']],
        785 => ['2026-11-30', ['sarkozy', 'nicolas', 'libyan', 'paris', 'conspiracy', 'libya', 'french', 'gadhafi', 'upheld', 'financing', 'appeal', 'gaddafi'], ['€100,000 fine imposed on Sarkozy', 'Five-year ban on public office', 'Abdallah Senoussi judicial leniency deal', 'Appeal to highest criminal court'], ['Carla Bruni upcoming trial next year', 'Brice Hortefeux two-year sentence upheld', 'Claude Guéant sentence reduced to five years', 'Philippe Pétain wartime leader comparison']],
        810 => ['2026-11-30', ['amodei', 'pretraining', 'dario', 'model', 'improve', 'deborah', 'sophia', 'january', 'models', 'safety', 'anthropic', 'until'], [], []],
    ];

    /** In how many live stories production had each of its most common entities. */
    private const ENTITIES_TOP = [
        'united states of america' => 40, 'israel' => 12, 'spain' => 11, 'united states' => 11, 'australia' => 9, 'china' => 9, 'united kingdom' => 9, 'palestine' => 8, 'bangladesh' => 7, 'donald trump' => 7, 'taiwan' => 7, 'ukraine' => 7, 'france' => 6, 'libya' => 6, 'russia' => 6, 'pakistan' => 5, 'yemen' => 5, 'california' => 4, 'iran' => 4, 'italy' => 4, 'mexico' => 4, 'myanmar' => 4, 'al jazeera' => 3, 'alberto nunez feijoo' => 3, 'benjamin netanyahu' => 3, 'democratic progressive party' => 3, 'diario de prairie' => 3, 'gaza' => 3, 'hamas' => 3, 'japan' => 3, 'kuomintang' => 3, 'los angeles' => 3, 'madrid' => 3, 'occupied west bank' => 3, 'pedro sanchez' => 3, 'switzerland' => 3, 'vox party' => 3, 'washington' => 3, 'afghanistan' => 2, 'albania' => 2,
    ];

    private const NOW = '2026-11-30 20:24:21';

    /** All the real scopes (unsaved) and a Scopes counting rarity as production did: entities_top, else over these scopes. */
    private function real(): array
    {
        $scopes = app(Scopes::class);
        $all = collect(self::REAL_SCOPES)->map(fn ($r, $id) => new StoryScope(['story_id' => $id, 'event' => $r[0], 'who' => $r[1], 'where' => $r[2],
            'from_date' => self::REAL_TERMS[$id][0] ?? null, 'terms' => self::REAL_TERMS[$id][1] ?? [], 'includes' => self::REAL_TERMS[$id][2] ?? [],
            'excludes' => self::REAL_TERMS[$id][3] ?? []]));
        $df = [];
        foreach ($all as $scope) {
            foreach ($scopes->entityRows($scope) as $row) {
                $df[$row['norm']] = ($df[$row['norm']] ?? 0) + 1;
            }
        }
        foreach (self::ENTITIES_TOP as $norm => $n) {
            $df[$norm] = max($df[$norm] ?? 0, $n);
        }

        return [$scopes->useFrequency($df), $all, $scopes->indexed($all)];
    }

    /** Real headlines a careful editor puts in the story the scopes proposed (each a "would attach" of 2026-11-30). */
    private const INSIDE = [
        [560, "Denny's Restores Plaque Honoring Nvidia's Jensen Huang After Brief Removal"],
        [698, "Mike Love's cause of death revealed. Beach Boys co-founder was 85"],
        [652, 'Australia’s Labor suffers landslide defeat in Victoria state election'],
        [686, 'SpaceX pushes back on reports that Iran used Starlink to attack US'],
        [726, 'Rescuers save over 1,000 refugees and migrants off Greece’s Crete'],
        [674, 'Los Angeles Earthquake: What to Expect After More Than 100 Aftershocks'],
        [785, 'Carla Bruni shows no emotion alongside husband Nicolas Sarkozy as they arrive in court to discover if he will go back to jail over Colonel Gaddafi cash'],
        [810, "Anthropic CEO Amodei outlines plan to put 'speed limit' on AI improving itself"],
        [260, "EPA chief Zeldin reveals why Iowa explosives detonation couldn't wait until after Thanksgiving"],
    ];

    /** Real headlines the old rules put inside a story they have nothing to do with: [story, headline, the old reasons]. */
    private const NOT_INSIDE = [
        [570, 'Trump Pick for EEOC Was a National Leader of Controversial Far-Right Youth Group', 'names donald trump; country US; inside the dates: 3.5'],
        [616, 'Apple Music Replay 2026 arrives with a look at your entire listening history', 'names apple; place apple: an organisation counted as a place'],
        [671, 'Ro Khanna and the Democrats: Faking It', "names democrats: Israel's The Democrats"],
        [671, 'California elected 48 House Democrats. How the new members want to make their mark', "names democrats: Israel's The Democrats"],
        [606, '63 million under alerts as powerful winds, difficult weather impact last of Thanksgiving travel for some', 'names united states; place united states'],
        [686, 'Iran’s top security official issues stark warning to the US', 'names iran; country Iran: a country counted as a name'],
        [698, "America's love affair with AR-15s to face Supreme Court scrutiny", 'names mike love: a surname that is a word'],
        [606, 'KATSEYE Postpones Mexico City Show Due To Illness', 'names mexico; place mexico city'],
        [570, 'Childish Trump Paintings Spotted at Mar-a-Lago', 'names donald trump; place mar a lago'],
        [719, "Trump Plans New Year's Eve Meeting on Washington Projects: 3 Possible Outcomes", 'names donald trump; place washington'],
        [730, 'Melania Trump Unveils White House Christmas Decorations For 2026', 'names united states, donald trump; place united states'],
    ];

    public function test_real_headlines_that_belong_stay_inside_and_join_their_story(): void
    {
        [$scopes, $all, $live] = $this->real();
        foreach (self::INSIDE as [$id, $h]) {
            $fit = $scopes->fits($all[$id], $h, self::NOW, null, $h);
            $this->assertSame('inside', $fit['verdict'], "{$h}: ".implode('; ', $fit['reasons']));
            $this->assertSame($id, $scopes->best($live, $h, self::NOW, null, [], $h)[0] ?? null, $h);   // as the grouping decides, among all 42
        }
    }

    public function test_real_headlines_that_do_not_belong_are_no_longer_inside(): void
    {
        [$scopes, $all, $live] = $this->real();
        foreach (self::NOT_INSIDE as [$id, $h, $was]) {
            $fit = $scopes->fits($all[$id], $h, self::NOW, null, $h);
            $this->assertNotSame('inside', $fit['verdict'], "{$h} (was {$was}): ".implode('; ', $fit['reasons']));
            $this->assertNull($scopes->best($live, $h, self::NOW, null, [], $h), $h);
        }
        // the example that started it: Donald Trump is in 7 live stories, the United States in 40: neither says which
        $eeoc = $scopes->fits($all[570], self::NOT_INSIDE[0][1], self::NOW, null, self::NOT_INSIDE[0][1]);
        $this->assertSame(0.0, $eeoc['specific']);
        $this->assertSame(0.0, $scopes->rarity('donald trump'));
        // the kinds: Iran in who is the country, Apple in where is no place, "U.S" is the country, Kyiv a place, outlets no name
        $this->assertArrayNotHasKey('iran', $all[686]->prepared()['who']);
        $this->assertContains('Iran', $all[686]->prepared()['countries']);
        $this->assertNotContains('apple', $all[616]->prepared()['places']);
        $this->assertArrayNotHasKey('u s', $all[744]->prepared()['who']);
        $this->assertArrayNotHasKey('kyiv', $all[730]->prepared()['who']);
        $this->assertArrayNotHasKey('al jazeera', $all[730]->prepared()['who']);
        $this->assertNotContains('united states', $all[606]->prepared()['places']);
    }

    public function test_a_roundup_that_names_the_story_only_in_its_summary_stays_out(): void
    {
        [$scopes, $all] = $this->real();
        // real (#385): its feed summary listed the day's news, Mike Love's death among it
        $title = 'Iran confirms troops positioned on islands, southern coast and more top headlines';
        $fit = $scopes->fits($all[698], $title.'. Mike Love, co-founder of the Beach Boys, dies at 85.', self::NOW, null, $title);
        $this->assertGreaterThanOrEqual(2.0, $fit['specific']);
        $this->assertNotSame('inside', $fit['verdict']);
        $this->assertStringContainsString('none in the title', implode('; ', $fit['reasons']));
    }

    public function test_a_headline_inside_two_stories_alike_joins_neither(): void
    {
        [$scopes, $all, $live] = $this->real();
        $h = 'Hamas urges real ceasefire in Gaza and repeats commitment to disarm, and other Mideast news';
        $this->assertSame('inside', $scopes->fits($all[513], $h, self::NOW, null, $h)['verdict']);   // Hamas and Gaza, both in 3 stories
        $this->assertSame('inside', $scopes->fits($all[744], $h, self::NOW, null, $h)['verdict']);
        $this->assertNull($scopes->best($live, $h, self::NOW, null, [], $h));                      // which one is the merge's question
    }

    public function test_real_clusters_are_situations_not_chains(): void
    {
        foreach (self::REAL_SCOPES as $id => [$event, $who, $where]) {
            Story::forceCreate(['id' => $id, 'title' => $event, 'first_seen_at' => now()->subHours(6), 'last_seen_at' => now()->subHour(), 'confirmed_at' => now(),
                'importance' => 5, 'status' => 'steady', 'sources' => 2, 'countries' => []]);
            app(Scopes::class)->entities(StoryScope::create(['story_id' => $id, 'event' => $event, 'who' => $who, 'where' => $where, 'by' => 'code', 'built_at' => now()]), []);
        }

        $clusters = app(StoryGraph::class)->clusters(true);

        // before: one cluster of 26 (Ukraine · Russia · Palestine), one of 10 (Spain's election with Jensen Huang and a
        // Hormuz drone, through "Washington"), and pairs joined by one country (Albania, Canada, Peru, India…)
        $sets = array_map(fn ($c) => collect($c['stories'])->pluck('id')->sort()->values()->all(), $clusters);
        $this->assertEqualsCanonicalizing([[631, 716, 719], [453, 686], [493, 560], [513, 744], [570, 730], [583, 671]], $sets);
        $this->assertStringContainsString('Pedro Sanchez', $clusters[0]['label']);   // Spain's election, the largest
    }
}
