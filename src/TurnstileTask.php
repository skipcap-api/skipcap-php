<?php

declare(strict_types=1);

namespace SkipCap;

use SkipCap\Internal\Body;

/**
 * Cloudflare Turnstile: a token for the widget or for a challenge page.
 *
 * For a challenge page pass `$pageData` (`chlPageData`), `$data` (`cData`)
 * and `$action` from that page. `$userAgent` is optional and does not change
 * the User-Agent the token is obtained with; use `$solution->userAgent` from
 * the answer if you need a matching one. `$taskProxy` is your proxy to solve
 * the task through, if any.
 */
final readonly class TurnstileTask implements Task
{
    public function __construct(
        public string $siteKey,
        public string $pageUrl,
        public ?string $action = null,
        public ?string $data = null,
        public ?string $pageData = null,
        public ?string $userAgent = null,
        #[\SensitiveParameter] public ?TaskProxy $taskProxy = null,
    ) {
    }

    public function body(): array
    {
        return Body::withOptions(
            ['type' => 'turnstile', 'site_key' => $this->siteKey, 'page_url' => $this->pageUrl],
            [
                'action' => $this->action,
                'data' => $this->data,
                'page_data' => $this->pageData !== null && $this->pageData !== '' ? $this->pageData : null,
                'user_agent' => $this->userAgent,
                'proxy' => $this->taskProxy?->body(),
            ],
        );
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return [
            'siteKey' => $this->siteKey,
            'pageUrl' => $this->pageUrl,
            'challengePage' => $this->pageData !== null && $this->pageData !== '',
            'taskProxy' => $this->taskProxy,
        ];
    }
}
