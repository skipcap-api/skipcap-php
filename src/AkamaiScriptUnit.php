<?php

declare(strict_types=1);

namespace SkipCap;

/** Inline or external script unit executed sequentially for Akamai Web tasks. */
final readonly class AkamaiScriptUnit
{
    public string $src;

    public function __construct(
        string $src,
        #[\SensitiveParameter] public string $code,
    ) {
        $trimmedSrc = trim($src);
        if (trim($code) === '') {
            throw new \InvalidArgumentException('scriptUnits code must not be empty');
        }
        $this->src = $trimmedSrc;
    }

    /** @return array{src: string, code: string} */
    public function body(): array
    {
        return ['src' => $this->src, 'code' => $this->code];
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['src' => $this->src, 'code' => '[redacted]'];
    }
}
