<?php

declare(strict_types=1);

namespace SkipCap;

use SkipCap\Internal\Body;

/**
 * hCaptcha: a token for a standard, invisible or Enterprise widget.
 *
 * `$siteKey` (a UUID) and `$websiteUrl` are required. `$taskProxy` is
 * optional: without it the token is obtained directly; pass it for a specific
 * IP, which is recommended for Enterprise `rqdata` tasks. `$enterprisePayload`
 * enables Enterprise mode. `$userAgent` is applied when obtaining the token,
 * and the effective User-Agent is returned in `$solution->userAgent`. Hash
 * fragments in `$websiteUrl` are ignored by the API.
 */
final readonly class HCaptchaTask implements Task
{
    public function __construct(
        public string $siteKey,
        public string $websiteUrl,
        #[\SensitiveParameter] public ?TaskProxy $taskProxy = null,
        public ?bool $isInvisible = null,
        #[\SensitiveParameter] public ?HCaptchaEnterprisePayload $enterprisePayload = null,
        public ?string $domain = null,
        public ?string $userAgent = null,
        public ?bool $fallbackToActualUa = null,
    ) {
        if (trim($siteKey) === '') {
            throw new \InvalidArgumentException('siteKey must not be empty');
        }
        if (trim($websiteUrl) === '') {
            throw new \InvalidArgumentException('websiteUrl must not be empty');
        }
    }

    public function body(): array
    {
        return Body::withOptions(
            [
                'type' => 'hcaptcha',
                'site_key' => trim($this->siteKey),
                'website_url' => trim($this->websiteUrl),
            ],
            [
                'proxy' => $this->taskProxy?->body(),
                'is_invisible' => $this->isInvisible,
                'enterprise_payload' => $this->enterprisePayload?->body(),
                'domain' => self::trimmed($this->domain),
                'user_agent' => self::trimmed($this->userAgent),
                'fallback_to_actual_ua' => $this->fallbackToActualUa,
            ],
        );
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return [
            'siteKey' => $this->siteKey,
            'websiteUrl' => $this->websiteUrl,
            'enterprise' => $this->enterprisePayload !== null,
            'taskProxy' => $this->taskProxy,
        ];
    }

    private static function trimmed(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
