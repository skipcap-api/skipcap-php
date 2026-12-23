<?php

declare(strict_types=1);

namespace SkipCap;

/**
 * The balance of the account in US dollars.
 *
 * Sums are decimal strings with four fraction digits, such as `"1.2345"`,
 * exactly as the API sent them: compute with them as decimals (for example
 * with bcmath), never as floats. An account that a balance does not limit has
 * `$limited` false and every sum null.
 *
 * `$real` is the money you paid in, `$bonus` bonus money spent after it,
 * `$frozen` the part of `$real` set aside for a refund you asked for, and
 * `$available` what new tasks may cost: a task is created when its price is
 * not above it. `$bonusExpiresAt` (RFC 3339, UTC) is when the bonus that
 * expires first expires and `$bonusExpiring` is the unused remainder of that
 * bonus (what is not spent by then expires); both are null without a bonus.
 */
final readonly class Balance
{
    public function __construct(
        public bool $limited,
        public ?string $real = null,
        public ?string $bonus = null,
        public ?string $frozen = null,
        public ?string $available = null,
        public ?string $bonusExpiresAt = null,
        public ?string $bonusExpiring = null,
    ) {
    }
}
