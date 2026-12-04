<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * What's on the calendar: Mexican and US holidays, and days widely observed around the world. Computed here
 * (fixed dates, "nth weekday" rules, Easter), with lunar and lunisolar dates (Lunar New Year, Ramadan, Eid,
 * Diwali, Hanukkah, Passover…) listed per year. Used by the Broadcast's opening ("Tomorrow is Thanksgiving").
 * weight: 3 major (worth mentioning a week or two ahead) · 2 notable (this week) · 1 minor (only on the day or the day before).
 */
class Calendar
{
    /** Lunar / lunisolar dates by year: [Y-m-d, name, weight, note]. The day named is the first full day. */
    private const LUNAR = [
        2026 => [['2026-02-17', 'Lunar New Year', 3, 'the Year of the Horse'], ['2026-02-18', 'the start of Ramadan', 2, null],
            ['2026-03-04', 'Holi', 2, null], ['2026-03-20', 'Eid al-Fitr', 3, 'the end of Ramadan'], ['2026-04-02', 'Passover', 2, null],
            ['2026-05-27', 'Eid al-Adha', 2, null], ['2026-09-12', 'Rosh Hashanah', 2, 'the Jewish New Year'], ['2026-09-21', 'Yom Kippur', 2, null],
            ['2026-09-25', 'the Mid-Autumn Festival', 2, null], ['2026-11-08', 'Diwali', 3, null], ['2026-12-05', 'the first day of Hanukkah', 2, null]],
        2027 => [['2027-02-06', 'Lunar New Year', 3, 'the Year of the Goat'], ['2027-02-08', 'the start of Ramadan', 2, null],
            ['2027-03-10', 'Eid al-Fitr', 3, 'the end of Ramadan'], ['2027-03-22', 'Holi', 2, null], ['2027-04-22', 'Passover', 2, null],
            ['2027-05-16', 'Eid al-Adha', 2, null], ['2027-09-15', 'the Mid-Autumn Festival', 2, null], ['2027-10-02', 'Rosh Hashanah', 2, 'the Jewish New Year'],
            ['2027-10-11', 'Yom Kippur', 2, null], ['2027-10-29', 'Diwali', 3, null], ['2027-12-25', 'the first day of Hanukkah', 2, null]],
        2028 => [['2028-01-26', 'Lunar New Year', 3, 'the Year of the Monkey'], ['2028-01-28', 'the start of Ramadan', 2, null],
            ['2028-02-27', 'Eid al-Fitr', 3, 'the end of Ramadan'], ['2028-03-11', 'Holi', 2, null], ['2028-04-11', 'Passover', 2, null],
            ['2028-05-05', 'Eid al-Adha', 2, null], ['2028-09-21', 'Rosh Hashanah', 2, 'the Jewish New Year'], ['2028-09-30', 'Yom Kippur', 2, null],
            ['2028-10-03', 'the Mid-Autumn Festival', 2, null], ['2028-10-17', 'Diwali', 3, null], ['2028-12-13', 'the first day of Hanukkah', 2, null]],
    ];

