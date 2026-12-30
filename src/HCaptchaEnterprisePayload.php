<?php

declare(strict_types=1);

namespace SkipCap;

/**
 * Optional hCaptcha Enterprise payload. Passing it in `HCaptchaTask` enables
 * Enterprise mode; `$rqdata` is optional.
 */
final readonly class HCaptchaEnterprisePayload
{
    public function __construct(
        #[\SensitiveParameter] public ?string $rqdata = null,
    ) {
    }

    /** @return array{rqdata: string}|\stdClass */
    public function body(): array|\stdClass
    {
        $rqdata = $this->rqdata === null ? null : trim($this->rqdata);
        if ($rqdata === null || $rqdata === '') {
            return new \stdClass();
        }

        return ['rqdata' => $rqdata];
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        $rqdata = $this->rqdata === null ? null : trim($this->rqdata);

        return ['rqdata' => $rqdata === null || $rqdata === '' ? null : '[redacted]'];
    }
}
