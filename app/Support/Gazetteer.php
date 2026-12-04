<?php

namespace App\Support;

/**
 * Countries in text: "Ukrainian drones hit a refinery in Perm" → Ukraine, Russia.
 *
 * Keys are the names used by the world map (world-atlas countries-110m), so the front end can
 * colour them directly. Each country lists the words that point to it: its names, demonyms,
 * capitals and well-known places. Matching is case-sensitive on whole words (headlines
 * capitalise names, which keeps "chad" and "turkey" the bird out).
 */
class Gazetteer
{
    /** map name => [iso2, words…] */
    public const COUNTRIES = [
        'Afghanistan' => ['AF', 'Afghan', 'Afghans', 'Kabul', 'Taliban'], 'Albania' => ['AL', 'Albanian', 'Tirana'], 'Algeria' => ['DZ', 'Algerian', 'Algiers'],
        'Angola' => ['AO', 'Angolan', 'Luanda'], 'Argentina' => ['AR', 'Argentine', 'Argentinian', 'Buenos Aires', 'Milei'], 'Armenia' => ['AM', 'Armenian', 'Yerevan'],
        'Australia' => ['AU', 'Australian', 'Aussie', 'Aussies', 'Canberra', 'Sydney', 'Melbourne', 'Brisbane', 'Perth, Australia'], 'Austria' => ['AT', 'Austrian', 'Vienna'],
        'Azerbaijan' => ['AZ', 'Azerbaijani', 'Baku'], 'Bahamas' => ['BS', 'Bahamian', 'Nassau'], 'Bangladesh' => ['BD', 'Bangladeshi', 'Dhaka', 'Awami League'],
        'Belarus' => ['BY', 'Belarusian', 'Minsk', 'Lukashenko'], 'Belgium' => ['BE', 'Belgian', 'Brussels'], 'Belize' => ['BZ', 'Belizean'], 'Benin' => ['BJ', 'Beninese'],
        'Bhutan' => ['BT', 'Bhutanese', 'Thimphu'], 'Bolivia' => ['BO', 'Bolivian', 'La Paz'], 'Bosnia and Herz.' => ['BA', 'Bosnia', 'Bosnian', 'Sarajevo'],
        'Botswana' => ['BW'], 'Brazil' => ['BR', 'Brazilian', 'Brasília', 'Brasilia', 'São Paulo', 'Sao Paulo', 'Rio de Janeiro', 'Lula', 'Bolsonaro', 'Manaus'],
        'Brunei' => ['BN'], 'Bulgaria' => ['BG', 'Bulgarian', 'Sofia'], 'Burkina Faso' => ['BF', 'Burkinabe'], 'Burundi' => ['BI', 'Burundian'],
        'Cambodia' => ['KH', 'Cambodian', 'Phnom Penh'], 'Cameroon' => ['CM', 'Cameroonian'], 'Canada' => ['CA', 'Canadian', 'Canadians', 'Ottawa', 'Toronto', 'Vancouver', 'Montreal', 'Whistler', 'Quebec', 'Alberta', 'Ontario', 'British Columbia', 'Carney'],
        'Central African Rep.' => ['CF', 'Central African Republic'], 'Chad' => ['TD', 'Chadian', "N'Djamena"], 'Chile' => ['CL', 'Chilean', 'Santiago', 'Pucón', 'Pucon'],
        'China' => ['CN', 'Chinese', 'Beijing', 'Shanghai', 'Chongqing', 'Shenzhen', 'Hong Kong', 'Xi Jinping', 'Wuhan', 'Guangzhou', 'Xinjiang', 'Tibet'],
        'Colombia' => ['CO', 'Colombian', 'Bogotá', 'Bogota', 'Medellín', 'Medellin', 'Cali', 'Cúcuta', 'Cucuta', 'Petro'], 'Congo' => ['CG', 'Republic of the Congo', 'Brazzaville'],
        'Costa Rica' => ['CR', 'Costa Rican', 'San José'], 'Croatia' => ['HR', 'Croatian', 'Zagreb'], 'Cuba' => ['CU', 'Cuban', 'Havana'], 'Cyprus' => ['CY', 'Cypriot', 'Nicosia'],
        'Czechia' => ['CZ', 'Czech', 'Czech Republic', 'Prague'], "Côte d'Ivoire" => ['CI', 'Ivory Coast', 'Ivorian', 'Abidjan'],
        'Dem. Rep. Congo' => ['CD', 'DR Congo', 'DRC', 'Democratic Republic of the Congo', 'Congolese', 'Kinshasa', 'Goma', 'M23'],
        'Denmark' => ['DK', 'Danish', 'Copenhagen'], 'Djibouti' => ['DJ'], 'Dominican Rep.' => ['DO', 'Dominican Republic', 'Santo Domingo'],
        'Ecuador' => ['EC', 'Ecuadorian', 'Quito', 'Guayaquil'], 'Egypt' => ['EG', 'Egyptian', 'Cairo', 'Sinai'], 'El Salvador' => ['SV', 'Salvadoran', 'Bukele'],
        'Eq. Guinea' => ['GQ', 'Equatorial Guinea'], 'Eritrea' => ['ER', 'Eritrean'], 'Estonia' => ['EE', 'Estonian', 'Tallinn'], 'Ethiopia' => ['ET', 'Ethiopian', 'Addis Ababa', 'Tigray'],
        'Fiji' => ['FJ', 'Fijian'], 'Finland' => ['FI', 'Finnish', 'Helsinki'], 'France' => ['FR', 'French', 'Paris', 'Macron', 'Marseille', 'Lyon', 'Chamonix', 'Élysée'],
        'Gabon' => ['GA', 'Gabonese'], 'Gambia' => ['GM', 'The Gambia', 'Gambian'], 'Georgia' => ['GE', 'Tbilisi'],
        'Germany' => ['DE', 'German', 'Germans', 'Berlin', 'Munich', 'Hamburg', 'Frankfurt', 'Bundestag', 'Merz'], 'Ghana' => ['GH', 'Ghanaian', 'Accra'],
        'Greece' => ['GR', 'Greek', 'Athens'], 'Greenland' => ['GL', 'Nuuk'], 'Guatemala' => ['GT', 'Guatemalan'], 'Guinea' => ['GN', 'Conakry'], 'Guinea-Bissau' => ['GW'],
        'Guyana' => ['GY', 'Guyanese'], 'Haiti' => ['HT', 'Haitian', 'Port-au-Prince'], 'Honduras' => ['HN', 'Honduran', 'Tegucigalpa'], 'Hungary' => ['HU', 'Hungarian', 'Budapest', 'Orbán', 'Orban'],
        'Iceland' => ['IS', 'Icelandic', 'Reykjavik'], 'India' => ['IN', 'Indian', 'New Delhi', 'Delhi', 'Mumbai', 'Bengaluru', 'Kolkata', 'Kashmir', 'Modi'],
        'Indonesia' => ['ID', 'Indonesian', 'Jakarta', 'Bali'], 'Iran' => ['IR', 'Iranian', 'Iranians', 'Tehran', 'Khamenei', 'IRGC'], 'Iraq' => ['IQ', 'Iraqi', 'Baghdad', 'Kurdistan'],
        'Ireland' => ['IE', 'Irish', 'Dublin'], 'Israel' => ['IL', 'Israeli', 'Israelis', 'Jerusalem', 'Tel Aviv', 'Netanyahu', 'IDF'],
        'Italy' => ['IT', 'Italian', 'Rome', 'Milan', 'Naples', 'Meloni', 'Vatican', 'Pope'], 'Jamaica' => ['JM', 'Jamaican', 'Kingston'],
        'Japan' => ['JP', 'Japanese', 'Tokyo', 'Osaka', 'Kyoto', 'Hokkaido'], 'Jordan' => ['JO', 'Jordanian', 'Amman'], 'Kazakhstan' => ['KZ', 'Kazakh', 'Astana', 'Almaty'],
        'Kenya' => ['KE', 'Kenyan', 'Nairobi'], 'Kosovo' => ['XK', 'Kosovar', 'Pristina'], 'Kuwait' => ['KW', 'Kuwaiti'], 'Kyrgyzstan' => ['KG', 'Kyrgyz', 'Bishkek'],
        'Laos' => ['LA', 'Laotian', 'Vientiane'], 'Latvia' => ['LV', 'Latvian', 'Riga'], 'Lebanon' => ['LB', 'Lebanese', 'Beirut', 'Hezbollah'], 'Lesotho' => ['LS'],
        'Liberia' => ['LR', 'Liberian', 'Monrovia'], 'Libya' => ['LY', 'Libyan', 'Tripoli', 'Benghazi'], 'Lithuania' => ['LT', 'Lithuanian', 'Vilnius'], 'Luxembourg' => ['LU'],
        'Macedonia' => ['MK', 'North Macedonia', 'Skopje'], 'Madagascar' => ['MG', 'Malagasy'], 'Malawi' => ['MW'], 'Malaysia' => ['MY', 'Malaysian', 'Kuala Lumpur', 'Anwar'],
        'Mali' => ['ML', 'Malian', 'Bamako'], 'Mauritania' => ['MR', 'Mauritanian'],
        'Mexico' => ['MX', 'Mexican', 'Mexicans', 'México', 'Mexico City', 'CDMX', 'Yucatán', 'Yucatan', 'Mérida', 'Merida', 'Quintana Roo', 'Cancún', 'Cancun',
            'Tulum', 'Oaxaca', 'Jalisco', 'Guadalajara', 'Monterrey', 'Sinaloa', 'Chiapas', 'Campeche', 'Sheinbaum', 'Pemex', 'Morena'],
        'Moldova' => ['MD', 'Moldovan', 'Chisinau'], 'Mongolia' => ['MN', 'Mongolian', 'Ulaanbaatar'], 'Montenegro' => ['ME'], 'Morocco' => ['MA', 'Moroccan', 'Rabat', 'Marrakesh', 'Marrakech', 'Casablanca'],
        'Mozambique' => ['MZ', 'Mozambican', 'Maputo'], 'Myanmar' => ['MM', 'Burma', 'Burmese', 'Rohingya', 'Yangon', 'Naypyidaw'], 'Namibia' => ['NA', 'Namibian'],
        'Nepal' => ['NP', 'Nepali', 'Nepalese', 'Kathmandu'], 'Netherlands' => ['NL', 'Dutch', 'Amsterdam', 'The Hague', 'Rotterdam'], 'New Caledonia' => ['NC'],
        'New Zealand' => ['NZ', 'Wellington', 'Auckland'], 'Nicaragua' => ['NI', 'Nicaraguan', 'Managua', 'Ortega'], 'Niger' => ['NE', 'Niamey'],
        'Nigeria' => ['NG', 'Nigerian', 'Lagos', 'Abuja'], 'North Korea' => ['KP', 'North Korean', 'Pyongyang', 'Kim Jong Un'], 'Norway' => ['NO', 'Norwegian', 'Oslo'],
        'Oman' => ['OM', 'Omani', 'Muscat'], 'Pakistan' => ['PK', 'Pakistani', 'Islamabad', 'Karachi', 'Lahore'], 'Palestine' => ['PS', 'Palestinian', 'Palestinians', 'Gaza', 'West Bank', 'Hamas', 'Ramallah'],
        'Panama' => ['PA', 'Panamanian'], 'Papua New Guinea' => ['PG'], 'Paraguay' => ['PY', 'Paraguayan', 'Asunción'], 'Peru' => ['PE', 'Peruvian', 'Lima'],
        'Philippines' => ['PH', 'Philippine', 'Filipino', 'Filipinos', 'Manila', 'Marcos'], 'Poland' => ['PL', 'Polish', 'Warsaw'], 'Portugal' => ['PT', 'Portuguese', 'Lisbon', 'Porto'],
        'Puerto Rico' => ['PR', 'Puerto Rican', 'San Juan'], 'Qatar' => ['QA', 'Qatari', 'Doha'], 'Romania' => ['RO', 'Romanian', 'Bucharest'],
        'Russia' => ['RU', 'Russian', 'Russians', 'Moscow', 'Kremlin', 'Putin', 'St Petersburg', 'Saint Petersburg', 'Siberia', 'Chechnya'], 'Rwanda' => ['RW', 'Rwandan', 'Kigali'],
        'S. Sudan' => ['SS', 'South Sudan', 'South Sudanese', 'Juba'], 'Saudi Arabia' => ['SA', 'Saudi', 'Saudis', 'Riyadh', 'Jeddah', 'Mecca'], 'Senegal' => ['SN', 'Senegalese', 'Dakar'],
        'Serbia' => ['RS', 'Serbian', 'Belgrade'], 'Sierra Leone' => ['SL'], 'Slovakia' => ['SK', 'Slovak', 'Bratislava'], 'Slovenia' => ['SI', 'Slovenian', 'Ljubljana'],
        'Somalia' => ['SO', 'Somali', 'Mogadishu', 'al-Shabaab'], 'South Africa' => ['ZA', 'South African', 'Johannesburg', 'Cape Town', 'Pretoria'],
        'South Korea' => ['KR', 'South Korean', 'Seoul', 'Busan'], 'Spain' => ['ES', 'Madrid', 'Barcelona', 'Catalonia', 'Sánchez'], 'Sri Lanka' => ['LK', 'Sri Lankan', 'Colombo'],
        'Sudan' => ['SD', 'Sudanese', 'Khartoum', 'Darfur', 'El Fasher', 'RSF'], 'Suriname' => ['SR'], 'Sweden' => ['SE', 'Swedish', 'Stockholm'],
        'Switzerland' => ['CH', 'Swiss', 'Geneva', 'Zurich', 'Bern', 'Davos'], 'Syria' => ['SY', 'Syrian', 'Syrians', 'Damascus', 'Aleppo'],
        'Taiwan' => ['TW', 'Taiwanese', 'Taipei'], 'Tajikistan' => ['TJ', 'Tajik'], 'Tanzania' => ['TZ', 'Tanzanian', 'Dar es Salaam', 'Zanzibar'],
        'Thailand' => ['TH', 'Thai', 'Bangkok', 'Phuket'], 'Timor-Leste' => ['TL', 'East Timor'], 'Togo' => ['TG'], 'Trinidad and Tobago' => ['TT'],
        'Tunisia' => ['TN', 'Tunisian', 'Tunis'], 'Turkey' => ['TR', 'Türkiye', 'Turkish', 'Ankara', 'Istanbul', 'Erdogan', 'Erdoğan', 'Antalya'],
        'Turkmenistan' => ['TM'], 'Uganda' => ['UG', 'Ugandan', 'Kampala'], 'Ukraine' => ['UA', 'Ukrainian', 'Ukrainians', 'Kyiv', 'Kiev', 'Kharkiv', 'Odesa', 'Zaporizhzhia', 'Donbas', 'Donetsk', 'Zelensky', 'Zelenskyy', 'Crimea'],
        'United Arab Emirates' => ['AE', 'UAE', 'Emirati', 'Dubai', 'Abu Dhabi', 'Ras Al Khaimah'],
        'United Kingdom' => ['GB', 'UK', 'U.K.', 'Britain', 'British', 'England', 'English', 'Scotland', 'Scottish', 'Wales', 'Welsh', 'Northern Ireland', 'London', 'Manchester',
            'Birmingham', 'Edinburgh', 'Glasgow', 'Downing Street', 'Westminster', 'Starmer'],
        'United States of America' => ['US', 'US', 'U.S.', 'USA', 'United States', 'America', 'Americans', 'Washington', 'White House', 'Pentagon', 'Congress', 'Senate', 'Trump',
            'Alabama', 'Alaska', 'Arizona', 'Arkansas', 'California', 'Colorado', 'Connecticut', 'Delaware', 'Florida', 'Hawaii', 'Idaho', 'Illinois', 'Indiana', 'Iowa',
            'Kansas', 'Kentucky', 'Louisiana', 'Maine', 'Maryland', 'Massachusetts', 'Michigan', 'Minnesota', 'Mississippi', 'Missouri', 'Montana', 'Nebraska', 'Nevada',
            'New Hampshire', 'New Jersey', 'New Mexico', 'New York', 'North Carolina', 'North Dakota', 'Ohio', 'Oklahoma', 'Oregon', 'Pennsylvania', 'Rhode Island',
            'South Carolina', 'South Dakota', 'Tennessee', 'Texas', 'Utah', 'Vermont', 'Virginia', 'Wisconsin', 'Wyoming', 'Los Angeles', 'Chicago', 'Seattle', 'Denver',
            'Austin', 'Phoenix', 'San Francisco', 'Philadelphia', 'Dallas', 'Houston', 'Miami', 'Boston', 'Atlanta', 'Las Vegas', 'NYC', 'FBI', 'ICE'],
        'Uruguay' => ['UY', 'Uruguayan', 'Montevideo'], 'Uzbekistan' => ['UZ', 'Uzbek', 'Tashkent'], 'Vanuatu' => ['VU'],
        'Venezuela' => ['VE', 'Venezuelan', 'Venezuelans', 'Caracas', 'Maduro'], 'Vietnam' => ['VN', 'Vietnamese', 'Hanoi', 'Ho Chi Minh City', 'Da Nang'],
        'W. Sahara' => ['EH', 'Western Sahara'], 'Yemen' => ['YE', 'Yemeni', 'Sanaa', "Sana'a", 'Aden', 'Houthi', 'Houthis'], 'Zambia' => ['ZM', 'Zambian', 'Lusaka'],
        'Zimbabwe' => ['ZW', 'Zimbabwean', 'Harare'], 'eSwatini' => ['SZ', 'Eswatini', 'Swaziland'],
        // too small for the 1:110m map (listed, not drawn)
        'Singapore' => ['SG', 'Singaporean'], 'Bahrain' => ['BH', 'Bahraini', 'Manama'], 'Malta' => ['MT', 'Maltese', 'Valletta'], 'Monaco' => ['MC'],
    ];

