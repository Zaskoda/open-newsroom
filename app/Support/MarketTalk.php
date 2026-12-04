<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * How the Broadcast says the markets (the business reporter's line). Each exchange is read for the moment the line is
 * written:
 *   open           present tense, "so far today"          "the S&P is up 0.4 percent so far today"
 *   closed today   past tense, "today"                    "the S&P closed down 0.3 percent today"
 *   before open    the last session, named, + when it opens "on Wednesday, the S&P finished 0.3 percent lower"
 *   closed all day weekends and holidays, said as such    "US markets are closed today for Thanksgiving"
 * Bitcoin never closes: present tense, today (since midnight UTC, as the quote's day runs).
 * The words follow the size of the move ("holding steady", "edged up", "climbed", "surged", "slipped", "tumbled"),
 * and no phrase is used twice in one report, so a list of indexes doesn't sound like a list.
 */
class MarketTalk
{
    /** Exchange hours (local time) by the quote's exchange time zone. */
    private const HOURS = ['America/New_York' => ['09:30', '16:00'], 'America/Mexico_City' => ['08:30', '15:00']];

    /** Days the exchanges actually close (names as in Support/Calendar). Black Friday and the like are trading days. */
    private const CLOSED = [
        'the United States' => ['New Year', 'Martin Luther King', 'Presidents', 'Good Friday', 'Memorial Day', 'Juneteenth', 'Independence Day', 'Labor Day', 'Thanksgiving', 'Christmas Day'],
        'Mexico' => ['New Year', 'Constitution Day', 'Benito Juárez', 'Holy Thursday', 'Good Friday', 'Labour Day', 'Independence Day', 'Revolution Day', 'Guadalupe', 'Christmas Day'],
    ];

    /**
     * The order the markets are said in, and shown in on the Broadcast's markets card (the owner: "the order the markets are
     * read in doesn't flow with the image"): the pack's list (config newsroom.markets). The card is laid out in reading
     * order (the first large on the left, then row by row), so it reads as it is said.
     */
    public static function order(): array
    {
        return (array) config('newsroom.markets', []);   // the pack's (e.g. Bitcoin first)
    }

    /** The symbols line() says, in the order it says them (the markets card shows exactly these). */
    public static function said(array $q): array
    {
        return array_values(array_filter(self::order(), fn ($sym) => isset($q[$sym])
            && (in_array($sym, ['BTC-USD', 'MXN=X'], true) || ($q[$sym]['change_pct'] ?? null) !== null)));
    }

    private array $used = [];

    /** How many times "today" has been said: once is enough (the owner: the reading was repetitive). */
    private int $today = 0;

    public function __construct(private CarbonInterface $now) {}

    /** The crypto fear and greed index in bands (alternative.me's own labels): [below, name]. */
    public const FEAR_GREED = [[25, 'extreme fear'], [45, 'fear'], [56, 'neutral'], [76, 'greed'], [101, 'extreme greed']];

    /** Bitcoin's fastest fee, against its normal: z at or above this is "unusually high", at or below LOW "unusually low". */
    public const FEE_HIGH = 2.0;

    public const FEE_LOW = -1.5;

    public static function fearBand(int $v): string
    {
        foreach (self::FEAR_GREED as [$below, $name]) {
            if ($v < $below) {
                return $name;
            }
        }

        return 'extreme greed';
    }

    /**
     * What is worth adding after Bitcoin's price, said and shown on Bitcoin's tile (so the card keeps the spoken order):
     * the fear and greed index only when it is extreme or moved into another band since yesterday, and the network's
     * fees only when unusual against their own normal (`$feeZ`: Series::z of `btc_fee_fast`; null while still learning,
     * and then nothing is said). At most these two short sentences: [['said' => sentence, 'card' => label], …].
     */
    public static function bitcoinNotes(?array $fg, ?array $network, ?float $feeZ): array
    {
        $out = [];
        if ($fg && is_numeric($fg['value'] ?? null)) {
            $v = (int) $fg['value'];
            $band = self::fearBand($v);
            $was = is_numeric($fg['yesterday'] ?? null) ? self::fearBand((int) $fg['yesterday']) : $band;
            if ($was !== $band) {
                $out[] = ['said' => "The crypto fear and greed index has moved from {$was} to {$band}, at {$v}.", 'card' => "Fear & greed {$v} · {$band}"];
            } elseif (str_starts_with($band, 'extreme')) {
                $out[] = ['said' => "The crypto fear and greed index stands at {$v}, which is {$band}.", 'card' => "Fear & greed {$v} · {$band}"];
            }
        }
        $fee = $network['fees']['fastestFee'] ?? null;
        if (is_numeric($fee) && $feeZ !== null && ($feeZ >= self::FEE_HIGH || $feeZ <= self::FEE_LOW)) {
            $high = $feeZ >= self::FEE_HIGH;
            $n = (int) round((float) $fee);
            $out[] = ['said' => sprintf('Fees on the Bitcoin network are unusually %s, at %d %s per virtual byte for the next block.', $high ? 'high' : 'low', $n, $n === 1 ? 'satoshi' : 'satoshis'),
                'card' => sprintf('Fees %d sat/vB · %s', $n, $high ? 'high' : 'low')];
        }

        return $out;
    }

    /** The whole markets line from the quotes (keyed by symbol), with any notes on Bitcoin (bitcoinNotes()) right after it. */
    public function line(array $q, array $bitcoinNotes = []): ?string
    {
        $out = [];
        if ($btc = $q['BTC-USD'] ?? null) {   // Bitcoin first, always
            $out[] = $this->bitcoin($btc);
            foreach (array_slice($bitcoinNotes, 0, 2) as $n) {
                $out[] = $n['said'];
            }
        }
        $us = array_values(array_filter([$q['^GSPC'] ?? null, $q['^IXIC'] ?? null], fn ($x) => $x && $x['change_pct'] !== null));
        if ($us) {
            $out[] = $this->exchange($us, ['^GSPC' => 'the S&P 500', '^IXIC' => 'the Nasdaq'], ['US markets', 'are'], 'the United States', 'Eastern time');
        }
        if (($mx = $q['^MXX'] ?? null) && $mx['change_pct'] !== null) {
            $out[] = $this->exchange([$mx], ['^MXX' => "Mexico's IPC"], ["Mexico's stock market", 'is'], 'Mexico', 'Mexico City time');
        }
        $more = [];
        $syms = array_values(array_filter(['CL=F', 'GC=F'], fn ($sym) => ($q[$sym]['change_pct'] ?? null) !== null));
        foreach ($syms as $k => $sym) {
            $x = $q[$sym];
            $live = $x['at'] && $this->now->getTimestamp() - $x['at'] < 2 * 3600;
            $last = $k === count($syms) - 1;
            $more[] = $this->move($sym === 'CL=F' ? 'oil' : 'gold', $x['change_pct'], $live, $live && $last ? $this->when('today') : null, $last);
        }
        if ($more) {
            $out[] = ucfirst($this->join($more)).'.';
        }
        if ($mxn = $q['MXN=X'] ?? null) {
            $out[] = $this->pick(['And the peso is at %s to the dollar.', 'And a dollar buys %s pesos.', 'The peso trades at %s to the dollar.'], number_format($mxn['price'], 2));
        }
        $out = array_filter($out);

        return $out ? implode(' ', $out) : null;
    }

    private function bitcoin(array $b): string
    {
        $price = number_format(round($b['price'], -2));
        if ($b['change_pct'] === null) {
            return "Bitcoin is at {$price} dollars.";
        }
        $p = $b['change_pct'];
        $this->today++;
        if (abs($p) < 0.15) {
            return $this->pick(['Bitcoin is holding steady at %s dollars today.', 'Bitcoin has barely moved today, at %s dollars.', 'Bitcoin is little changed today, at %s dollars.'], $price);
        }

        return sprintf('Bitcoin is at %s dollars, %s today.', $price, $this->amount($p, true));
    }

    /** One exchange's indexes, said for where it is in its day. */
    private function exchange(array $quotes, array $names, array $market, string $country, string $zone): ?string
    {
        [$market, $is] = $market;
        $tz = $quotes[0]['exchange_tz'] ?? 'America/New_York';
        [$open, $close] = self::HOURS[$tz] ?? ['09:30', '16:00'];
        $local = $this->now->copy()->tz($tz);
        $last = Carbon::createFromTimestamp($quotes[0]['at'] ?? 0, $tz);
        $tradedToday = $last->isSameDay($local);
        $weekday = $local->isWeekday();
        $opensAt = $local->copy()->setTimeFromTimeString($open);
        $closesAt = $local->copy()->setTimeFromTimeString($close);
        $lastDay = $last->isSameDay($local->copy()->subDay()) ? 'yesterday' : 'on '.$last->format('l');
        // the time frame is said once, after the last index ("…and the Nasdaq fell 0.6 percent today")
        $say = function (bool $live, string $when) use ($quotes, $names) {
            $n = count($quotes);

            return $this->join(array_map(fn ($k) => $this->move($names[$quotes[$k]['symbol']], $quotes[$k]['change_pct'], $live, $k === $n - 1 ? $when : null, $k === $n - 1), array_keys($quotes)));
        };

        // closed all day: a weekend, a holiday in our calendar, or a weekday with no trading an hour into the session
        $why = $weekday ? $this->holiday($local, $country) : null;
        if (! $weekday || $why || (! $tradedToday && $local->gt($opensAt->copy()->addHour()))) {
            $w = $why ? "for {$why}" : $this->when('today');
            $head = $weekday ? "{$market} {$is} closed".($w !== '' ? " {$w}" : '').'.' : "{$market} {$is} closed for the weekend.";

            return $head.' '.ucfirst($lastDay).', '.$say(false, '').'.';
        }
        if ($tradedToday && $local->lt($closesAt)) {   // open now
            return ucfirst($say(true, $this->when('so far today'))).'.';
        }
        if ($tradedToday) {                            // done for the day
            return ucfirst($say(false, $this->when('today'))).'.';
        }

        // before today's open: the last session, and when trading starts
        $time = $opensAt->format('g:i a');

        // templates with positions, so "no phrase twice" sees the phrasing, not the filled-in times
        return ucfirst($lastDay).', '.$say(false, '').'. '.$this->pick(['Trading opens at %1$s %2$s.', '%3$s %4$s at %1$s %2$s.', 'The bell rings at %1$s %2$s.'],
            $time, $zone, ucfirst($market), $is === 'is' ? 'opens' : 'open');
    }

    /**
     * Is this exchange trading at $now? Weekdays inside its hours, not on its holidays (On the Hour says indexes'
     * moves only while their exchange is open). Unknown exchanges: weekdays.
     */
    public static function isOpen(string $tz, CarbonInterface $now): bool
    {
        $local = $now->copy()->tz($tz);
        if (! $local->isWeekday()) {
            return false;
        }
        if (! isset(self::HOURS[$tz])) {
            return true;
        }
        [$open, $close] = self::HOURS[$tz];
        $country = $tz === 'America/Mexico_City' ? 'Mexico' : 'the United States';
        if ((new self($now))->holiday($local, $country)) {
            return false;
        }

        return $local->gte($local->copy()->setTimeFromTimeString($open)) && $local->lt($local->copy()->setTimeFromTimeString($close));
    }

    /** "the S&P 500 is up 0.4 percent so far today" / "the Nasdaq closed 1.2 percent lower today". */
    private function move(string $name, float $p, bool $live, ?string $when, bool $unit = true): string
    {
        $when = $when ? " {$when}" : '';
        $a = abs($p);
        // "percent" once per sentence, on its last figure: "the S&P fell 0.3 and the Nasdaq 0.6 percent"
        $pct = $unit ? $this->pct($a) : rtrim(rtrim(number_format($a, 1), '0'), '.');
        if ($a < 0.15) {
            return $name.' '.$this->pick($live ? ['is holding steady', 'is barely moving', 'is little changed'] : ['held steady', 'barely moved', 'ended little changed', 'finished flat']).$when;
        }
        $up = $p > 0;
        $verbs = match (true) {
            $a >= 2 => $live ? ($up ? ['is surging', 'is jumping', 'is soaring'] : ['is tumbling', 'is falling sharply', 'is sinking'])
                : ($up ? ['surged', 'jumped', 'soared'] : ['tumbled', 'fell sharply', 'sank']),
            $a >= 1 => $live ? ($up ? ['is climbing', 'is rallying', 'is up'] : ['is dropping', 'is falling', 'is down'])
                : ($up ? ['climbed', 'rallied', 'closed up'] : ['dropped', 'fell', 'closed down']),
            $a >= 0.5 => $live ? ($up ? ['is up', 'is rising', 'is gaining'] : ['is down', 'is falling', 'is losing'])
                : ($up ? ['rose', 'gained', 'closed up', 'finished higher by'] : ['fell', 'lost', 'closed down', 'finished lower by']),
            default => $live ? ($up ? ['is edging up', 'is a little higher, up', 'is up slightly,'] : ['is edging down', 'is a little lower, down', 'is down slightly,'])
                : ($up ? ['edged up', 'inched up', 'closed slightly higher, up'] : ['slipped', 'edged down', 'closed slightly lower, down']),
        };

        return "{$name} ".$this->pick($verbs)." {$pct}{$when}";
    }

    private function amount(float $p, bool $live): string
    {
        $a = abs($p);
        $up = $p > 0;

        return ($a >= 2 ? ($up ? 'up sharply, ' : 'down sharply, ') : ($up ? 'up ' : 'down ')).$this->pct($a);
    }

    private function pct(float $a): string
    {
        return rtrim(rtrim(number_format($a, 1), '0'), '.').' percent';
    }

    /** The holiday closing an exchange today, from our calendar (the country's own days). */
    private function holiday(CarbonInterface $local, string $country): ?string
    {
        $names = self::CLOSED[$country] ?? [];
        $day = collect(Calendar::year($local->year))->first(fn ($x) => $x['date'] === $local->toDateString() && ($x['where'] === $country || $x['where'] === null)
            && collect($names)->contains(fn ($n) => stripos($x['name'], $n) !== false));

        return $day['name'] ?? null;
    }

    /** A time frame with "today" in it, the first time; after that the day is understood ("so far", or nothing). */
    private function when(string $w): string
    {
        if (! str_contains($w, 'today')) {
            return $w;
        }
        if ($this->today++ === 0) {
            return $w;
        }

        return trim(str_replace('today', '', $w));
    }

    /** One of several ways to say the same thing, never the same one twice in a report. */
    private function pick(array $ways, ...$args): string
    {
        $fresh = array_values(array_diff($ways, $this->used)) ?: $ways;
        $w = $fresh[mt_rand(0, count($fresh) - 1)];
        $this->used[] = $w;

        return $args ? sprintf($w, ...$args) : $w;
    }

    private function join(array $parts): string
    {
        return count($parts) > 1 ? implode(', ', array_slice($parts, 0, -1)).' and '.end($parts) : (string) ($parts[0] ?? '');
    }
}
