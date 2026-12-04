<?php

namespace Database\Seeders;

use App\Models\Narration;
use App\Models\Story;
use App\Models\Summary;
use Illuminate\Database\Seeder;

/**
 * The Good News: made-up stories that celebrate, with no restraint at all, the success of Open Newsroom. For a demo,
 * for screenshots, or to see the pages full before the first feeds come in:
 *
 *   php artisan db:seed --class=ParodySeeder
 *
 * Every story is invented and marked model 'parody'; `php artisan db:seed --class=ParodySeeder` again replaces them.
 * The studio's own version is App\Support\ParodyEdition (/shows/demo/play-parody).
 */
class ParodySeeder extends Seeder
{
    public function run(): void
    {
        Story::where('model', 'parody')->delete();
        Summary::where('model', 'parody')->delete();
        Narration::where('model', 'parody')->delete();

        $now = now();
        $stories = [
            // title, status, outlets, importance, countries, places, what is known, hours ago, field reporter following it
            ['Open source project makes waves; surfers report best swell in years', 'breaking', 41, 9.8, ['Australia', 'United States of America', 'Portugal', 'South Africa'], ['Bondi', 'Nazaré'],
                ['Surfers on four continents report the best swell in years.', 'Oceanographers trace it to a single open source repository.', 'The buoys are described as thrilled.'], 0.5, 'jag'],
            ['Breaking: nothing broken', 'breaking', 33, 9.1, ['Mexico'], ['Mérida'],
                ['Engineers checked everything twice.', 'Nothing is broken.', 'Reporters will keep watching it break no further.'], 0.8, null],
            ['Forecast: 100% chance of pull requests, scattered stars by evening', 'developing', 27, 8.4, ['United Kingdom', 'Japan', 'Canada'], ['London', 'Tokyo'],
                ['A high-pressure system of contributors has settled over the region.', 'Umbrellas are not needed; keyboards are.'], 1.5, null],
            ['Merge conflict ends peacefully; both sides agree to rebase', 'developing', 24, 8.0, ['Switzerland'], ['Geneva'],
                ['Talks lasted one coffee.', 'Both sides agreed to rebase and squash their differences.'], 2, 'leona'],
            ['Tabs and spaces agree a lasting ceasefire', 'developing', 22, 7.6, ['Switzerland', 'France'], ['Geneva'],
                ['The agreement is indented consistently throughout.', 'Observers call it "well formatted".'], 3, null],
            ['Markets: forks outperform spoons as stars rise sharply', 'developing', 19, 7.2, ['United States of America', 'Japan'], ['New York', 'Tokyo'],
                ['Bitcoin is up on the news.', 'Forks are up 38 percent; spoons are flat.', 'Stars are up four hundred percent.'], 1, null],
            ['Long inquiry finds newsroom "just good"', 'developing', 15, 6.5, ['United Kingdom'], ['London'],
                ['The inquiry took a very long time.', 'Its finding fits on one line: it is just good.'], 5, 'sol'],
            ['Missing link found in the README', 'developing', 14, 6.1, ['Spain'], ['Doñana'],
                ['It was on line one the whole time.', 'An Iberian lynx found it.'], 4, 'missy'],
            ['Flamingos stand on one leg in solidarity, then the other out of joy', 'developing', 12, 5.8, ['Mexico'], ['Celestún', 'Yucatán'],
                ['Thousands of flamingos on the Yucatán coast.', 'Both legs were used, at different times.'], 6, 'flora'],
            ['Uptime so high the possum woke up', 'developing', 11, 5.5, ['Australia'], ['Sydney'],
                ['No outages were reported.', 'A possum stopped playing dead to check.'], 2.5, null],
            ['Readers report the earth moved; instruments agree it was the news', 'developing', 10, 5.2, ['Japan', 'Chile'], ['Tokyo'],
                ['Seismometers recorded nothing but delight.', 'No damage, except to expectations.'], 7, null],
            ['Senate passes it unanimously after one-sentence debate', 'developing', 9, 4.9, ['United States of America'], ['Washington'],
                ['The debate was one sentence long.', 'It is the shortest on record.'], 8, null],
            ['Self-hosting declared "very much at home" by scientists', 'developing', 8, 4.6, ['South Africa'], ['Cape Town'],
                ['The study ran on the researchers\' own machines.', 'They report feeling at home.'], 9, 'boris'],
            ['Snowballing adoption reported in the mountains', 'developing', 7, 4.2, ['Switzerland', 'Canada'], ['Zermatt', 'Whistler'],
                ['No snow to speak of.', 'Adoption is snowballing anyway.'], 10, 'marmie'],
            ['Dark mode declared a human right', 'developing', 6, 3.9, ['Kenya'], ['Nairobi'],
                ['The declaration was signed after sunset.', 'Screens across the region dimmed in celebration.'], 11, null],
        ];
        foreach ($stories as [$title, $status, $outlets, $importance, $countries, $places, $known, $ago, $reporter]) {
            $at = $now->copy()->subMinutes((int) ($ago * 60));
            Story::create(['title' => $title, 'status' => $status, 'sources' => $outlets, 'echo' => $outlets * 3, 'echo_recent' => $outlets,
                'importance' => $importance, 'countries' => $countries, 'places' => $places, 'known' => $known, 'model' => 'parody',
                'first_seen_at' => $at->copy()->subHours(2), 'last_seen_at' => $at, 'written_at' => $at, 'confirmed_at' => $at->copy()->subHour(),
                'mood' => 'excited', 'reporter' => $reporter, 'followed_since' => $reporter ? $at->copy()->subDays(2) : null]
                // a followed story has been on air: its reporter's updates, edition after edition (the cast page's Field table)
                + ($reporter ? ['last_aired_at' => $at, 'aired' => collect(['morning', 'evening', 'morning', 'evening'])->take(2 + (int) $ago % 3)
                    ->map(fn ($e, $i) => ['broadcast' => null, 'edition' => $e, 'at' => $at->copy()->subHours(12 * $i)->toIso8601String(), 'speaker' => "field:$reporter", 'text' => $known[0]])->all()] : []));
        }

        Summary::create(['kind' => 'situation', 'model' => 'parody', 'input_hash' => 'parody', 'seconds' => 1,
            'content' => "- An open source project made waves; surfers report the best swell in years.\n- Nothing broke. Engineers checked twice.\n- Forks outperform spoons; stars are up sharply.\n- A merge conflict ended peacefully. Both sides rebased.",
            'meta' => ['quiet' => false, 'findings' => [], 'headline_count' => 412]]);
        Narration::updateOrCreate(['slide' => 'situation'], ['model' => 'parody', 'facts_hash' => 'parody',
            'text' => 'Honestly? The best hour I can remember. Waves, peace, and not one thing broken. I checked twice.']);
    }
}
