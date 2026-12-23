<?php

declare(strict_types=1);

namespace SkipCap\Internal;

/** @internal A request that got no HTTP answer. */
final readonly class Failure
{
    /** @param string $cause class name of the exception of the HTTP client */
    public function __construct(
        public bool $timeout,
        public string $cause,
    ) {
    }
}
