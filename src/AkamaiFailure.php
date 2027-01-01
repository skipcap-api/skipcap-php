<?php

declare(strict_types=1);

namespace SkipCap;

/** Structured failure details returned for Akamai tasks. */
final readonly class AkamaiFailure
{
    public function __construct(
        public string $code,
        public string $disposition,
        public bool $retryable,
    ) {
    }
}
