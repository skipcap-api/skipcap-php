<?php

declare(strict_types=1);

namespace SkipCap\Internal;

/** @internal */
final class Duration
{
    /** A finite number of seconds, at least `$min`, or above it when `$orEqual` is false. */
    public static function check(float $seconds, string $name, float $min = 0.0, bool $orEqual = true): float
    {
        if (!is_finite($seconds) || $seconds < $min || (!$orEqual && $seconds === $min)) {
            $limit = ($orEqual ? 'at least ' : 'above ') . $min;
            throw new \InvalidArgumentException("{$name} must be a finite number of seconds, {$limit}");
        }

        return $seconds;
    }

    private function __construct()
    {
    }
}
