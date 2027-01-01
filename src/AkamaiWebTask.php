<?php

declare(strict_types=1);

namespace SkipCap;

/**
 * Akamai Web payload generation (`sensor_v2`, `sensor_v3`, `sbsd`,
 * `interstitial`, or `sec_cpt`).
 *
 * When `$material->context` or `$material->secCptChallenge` is set, a failed
 * task is not sent again automatically.
 */
final readonly class AkamaiWebTask implements Task
{
    public string $pageUrl;

    /**
     * @param array<array-key, string>|null $cookies
     */
    public function __construct(
        #[\SensitiveParameter] public AkamaiMaterial $material,
        string $pageUrl = '',
        public ?string $userAgent = null,
        public ?string $acceptLanguage = null,
        #[\SensitiveParameter] public ?array $cookies = null,
    ) {
        $trimmedPage = trim($pageUrl);
        if ($material->family !== 'sec_cpt' && $trimmedPage === '') {
            throw new \InvalidArgumentException('pageUrl must not be empty');
        }
        $this->pageUrl = $trimmedPage;
    }

    public function body(): array
    {
        $cookies = null;
        if ($this->cookies !== null && $this->cookies !== []) {
            $filtered = [];
            foreach ($this->cookies as $key => $val) {
                $k = trim((string) $key);
                if ($k !== '') {
                    $filtered[$k] = $val;
                }
            }
            if ($filtered !== []) {
                $cookies = $filtered;
            }
        }

        return array_filter([
            'type' => 'akamai_web',
            'page_url' => $this->pageUrl === '' ? null : $this->pageUrl,
            'user_agent' => self::trimmed($this->userAgent),
            'accept_language' => self::trimmed($this->acceptLanguage),
            'cookies' => $cookies,
            'material' => $this->material->body(),
        ], static fn (mixed $v): bool => $v !== null);
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return [
            'pageUrl' => $this->pageUrl,
            'userAgent' => $this->userAgent,
            'cookiesCount' => $this->cookies === null ? 0 : count($this->cookies),
            'material' => $this->material,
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
