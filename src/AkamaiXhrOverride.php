<?php

declare(strict_types=1);

namespace SkipCap;

/** Synthetic XHR/fetch response served while handling an Akamai Web step. */
final readonly class AkamaiXhrOverride
{
    public string $urlContains;
    public ?string $contentType;

    public function __construct(
        #[\SensitiveParameter] string $urlContains,
        public int $status,
        #[\SensitiveParameter] public string $body,
        ?string $contentType = null,
    ) {
        $trimmedUrl = trim($urlContains);
        if ($trimmedUrl === '') {
            throw new \InvalidArgumentException('xhrOverrides urlContains must not be empty');
        }
        if ($status < 100 || $status > 599) {
            throw new \InvalidArgumentException("xhrOverrides status must be from 100 to 599, not {$status}");
        }
        $this->urlContains = $trimmedUrl;
        $trimmedCT = $contentType === null ? null : trim($contentType);
        $this->contentType = $trimmedCT === '' ? null : $trimmedCT;
    }

    /** @return array{url_contains: string, status: int, body: string, content_type?: string} */
    public function body(): array
    {
        $entry = [
            'url_contains' => $this->urlContains,
            'status' => $this->status,
            'body' => $this->body,
        ];
        if ($this->contentType !== null) {
            $entry['content_type'] = $this->contentType;
        }

        return $entry;
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return [
            'urlContains' => '[redacted]',
            'status' => $this->status,
            'body' => '[redacted]',
            'contentType' => $this->contentType,
        ];
    }
}
