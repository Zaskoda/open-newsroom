<?php

namespace App\Support;

use App\Models\FactCard;
use App\Models\Story;
use Illuminate\Support\Collection;

/**
 * Followed stories (docs/fable/REPORTING.md, section 1). Once a story has been on the Broadcast it is followed: one
 * field reporter tells every later update, written against what the audience was already told (`aired`).
 *
 *   update        new facts since it was last on air → its field reporter, at the end of the segment the story
 *                 belongs to (ProduceBroadcast::deskFor; there is no separate Following segment since 2026-12-01)
 *   no update     the anchor lists it near the end ("still following… no new updates") for two editions,
 *                 then it goes quiet; it comes back, with the same reporter, when there is news
 *
 * A reporter is chosen once and kept: by region (an animal native to where the story is), then temperament (a trial to
 * the slow-burn reporter), then whoever has been on the bench longest. Nobody carries two live stories if a free
 * reporter exists.
 */
class Following
{
    /** Editions a story with no news is still listed by the anchor before it goes quiet. */
    public const QUIET_AFTER = 2;

    /** Regions (Fable's CAST-DATA.json) as words that appear in a story's places and countries. */
    private const REGIONS = [
        'yucatan' => '/yucat|m[ée]rida|campeche|quintana roo|canc[úu]n|oaxaca|chiapas|tabasco|southern mexico/iu',
        'pacific-mexico' => '/nayarit|jalisco|puerto vallarta|guerrero|sinaloa|sonora|baja/iu',
        'pacific-coast' => '/california|los angeles|san francisco|seattle|washington state|oregon|portland|pacific northwest/iu',
        'ski-towns' => '/colorado|denver|boulder|utah|wyoming|montana|idaho|whistler|british columbia|alberta|rockies|breckenridge/iu',
        'southwest' => '/arizona|phoenix|new mexico|nevada|las vegas/iu',
        'texas' => '/texas|austin|dallas|houston|san antonio/iu',
        'northeast' => '/new york|philadelphia|pennsylvania|new jersey|boston|massachusetts|washington,? d\.?c|maryland|connecticut/iu',
        'andes-amazon' => '/colombia|medell|bogot|peru|brazil|manaus|amazon|chile|argentin|uruguay|montevideo|venezuela|ecuador|bolivia|paraguay/iu',
        'north-europe' => '/united kingdom|britain|england|london|germany|berlin|czech|prague|norway|oslo|sweden|stockholm|finland|denmark|netherlands|france|paris|switzerland|alps|poland|ukraine|russia|baltic/iu',
        'iberia-north-africa' => '/spain|madrid|portugal|lisbon|morocco|marrakesh|algeria|tunisia|libya|egypt|cairo/iu',
        'southern-africa' => '/south africa|cape town|zimbabwe|mozambique|namibia|botswana|zambia|congo|kenya|nigeria|ethiopia|sudan|africa/iu',
        'east-asia' => '/china|japan|tokyo|korea|taiwan|thailand|bangkok|vietnam|malaysia|kuala lumpur|indonesia|philippines|myanmar|bangladesh|india|singapore|bhutan|nepal|pakistan/iu',
    ];

    /** Temperaments (Fable's) and the stories they suit. */
    private const TEMPERAMENT = [
        'breaking' => '/breaking|explosion|blast|attack|strike|crash|shooting|hostage|rescue/iu',
        'coasts and wetlands' => '/coast|wetland|mangrove|beach|flood|hurricane|storm surge/iu',
        'nosy' => '/scandal|leak|secret|revealed|probe/iu',
        'calm water' => '/lagoon|river|lake|water supply|drought/iu',
        'scoops' => '/exclusive|first|announc/iu',
        'adaptable' => '/city|migrant|border|wildfire/iu',
        'water' => '/port|ship|tanker|harbou?r|canal|strait/iu',
        'the sea' => '/sea\b|ocean|navy|warship|fishing|whale/iu',
        'mountains and snow' => '/snow|avalanche|mountain|ski|glacier/iu',
        'difficult ground' => '/landslide|earthquake|quake|terrain|mine\b|mining/iu',
        'remote' => '/arctic|remote|missing|search/iu',
        'the plains' => '/farm|crop|cattle|grain|land|energy|pipeline|oil/iu',
        'overnight' => '/overnight|night|dawn/iu',
        'the city' => '/police|subway|housing|mayor|crime/iu',
        'digging' => '/fraud|corrupt|investigat|launder|bribe|smuggl|cartel/iu',
        'slow burn' => '/trial|court|jury|verdict|inquiry|lawsuit|appeal|sentenc|extradit/iu',
        'accountability' => '/minister|government|parliament|resign|sanction|impeach|accountab/iu',
        'the missing link' => '/diplomat|talks|treaty|negotiat|summit|alliance/iu',
        'power' => '/president|election|leader|prime minister|coup|party/iu',
        'long memory' => '/war|conflict|genocide|occupation|ceasefire|years/iu',
    ];

    /** A story's kind → the temperament it calls for (a stronger signal than words). */
    private const KIND = ['conflict' => 'long memory', 'disaster' => 'breaking', 'crime' => 'digging', 'politics' => 'accountability',
        'economy' => 'the plains', 'climate' => 'coasts and wetlands', 'health' => 'the missing link', 'society' => 'the city', 'local' => 'nosy'];

    /** Has the story been on the Broadcast before (so it is followed)? */
    public static function followed(Story $s): bool
    {
        return $s->last_aired_at !== null;
    }

