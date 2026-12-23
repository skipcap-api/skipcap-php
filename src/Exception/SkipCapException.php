<?php

declare(strict_types=1);

namespace SkipCap\Exception;

/**
 * Base class of every exception thrown by this package.
 *
 * No message carries the API key, the image, the task proxy or the answer.
 */
class SkipCapException extends \RuntimeException
{
}
