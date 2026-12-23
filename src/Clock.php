<?php

declare(strict_types=1);

namespace SkipCap;

/** Time source of the client; pass your own to run tests without real pauses. */
interface Clock
{
    /** Monotonic time in seconds. */
    public function now(): float;

    public function sleep(float $seconds): void;
}
