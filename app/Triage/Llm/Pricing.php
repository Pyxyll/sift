<?php

namespace App\Triage\Llm;

final class Pricing
{
    /** Cost in US dollars for the given usage on a model. Unknown models cost the most expensive known rate, so budgets stay safe. */
    public static function cost(string $model, Usage $usage): float
    {
        $prices = config("sift.pricing.{$model}") ?? self::mostExpensive();

        return round((
            $usage->inputTokens * $prices['input'] +
            $usage->outputTokens * $prices['output'] +
            $usage->cacheReadTokens * $prices['cache_read'] +
            $usage->cacheWriteTokens * $prices['cache_write']
        ) / 1_000_000, 6);
    }

    /** @return array{input: float, output: float, cache_read: float, cache_write: float} */
    private static function mostExpensive(): array
    {
        $all = config('sift.pricing');
        usort($all, fn ($a, $b) => $b['output'] <=> $a['output']);

        return $all[0];
    }
}
