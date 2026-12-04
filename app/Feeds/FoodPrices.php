<?php

namespace App\Feeds;

use App\Support\Series;
use Illuminate\Support\Carbon;

/** The FAO Food Price Index (monthly, 2014–2016 = 100) and its parts: meat, dairy, cereals, oils, sugar. */
class FoodPrices extends Fetcher
{
    public function fetch(): int
    {
        $page = $this->get('https://www.fao.org/worldfoodsituation/foodpricesindex/en/')->body();
        $url = preg_match('#https?://[^"\']*food_price_indices_data\.csv#', $page, $m) ? $m[0]
            : 'https://www.fao.org/media/docs/worldfoodsituationlibraries/wfs-library/food_price_indices_data.csv';
        $n = 0;
        foreach (preg_split('/\R/', $this->get($url)->body()) as $line) {
            $c = str_getcsv($line);
            if (! preg_match('/^\d{4}-\d{2}$/', $c[0] ?? '') || ! is_numeric($c[1] ?? null)) {
                continue;
            }
            $at = Carbon::parse($c[0].'-01', 'UTC');
            if ($at->lt(now()->subMonths(26))) {
                continue;
            }
            foreach (['food' => 1, 'meat' => 2, 'dairy' => 3, 'cereals' => 4, 'oils' => 5, 'sugar' => 6] as $name => $i) {
                if (is_numeric($c[$i] ?? null)) {
                    Series::record($this->key, "fao:{$name}", (float) $c[$i], null, $at);
                    $n++;
                }
            }
        }

        return $n;
    }
}
