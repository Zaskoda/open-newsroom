<?php

namespace App\Support;

/** Open-Meteo / WMO weather codes in words (same list as lib/format.ts weatherLabel). */
class WeatherCodes
{
    private const MAP = [0 => 'Clear', 1 => 'Mostly clear', 2 => 'Partly cloudy', 3 => 'Overcast', 45 => 'Fog', 48 => 'Freezing fog',
        51 => 'Light drizzle', 53 => 'Drizzle', 55 => 'Heavy drizzle', 61 => 'Light rain', 63 => 'Rain', 65 => 'Heavy rain',
        66 => 'Freezing rain', 67 => 'Freezing rain', 71 => 'Light snow', 73 => 'Snow', 75 => 'Heavy snow', 77 => 'Snow grains',
        80 => 'Showers', 81 => 'Showers', 82 => 'Violent showers', 85 => 'Snow showers', 86 => 'Snow showers',
        95 => 'A thunderstorm', 96 => 'A thunderstorm with hail', 99 => 'A thunderstorm with hail'];

    public static function label(int $code): string
    {
        return self::MAP[$code] ?? 'Unknown';
    }
}
