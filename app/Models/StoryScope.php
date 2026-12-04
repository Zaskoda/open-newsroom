<?php

namespace App\Models;

use App\Services\Scopes;
use App\Services\Stories;
use App\Support\Gazetteer;
use Illuminate\Database\Eloquent\Model;

/**
 * What a story covers, and what it does not (Services\Scopes; see the migration). The boundary the grouping and the
 * model judge against, instead of re-deriving it every time.
 */
class StoryScope extends Model
{
    protected $guarded = [];

    protected $casts = ['who' => 'array', 'where' => 'array', 'includes' => 'array', 'excludes' => 'array', 'terms' => 'array', 'locked' => 'array',
        'from_date' => 'date', 'until_date' => 'date', 'built_at' => 'datetime', 'asked_at' => 'datetime', 'widened_at' => 'datetime'];

    private ?array $prepared = null;

    public function story()
    {
        return $this->belongsTo(Story::class);
    }

    public function setAttribute($key, $value)
    {
        $this->prepared = null;   // worked out again after any change

        return parent::setAttribute($key, $value);
    }

    public function isLocked(string $field): bool
    {
        return in_array($field, $this->locked ?? [], true);
    }

    /** Countries the scope is in: named in `where`, or pointed to by a place there (Lisbon → Portugal). */
    public function countries(): array
    {
        return $this->prepared()['countries'];
    }

    /**
     * Everything fits() needs, worked out once per scope (the grouping tests thousands of headlines against it):
     * names and surnames, specific places, countries, the terms and the excluded phrases as distinctive words.
     *
     * Kinds are corrected here too, so scopes built before the rule are read right (2026-11-30, from production: "names
     * iran", "place apple", "names united states"): a name in `who` that is a country or a place the Gazetteer knows
     * counts as that country; a generic group or a news outlet ("Police", "migrants", "The Washington Post") is no name;
     * a role in front is not part of the name. In `where`, a country's own names ("US", "United States") are the
     * country, not a specific place; an organisation, an acronym, a building, a region as wide as "Europe", or a name
     * that is also in `who` ("Apple", "OpenAI") is no place.
     */
    public function prepared(): array
    {
        if ($this->prepared !== null) {
            return $this->prepared;
        }
        $who = [];
        $countries = [];
        foreach ($this->who ?? [] as $name) {
            if ($c = Gazetteer::place((string) $name)) {
                $countries[$c] = true;   // "Iran", "U.S", "Moscow": the country, never a person
                continue;
            }
            $core = Scopes::withoutRole((string) $name);
            $n = Scopes::norm((string) $core);
            if ($n === '' || Scopes::notAName((string) $core)) {
                continue;
            }
            $parts = explode(' ', $n);
            $last = end($parts);
            // a person is also named by the surname alone ("Sanchez resigns"); an organisation only in full
            $who[$n] ??= Scopes::kind($core) === 'person' && count($parts) > 1 && strlen($last) >= 4 ? $last : null;
        }
        $places = [];
        foreach ($this->where ?? [] as $p) {
            $p = (string) $p;
            if ($c = Gazetteer::country($p)) {
                $countries[$c] = true;
            } elseif (($n = Scopes::norm($p)) !== '' && ! array_key_exists($n, $who) && Scopes::isPlace($p)) {
                $places[$n] = true;
            }
            foreach (Gazetteer::countries($p) as $c) {
                $countries[$c] = true;
            }
        }
        $own = [...array_keys($who), ...array_keys($places), ...array_map([Scopes::class, 'norm'], array_keys($countries))];

        return $this->prepared = [
            'who' => $who, 'places' => array_keys($places), 'countries' => array_keys($countries),
            'terms' => array_keys(Stories::words(implode(' ', $this->terms ?? []))),
            'names' => Stories::words(implode(' ', $own)),   // words of its own names: a term that is one is no separate reason
            'includes' => $this->phrases($this->includes), 'excludes' => $this->phrases($this->excludes),
            'keys' => array_keys(Stories::words(implode(' ', [...array_keys($who), ...array_keys($places), ...($this->terms ?? [])]))),
        ];
    }

    /** [[phrase, the words that must all appear], …] */
    private function phrases(?array $list): array
    {
        return array_values(array_filter(array_map(fn ($x) => [(string) $x, Scopes::phrase((string) $x)], $list ?? []), fn ($p) => $p[1]));
    }

    /** The scope in a few lines, for a prompt. */
    public function describe(): string
    {
        $dates = ($this->from_date ? 'from '.$this->from_date->format('M j') : 'open start').' '.($this->until_date ? 'until '.$this->until_date->format('M j') : 'and still open');

        return implode("\n", array_filter([
            'EVENT: '.($this->event ?: '(not written)'),
            $this->who ? 'WHO: '.implode('; ', array_slice($this->who, 0, 8)) : null,
            $this->where ? 'WHERE: '.implode('; ', array_slice($this->where, 0, 6)) : null,
            'DATES: '.$dates,
            $this->includes ? 'INSIDE: '.implode('; ', $this->includes) : null,
            $this->excludes ? 'OUTSIDE: '.implode('; ', $this->excludes) : null,
        ]));
    }
}
