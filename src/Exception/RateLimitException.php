<?php

declare(strict_types=1);

namespace SkipCap\Exception;

/** HTTP 429 `ERROR_RATE_LIMIT`: too many requests, slow down. */
class RateLimitException extends ApiException
{
}
