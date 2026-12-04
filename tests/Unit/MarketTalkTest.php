<?php

use App\Support\MarketTalk;
use Carbon\Carbon;

it('says "today" once and "percent" once per sentence, on its last figure, Bitcoin first', function () {
    $now = Carbon::parse('2026-11-25 21:30:00');   // Wednesday, after the New York close
    $at = $now->copy()->subMinutes(80)->getTimestamp();
    $q = fn ($sym, $price, $pct, $tz) => ['symbol' => $sym, 'price' => $price, 'change_pct' => $pct, 'at' => $at, 'exchange_tz' => $tz];
    foreach (range(1, 20) as $_) {   // the wording is picked at random: say it many times
        $line = (new MarketTalk($now))->line([
            'BTC-USD' => $q('BTC-USD', 60143, -1.2, 'UTC'), '^GSPC' => $q('^GSPC', 7289, 0.4, 'America/New_York'),
            '^IXIC' => $q('^IXIC', 24048, 1.3, 'America/New_York'), 'CL=F' => $q('CL=F', 83, 2.1, 'America/New_York'), 'GC=F' => $q('GC=F', 3655, -0.6, 'America/New_York'),
        ]);
        expect($line)->toStartWith('Bitcoin')
            ->and(substr_count($line, 'today'))->toBe(1);
        foreach (preg_split('/(?<=\.)\s+(?=[A-Z])/', $line) as $sentence) {
            expect(substr_count($sentence, 'percent'))->toBeLessThanOrEqual(1);
            if (str_contains($sentence, 'percent')) {   // on the last figure: no number after it
                expect(preg_match('/percent.*\d/', $sentence))->toBe(0);
            }
        }
    }
});

it('knows when an exchange trades', function () {
    expect(MarketTalk::isOpen('America/New_York', Carbon::parse('2026-11-25 16:00:00')))->toBeTrue()
        ->and(MarketTalk::isOpen('America/New_York', Carbon::parse('2026-11-25 22:00:00')))->toBeFalse()
        ->and(MarketTalk::isOpen('America/New_York', Carbon::parse('2026-11-28 16:00:00')))->toBeFalse()     // Saturday
        ->and(MarketTalk::isOpen('America/New_York', Carbon::parse('2026-11-26 16:00:00')))->toBeFalse()     // Thanksgiving
        ->and(MarketTalk::isOpen('America/Mexico_City', Carbon::parse('2026-11-25 16:00:00')))->toBeTrue();
});
