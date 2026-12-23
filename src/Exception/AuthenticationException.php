<?php

declare(strict_types=1);

namespace SkipCap\Exception;

/** HTTP 401: the API key is missing or not valid. */
class AuthenticationException extends ApiException
{
}
