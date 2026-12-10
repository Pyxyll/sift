<?php

namespace App\Calls;

/**
 * Word error rate: the share of the script's words that the transcript got
 * wrong (substituted, dropped or added), after ignoring case, punctuation and
 * the script's [audio tags].
 */
final class WordErrorRate
{
    public static function between(string $reference, string $hypothesis): float
    {
        $ref = self::words($reference);
        $hyp = self::words($hypothesis);
        if ($ref === []) {
            return $hyp === [] ? 0.0 : 1.0;
        }

        $previous = range(0, count($hyp));
        foreach ($ref as $i => $r) {
            $current = [$i + 1];
            foreach ($hyp as $j => $h) {
                $current[] = min($previous[$j + 1] + 1, $current[$j] + 1, $previous[$j] + ($r === $h ? 0 : 1));
            }
            $previous = $current;
        }

        return round(end($previous) / count($ref), 4);
    }

    /** @return list<string> */
    public static function words(string $text): array
    {
        $text = preg_replace('/\[[^\]]*\]/u', ' ', $text);
        $text = mb_strtolower(str_replace(['’', '‘'], "'", $text));
        $text = preg_replace("/[^\p{L}\p{N}'\s]+/u", ' ', $text);
        $text = preg_replace("/(^|\s)'|'(\s|$)/u", ' ', $text);

        return array_values(array_filter(preg_split('/\s+/u', $text), fn ($w) => $w !== ''));
    }
}
