<?php

declare(strict_types=1);

namespace SkipCap;

/**
 * The answer of a solved task.
 *
 * `$answer` is the text for image and text tasks, the tiles such as
 * `click:1/4/7` for grid, and the token for reCAPTCHA, Turnstile, AWS WAF and
 * hCaptcha. `$userAgent` comes with Turnstile, AWS WAF and hCaptcha: use the
 * same User-Agent when you send the token. `$respKey` is the optional hCaptcha
 * Enterprise response key returned alongside the token. `$requestId`
 * identifies the API response; quote it when you contact support. `$metadata`
 * holds every detail the API returned. `$billing` says whether the task was
 * charged; it is null when the API did not say.
 */
final readonly class Solution
{
    /** @param array<string, mixed> $metadata */
    public function __construct(
        public string $taskId,
        public string $answer,
        public ?int $solveTimeMs,
        public ?string $userAgent,
        public ?string $requestId,
        public array $metadata,
        public ?Billing $billing = null,
        public ?string $respKey = null,
    ) {
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return [
            'taskId' => $this->taskId,
            'solveTimeMs' => $this->solveTimeMs,
            'requestId' => $this->requestId,
            'billing' => $this->billing,
        ];
    }
}
