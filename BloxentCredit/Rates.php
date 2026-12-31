<?php

namespace Paymenter\Extensions\Others\BloxentCredit;

use App\Models\Currency;

/** "EUR=10, USD=9" as the settings have it. */
class Rates
{
    /** @return array<string, float>|null null when it cannot be read */
    public static function read(mixed $text): ?array
    {
        $out = [];
        foreach (preg_split('/[,;\s]+/', trim((string) preg_replace('/\s*=\s*/', '=', (string) $text)), -1, PREG_SPLIT_NO_EMPTY) as $part) {
            if (! preg_match('/^([A-Za-z]{3})=(\d{1,7}(?:\.\d{1,4})?)$/', $part, $m) || (float) $m[2] <= 0) {
                return null;
            }
            $out[strtoupper($m[1])] = (float) $m[2];
        }

        return $out && Currency::whereIn('code', array_keys($out))->count() !== count($out) ? null : $out;
    }
}
