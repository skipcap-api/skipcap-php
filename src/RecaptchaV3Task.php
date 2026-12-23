<?php

declare(strict_types=1);

namespace SkipCap;

/** reCAPTCHA v3, including Enterprise score keys: a token for `$action`. */
final readonly class RecaptchaV3Task implements Task
{
    public function __construct(
        public string $siteKey,
        public string $pageUrl,
        public string $action,
    ) {
    }

    public function body(): array
    {
        return [
            'type' => 'recaptcha_v3',
            'site_key' => $this->siteKey,
            'page_url' => $this->pageUrl,
            'options' => ['action' => $this->action],
        ];
    }
}