    /** Every day of note in a year: list of ['date' => Y-m-d, 'name', 'weight', 'where' => 'Mexico'|'the United States'|null, 'note']. */
    public static function year(int $y): array
    {
        $d = fn (int $m, int $day) => CarbonImmutable::create($y, $m, $day);
        $nth = fn (int $m, int $dow, int $n) => $n > 0
            ? CarbonImmutable::create($y, $m, 1)->modify(['', 'first', 'second', 'third', 'fourth'][$n].' '.self::DOW[$dow].' of '.CarbonImmutable::create($y, $m, 1)->format('F Y'))
            : CarbonImmutable::create($y, $m, 1)->modify('last '.self::DOW[$dow].' of '.CarbonImmutable::create($y, $m, 1)->format('F Y'));
        $easter = self::easter($y);
        $add = function (CarbonInterface $date, string $name, int $w, ?string $where = null, ?string $note = null) use (&$out) {
            $out[] = ['date' => $date->toDateString(), 'name' => $name, 'weight' => $w, 'where' => $where, 'note' => $note];
        };
        $out = [];
        $add($d(1, 1), "New Year's Day", 3);
        $add($d(1, 6), 'Three Kings Day', 2, 'Mexico', 'Día de Reyes');
        $add($nth(1, 1, 3), 'Martin Luther King Jr. Day', 1, 'the United States');
        $add($nth(2, 1, 1), 'Constitution Day', 1, 'Mexico');
        $add($d(2, 14), "Valentine's Day", 1);
        $add($nth(2, 1, 3), "Presidents' Day", 1, 'the United States');
        $add($easter->subDays(47), 'Carnival Tuesday', 2, null, 'Mardi Gras');
        $add($nth(3, 1, 3), "Benito Juárez's birthday", 1, 'Mexico');
        $add($d(3, 17), "St. Patrick's Day", 1);
        $add($easter->subDays(7), 'Palm Sunday, the start of Holy Week', 2, null, 'Semana Santa');
        $add($easter->subDays(2), 'Good Friday', 2);
        $add($easter, 'Easter Sunday', 3);
        $add($d(4, 22), 'Earth Day', 1);
        $add($d(5, 1), 'Labour Day', 2, 'Mexico');
        $add($d(5, 5), 'Cinco de Mayo', 1);
        $add($d(5, 10), "Mother's Day", 2, 'Mexico', 'Día de las Madres');
        $add($nth(5, 0, 2), "Mother's Day", 2, 'the United States');
        $add($nth(5, 1, -1), 'Memorial Day', 2, 'the United States');
        $add($nth(6, 0, 3), "Father's Day", 1);
        $add($d(6, 19), 'Juneteenth', 1, 'the United States');
        $add($d(7, 4), 'Independence Day', 3, 'the United States');
        $add($nth(9, 1, 1), 'Labor Day', 2, 'the United States');
        $add($d(9, 15), 'El Grito, the eve of Independence Day', 2, 'Mexico');
        $add($d(9, 16), 'Independence Day', 3, 'Mexico');
        $add($d(10, 31), 'Halloween', 2);
        $add($d(11, 1), 'the Day of the Dead', 3, 'Mexico', 'Día de Muertos');
        $add($d(11, 11), 'Veterans Day', 1, 'the United States');
        $add($nth(11, 1, 3), 'Revolution Day', 2, 'Mexico');
        $thanks = $nth(11, 4, 4);
        $add($thanks, 'Thanksgiving', 3, 'the United States');
        $add($thanks->addDay(), 'Black Friday', 2, null, 'the start of the holiday shopping season');
        $add($d(12, 12), 'the Day of the Virgin of Guadalupe', 3, 'Mexico');
        $add($d(12, 16), 'the start of Las Posadas', 2, 'Mexico');
        $add($d(12, 24), 'Christmas Eve', 3, null, 'Nochebuena');
        $add($d(12, 25), 'Christmas Day', 3);
        $add($d(12, 31), "New Year's Eve", 3);
        foreach (self::LUNAR[$y] ?? [] as [$date, $name, $w, $note]) {
            $add(CarbonImmutable::parse($date), $name, $w, null, $note);
        }
        usort($out, fn ($a, $b) => $a['date'] <=> $b['date']);

        return $out;
    }

    /** Easter Sunday (Gregorian; the anonymous "Meeus/Jones/Butcher" algorithm: no calendar extension needed). */
    public static function easter(int $y): CarbonImmutable
    {
        $a = $y % 19;
        $b = intdiv($y, 100);
        $c = $y % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return CarbonImmutable::create($y, $month, $day);
    }

    private const DOW = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];

    /**
     * What's coming up from $today, as spoken sentences, most important first, at most $max.
     * Today and tomorrow: anything. This week: weight 2+. Next week: weight 3 ("Next week is Christmas week").
     */
    public static function comingUp(CarbonInterface $today, int $max = 3): array
    {
        $t = CarbonImmutable::parse($today->toDateString());
        $days = array_merge(self::year($t->year), $t->month === 12 ? self::year($t->year + 1) : []);
        $out = [];
        foreach ($days as $x) {
            $n = (int) $t->diffInDays(CarbonImmutable::parse($x['date']), false);
            $where = $x['where'] ? " in {$x['where']}" : '';
            $day = CarbonImmutable::parse($x['date']);
            $text = match (true) {
                $n === 0 => "Today is {$x['name']}{$where}.",
                $n === 1 => "Tomorrow is {$x['name']}{$where}.",
                $n >= 2 && $n <= 6 && $x['weight'] >= 2 => $day->format('l')." is {$x['name']}{$where}.",
                $n >= 7 && $n <= 13 && $x['weight'] >= 3 => in_array($x['name'], ['Christmas Day', 'Christmas Eve'], true)
                    ? 'Next week is Christmas week.' : "Next {$day->format('l')}, {$day->format('F j')}, is {$x['name']}{$where}.",
                default => null,
            };
            if ($text && $x['note'] && $n <= 6) {
                $text = rtrim($text, '.').", {$x['note']}.";
            }
            if ($text && ! in_array($text, array_column($out, 'text'), true)) {
                $out[] = ['text' => $text, 'n' => $n, 'weight' => $x['weight'], 'name' => $x['name'], 'date' => $x['date'], 'where' => $x['where'], 'note' => $x['note']];
            }
        }
        usort($out, fn ($a, $b) => [$a['n'] > 1, -$a['weight'], $a['n']] <=> [$b['n'] > 1, -$b['weight'], $b['n']]);

        return array_slice($out, 0, $max);
    }
}
