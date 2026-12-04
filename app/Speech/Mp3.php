<?php

namespace App\Speech;

/** An MP3's length in seconds, from its frame headers (CBR and VBR alike), for speech servers that do not say it. */
class Mp3
{
    private const RATES = [   // kbps by [version bucket][index]: MPEG-1 layer III, MPEG-2/2.5 layer III
        1 => [0, 32, 40, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320, 0],
        2 => [0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160, 0],
    ];

    private const SAMPLE_RATES = [3 => [44100, 48000, 32000], 2 => [22050, 24000, 16000], 0 => [11025, 12000, 8000]];

    public static function isAudio(string $bytes): bool
    {
        return str_starts_with($bytes, 'ID3') || (strlen($bytes) > 1 && ord($bytes[0]) === 0xFF && (ord($bytes[1]) & 0xE0) === 0xE0);
    }

    public static function seconds(string $bytes): float
    {
        $i = 0;
        $n = strlen($bytes);
        if (str_starts_with($bytes, 'ID3') && $n >= 10) {   // skip the ID3v2 tag (its size is synchsafe)
            $i = 10 + ((ord($bytes[6]) & 0x7F) << 21 | (ord($bytes[7]) & 0x7F) << 14 | (ord($bytes[8]) & 0x7F) << 7 | (ord($bytes[9]) & 0x7F));
        }
        $secs = 0.0;
        while ($i + 4 <= $n) {
            $h = unpack('N', substr($bytes, $i, 4))[1];
            if (($h & 0xFFE00000) !== 0xFFE00000) {
                $i++;   // not a frame: resync

                continue;
            }
            $ver = ($h >> 19) & 3;          // 3 MPEG-1, 2 MPEG-2, 0 MPEG-2.5
            $layer = ($h >> 17) & 3;        // 1 = layer III
            $rate = self::RATES[$ver === 3 ? 1 : 2][($h >> 12) & 15] ?? 0;
            $sr = self::SAMPLE_RATES[$ver][($h >> 10) & 3] ?? 0;
            if ($ver === 1 || $layer !== 1 || ! $rate || ! $sr) {
                $i++;

                continue;
            }
            $samples = $ver === 3 ? 1152 : 576;
            $len = intdiv(($ver === 3 ? 144 : 72) * $rate * 1000, $sr) + (($h >> 9) & 1);
            $secs += $samples / $sr;
            $i += max(1, $len);
        }

        return round($secs, 2);
    }
}
