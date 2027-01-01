<?php

declare(strict_types=1);

namespace SkipCap\Internal;

/** @internal */
final readonly class Request
{
    /**
     * @param array<string, string>     $query
     * @param array<string, mixed>|null $body
     * @param list<string>              $secrets
     * @param list<string>              $exactFieldSecrets
     */
    public function __construct(
        public string $method,
        public string $path,
        public array $query = [],
        #[\SensitiveParameter] public ?array $body = null,
        public ?string $idempotencyKey = null,
        #[\SensitiveParameter] public array $secrets = [],
        #[\SensitiveParameter] public array $exactFieldSecrets = [],
    ) {
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['method' => $this->method, 'path' => $this->path];
    }
}
