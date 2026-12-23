<?php

declare(strict_types=1);

namespace SkipCap\Exception;

/** The HTTP client gave up waiting for the answer. */
class TimeoutException extends ConnectionException
{
}