    /**
     * Is there anything new since it was last on air? New fact cards, a development the check flagged, or its "what we
     * know" rewritten with different lines. Ten outlets repeating the same news is not an update.
     */
    public static function hasUpdate(Story $s): bool
    {
        if (! $s->last_aired_at) {
            return true;
        }
        if ($s->developed_at && $s->developed_at->gt($s->last_aired_at)) {
            return true;
        }
        if (FactCard::where('story_id', $s->id)->where('created_at', '>', $s->last_aired_at)->exists()) {
            return true;
        }
        $told = mb_strtolower(implode(' ', array_column($s->aired ?? [], 'text')));
        $fresh = collect($s->known ?? [])->filter(fn ($k) => ! self::alreadyTold($k, $told));

        return $s->written_at && $s->written_at->gt($s->last_aired_at) && $fresh->isNotEmpty();
    }

    /** A "what we know" line counts as told when most of its distinctive words were already said on air. */
    private static function alreadyTold(string $line, string $told): bool
    {
        $words = collect(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($line)))->filter(fn ($w) => mb_strlen($w) >= 5)->unique();

        return $words->isEmpty() || $words->filter(fn ($w) => str_contains($told, $w))->count() / $words->count() >= 0.6;
    }

    /** The story's field reporter, chosen now if it has none (and saved). */
    public static function reporterFor(Story $s): array
    {
        $people = collect(Cast::people())->where('slot', 'field');
        if ($s->reporter && $people->has($s->reporter)) {
            return $people[$s->reporter];
        }
        // who is carrying a live story (on air in the last two days and not gone quiet)
        $busy = Story::whereNotNull('reporter')->where('id', '!=', $s->id)->where('last_aired_at', '>=', now()->subDays(2))
            ->where('quiet_editions', '<=', self::QUIET_AFTER)->pluck('last_aired_at', 'reporter');
        $lastUsed = Story::whereNotNull('reporter')->selectRaw('reporter, max(last_aired_at) as t')->groupBy('reporter')->pluck('t', 'reporter');
        $where = implode(' ', [...($s->places ?? []), ...($s->countries ?? [])]);
        $what = $s->title.' '.implode(' ', $s->known ?? []).' '.$s->kind;
        $pick = $people->sortByDesc(function ($p) use ($s, $busy, $lastUsed, $where, $what) {
            // the kind of story first (war → long memory, crime → digging…), then its words, then where it is:
            // an animal native to the story's region is a bonus, and a regional reporter keeps to their region
            $score = 0;
            $kind = self::KIND[$s->kind ?? ''] ?? null;
            if ($kind === ($p['temperament'] ?? null)) {
                $score += 3;
            }
            if (preg_match('/trial|court|jury|verdict|inquiry|lawsuit|appeal|extradit/iu', $what) && ($p['temperament'] ?? '') === 'slow burn') {
                $score += 3;   // a court case is a slow burn, whatever its kind
            }
            if (isset(self::TEMPERAMENT[$p['temperament'] ?? '']) && preg_match(self::TEMPERAMENT[$p['temperament']], $what)) {
                $score += 2;
            }
            $local = collect($p['home'] ?? [])->contains(fn ($region) => isset(self::REGIONS[$region]) && preg_match(self::REGIONS[$region], $where));
            $score += $local ? 2 : -1;
            if ($busy->has($p['id'])) {
                $score -= 10;   // carrying a live story already: only if nobody else is free
            }
            // the bench: whoever has waited longest breaks a tie
            $last = $lastUsed->get($p['id']);   // never used: the longest on the bench
            $score += 1 - min(1, ($last ? strtotime((string) $last) : 0) / max(1, time()));

            return $score;
        })->first();
        $s->forceFill(['reporter' => $pick['id']])->saveQuietly();

        return $pick;
    }

    /** "Day 3 · update 4" for the lower third's tab. */
    public static function counter(Story $s): string
    {
        $day = $s->followed_since ? (int) $s->followed_since->copy()->startOfDay()->diffInDays(now()->startOfDay()) + 1 : 1;

        return "Following · day {$day} · update ".(count($s->aired ?? []) + 1);
    }

    /** After an edition: what was said, so the next update is written against it. */
    public static function recordAired(Story $s, int $broadcastId, string $edition, string $speaker, string $text): void
    {
        $aired = $s->aired ?? [];
        $aired[] = ['broadcast' => $broadcastId, 'edition' => $edition, 'at' => now()->toIso8601String(), 'speaker' => $speaker, 'text' => $text];
        $s->forceFill(['aired' => array_slice($aired, -12), 'last_aired_at' => now(), 'quiet_editions' => 0,
            'followed_since' => $s->followed_since ?? now()])->saveQuietly();
    }

    /** Followed stories with nothing new that the anchor still lists (until QUIET_AFTER editions). */
    public static function stillListed(Collection $exclude, array $checkedNoNews = []): Collection
    {
        // $checkedNoNews: looked like an update, but the writer found nothing new: listed too, never dropped
        return Story::whereNotNull('last_aired_at')->where('last_aired_at', '>=', now()->subDays(3))
            ->where('quiet_editions', '<', self::QUIET_AFTER)->whereNotIn('id', $exclude)->orderByDesc('importance')->get()
            ->reject(fn ($s) => \App\Support\Kinds::leftOut($s->kind) || (self::hasUpdate($s) && ! in_array($s->id, $checkedNoNews, true)));
    }

    /** Followed stories (not in the edition's top list) that have news: they come back, with their reporter. */
    public static function returning(Collection $exclude, int $max = 3): Collection
    {
        return Story::whereNotNull('last_aired_at')->where('last_aired_at', '>=', now()->subDays(5))->whereNotIn('id', $exclude)
            ->whereNotNull('written_at')->orderByDesc('importance')->limit(30)->get()
            ->reject(fn ($s) => \App\Support\Kinds::leftOut($s->kind))->filter(fn ($s) => self::hasUpdate($s))->take($max)->values();
    }
}
