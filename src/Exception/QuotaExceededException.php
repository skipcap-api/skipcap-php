<?php

declare(strict_types=1);

namespace SkipCap\Exception;

/** HTTP 429 `quota_exceeded`: the quota of the API key is used up. */
class QuotaExceededException extends ApiException
{
}