    private static ?string $regex = null;

    private static array $lookup = [];

    /** Country map-names mentioned in the text, most mentioned first. */
    public static function countries(string $text): array
    {
        if (self::$regex === null) {
            $words = [];
            foreach (self::COUNTRIES as $name => $list) {
                foreach ([$name, ...array_slice($list, 1)] as $w) {
                    $words[$w] = $name;
                }
            }
            uksort($words, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));   // longest first: "South Sudan" before "Sudan"
            self::$lookup = $words;
            self::$regex = '/(?<![\p{L}\p{N}])(?<!Latin |South |Central |North )('.implode('|', array_map(fn ($w) => preg_quote($w, '/'), array_keys($words))).')(?![\p{L}\p{N}])/u';
        }
        if (! preg_match_all(self::$regex, $text, $m)) {
            return [];
        }
        $n = [];
        foreach ($m[1] as $w) {
            $c = self::$lookup[$w];
            $n[$c] = ($n[$c] ?? 0) + 1;
        }
        arsort($n);

        return array_keys($n);
    }

    /**
     * Words of COUNTRIES that point to a country but are not places: people, parties, armed groups, institutions.
     * "Iran" or "Kyiv" in a story's `who` is a place put in the wrong list; "Netanyahu" or "Hamas" is not.
     */
    public const NOT_PLACES = ['taliban', 'milei', 'awami league', 'lukashenko', 'lula', 'bolsonaro', 'carney', 'xi jinping', 'petro', 'm23', 'rsf',
        'bukele', 'macron', 'elysee', 'bundestag', 'merz', 'orban', 'modi', 'khamenei', 'irgc', 'netanyahu', 'idf', 'meloni', 'vatican', 'pope', 'anwar',
        'sheinbaum', 'pemex', 'morena', 'rohingya', 'ortega', 'kim jong un', 'hamas', 'marcos', 'kremlin', 'putin', 'sanchez', 'al shabaab', 'erdogan',
        'zelensky', 'zelenskyy', 'downing street', 'westminster', 'starmer', 'white house', 'pentagon', 'congress', 'senate', 'trump', 'maduro',
        'houthi', 'houthis', 'hezbollah'];

    private static array $whole = [];

    /**
     * The country a name IS (the whole name, not a word in it): "Iran", "U.S", "United States", "Kyiv" (Ukraine), "Los
     * Angeles" (USA); null for anything else, and for the people and bodies of NOT_PLACES. Compared folded.
     */
    public static function place(string $name): ?string
    {
        if (! self::$whole) {
            foreach (self::COUNTRIES as $country => $list) {
                foreach ([$country, ...array_slice($list, 1)] as $w) {
                    self::$whole[self::fold($w)] ??= $country;
                }
                self::$whole[self::fold($country)] = $country;   // a map name always means its own country
            }
            foreach (self::NOT_PLACES as $w) {
                unset(self::$whole[$w]);
            }
        }

        return self::$whole[self::fold($name)] ?? null;
    }

    /**
     * The country when the name is one of the country's OWN names ("Iran", "US", "U.S", "United States", "America",
     * "Britain"), not a city or region in it ("Madrid", "California" → null): a country says little about which story a
     * headline belongs to, a city says much more.
     */
    public static function country(string $name): ?string
    {
        if (! ($c = self::place($name))) {
            return null;
        }
        $f = self::fold($name);
        $m = self::fold($c);
        $iso = self::fold(self::COUNTRIES[$c][0] ?? '');

        return $f === $m || $f === $iso || str_contains(" {$m} ", " {$f} ")
            || in_array($f, ['usa', 'u s', 'u k', 'uae', 'drc', 'dr congo', 'britain', 'great britain', 'burma', 'turkiye', 'czech republic', 'ivory coast', 'south sudan'], true)
            ? $c : null;
    }

    private static function fold(string $s): string
    {
        return trim(preg_replace(['/[^a-z0-9]+/', '/^the /'], [' ', ''], strtolower(\Illuminate\Support\Str::ascii($s))));
    }

    public static function byIso(string $iso2): ?string
    {
        foreach (self::COUNTRIES as $name => [$iso]) {
            if ($iso === strtoupper($iso2)) {
                return $name;
            }
        }

        return null;
    }
}
