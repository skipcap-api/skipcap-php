<?php

declare(strict_types=1);

namespace SkipCap\Exception;

/** HTTP 400 or 422, or 409 `idempotency_conflict`: fix the request. */
class InvalidRequestException extends ApiException
{
}
