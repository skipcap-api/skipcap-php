<?php

declare(strict_types=1);

namespace SkipCap;

use SkipCap\Internal\Body;

/**
 * AWS WAF: a token for a site protected by AWS WAF.
 *
 * `$websiteUrl` and `$taskProxy` are required. For a challenge response pass
 * `$key`, `$iv` and `$context` together; leaving all three empty requests a
 * token for the URL only. `$challengeScript`, `$captchaScript` and `$userAgent`
 * are optional. Unlike Turnstile, `$userAgent` is applied when obtaining the
 * token, and the effective User-Agent is returned in `$solution->userAgent`.
 * Challenge parameters (`$key`, `$iv`, `$context`) are valid once, so a failed
 * task that includes them is not sent again automatically.
 */
final readonly class AwsWafTask implements Task
{
    public function __construct(
        public string $websiteUrl,
        #[\SensitiveParameter] public TaskProxy $taskProxy,
        #[\SensitiveParameter] public ?string $key = null,
        #[\SensitiveParameter] public ?string $iv = null,
        #[\SensitiveParameter] public ?string $context = null,
        public ?string $challengeScript = null,
        public ?string $captchaScript = null,
        public ?string $userAgent = null,
    ) {
        if (trim($websiteUrl) === '') {
            throw new \InvalidArgumentException('websiteUrl must not be empty');
        }
        $challengeCount = (self::trimmed($key) !== null ? 1 : 0)
            + (self::trimmed($iv) !== null ? 1 : 0)
            + (self::trimmed($context) !== null ? 1 : 0);
        if ($challengeCount !== 0 && $challengeCount !== 3) {
            throw new \InvalidArgumentException('key, iv and context must all be provided together or all omitted');
        }
    }

    /** @internal */
    public function hasChallengeParams(): bool
    {
        return self::trimmed($this->key) !== null
            || self::trimmed($this->iv) !== null
            || self::trimmed($this->context) !== null;
    }

    public function body(): array
    {
        return Body::withOptions(
            ['type' => 'aws_waf', 'website_url' => trim($this->websiteUrl)],
            [
                'proxy' => $this->taskProxy->body(),
                'key' => self::trimmed($this->key),
                'iv' => self::trimmed($this->iv),
                'context' => self::trimmed($this->context),
                'challenge_script' => self::trimmed($this->challengeScript),
                'captcha_script' => self::trimmed($this->captchaScript),
                'user_agent' => self::trimmed($this->userAgent),
            ],
        );
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return [
            'websiteUrl' => $this->websiteUrl,
            'challengeParams' => $this->hasChallengeParams(),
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
