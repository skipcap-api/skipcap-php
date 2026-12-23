<?php

declare(strict_types=1);

namespace SkipCap;

/**
 * Whether a finished task was charged.
 *
 * `$reason` is set only when a special rule applied: `client_proxy_failure`
 * means the proxy you passed did not work, so the task is free;
 * `client_proxy_failure_limit` means it did not work, but its free failures
 * are used up, so the task is charged.
 * `client_page_failure` and `client_page_failure_limit` mean the same for
 * the page you passed when it turned out wrong once opened (its site key
 * was not found or did not match, or it led to another host).
 */
final readonly class Billing
{
    public function __construct(
        public bool $charged,
        public ?string $reason = null,
    ) {
    }
}
