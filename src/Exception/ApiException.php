<?php

declare(strict_types=1);

namespace SkipCap\Exception;

use SkipCap\AkamaiFailure;

/**
 * The API answered with an error.
 *
 * `$errorCode` is one of the {@see \SkipCap\ErrorCode} constants, a code unknown
 * to this version as a plain string, or null when the answer had no code.
 * `$body` is the decoded JSON body, or the raw text when it was not JSON.
 * `$retryAfter` is the pause in seconds the API asked for, if any.
 */
class ApiException extends SkipCapException
{
    public function __construct(
        string $message,
        public readonly int $status,
        public readonly ?string $errorCode,
        public readonly ?string $requestId,
        public readonly mixed $body,
        public readonly ?float $retryAfter = null,
        public readonly ?AkamaiFailure $akamaiFailure = null,
    ) {
        $text = "HTTP {$status}";
        if ($errorCode !== null && $errorCode !== '') {
            $text .= " {$errorCode}";
        }
        $text .= ": {$message}";
        if ($requestId !== null) {
            $text .= " (request ID {$requestId})";
        }
        parent::__construct($text);
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return [
            'message' => $this->getMessage(),
            'status' => $this->status,
            'errorCode' => $this->errorCode,
            'requestId' => $this->requestId,
        ];
    }
}
