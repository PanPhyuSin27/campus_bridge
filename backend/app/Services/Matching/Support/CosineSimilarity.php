<?php

namespace App\Services\Matching\Support;

final class CosineSimilarity
{
    public static function isUnitVector(mixed $vector, int $dimensions): bool
    {
        if (! is_array($vector) || ! array_is_list($vector) || count($vector) !== $dimensions) {
            return false;
        }

        $squaredNorm = 0.0;
        foreach ($vector as $value) {
            if ((! is_int($value) && ! is_float($value)) || ! is_finite($value)) {
                return false;
            }
            $squaredNorm += $value * $value;
        }

        return abs($squaredNorm - 1.0) <= 0.002;
    }

    /**
     * @param  list<float|int>  $left
     * @param  list<float|int>  $right
     */
    public static function between(array $left, array $right): ?float
    {
        if ($left === [] || count($left) !== count($right)) {
            return null;
        }

        $product = $leftNorm = $rightNorm = 0.0;
        foreach ($left as $index => $value) {
            $product += $value * $right[$index];
            $leftNorm += $value * $value;
            $rightNorm += $right[$index] * $right[$index];
        }

        $denominator = sqrt($leftNorm * $rightNorm);

        return $denominator > 0.0 ? max(-1.0, min(1.0, $product / $denominator)) : null;
    }
}
