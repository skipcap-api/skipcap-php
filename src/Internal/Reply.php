<?php

declare(strict_types=1);

namespace SkipCap\Internal;

/** @internal An HTTP answer of the API. */
final readonly class Reply
{
    public function __construct(
        public int $status,
        #[\SensitiveParameter] public string $content,
        public ?string $retryAfter = null,
        public ?string $requestId = null,
        /** @var list<string> values replaced with "[redacted]" in what an exception keeps */
        #[\SensitiveParameter] public array $secrets = [],
        /** @var list<string> exact non-empty credential values redacted under JSON credential keys regardless of length */
        #[\SensitiveParameter] public array $exactFieldSecrets = [],
    ) {
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['status' => $this->status, 'requestId' => $this->requestId];
    }

    public function ok(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }
}
