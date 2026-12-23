<?php

declare(strict_types=1);

namespace SkipCap;

use SkipCap\Internal\Body;

/**
 * reCAPTCHA v2, including reCAPTCHA Enterprise: a token for the widget.
 * `$taskProxy` is your proxy to solve the task through, if any.
 */
final readonly class RecaptchaV2Task implements Task
{
    public function __construct(
        public string $siteKey,
        public string $pageUrl,
        #[\SensitiveParameter] public ?TaskProxy $taskProxy = null,
    ) {
    }

    public function body(): array
    {
        return Body::withOptions(
            ['type' => 'recaptcha_v2', 'site_key' => $this->siteKey, 'page_url' => $this->pageUrl],
            ['proxy' => $this->taskProxy?->body()],
        );
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['siteKey' => $this->siteKey, 'pageUrl' => $this->pageUrl, 'taskProxy' => $this->taskProxy];
    }
}
