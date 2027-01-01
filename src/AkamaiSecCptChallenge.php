<?php

declare(strict_types=1);

namespace SkipCap;

/** Structured `sec_cpt` proof-of-work challenge parameters. */
final readonly class AkamaiSecCptChallenge
{
    public string $token;
    public string $nonce;

    public function __construct(
        #[\SensitiveParameter] string $token,
        public int $timestamp,
        #[\SensitiveParameter] string $nonce,
        public int $difficulty,
        public int $count,
        public ?int $timeoutMs = null,
        public ?int $durationSec = null,
        public ?bool $cpu = null,
    ) {
        $trimmedToken = trim($token);
        $trimmedNonce = trim($nonce);
        if ($trimmedToken === '' || $trimmedNonce === '') {
            throw new \InvalidArgumentException('secCptChallenge token and nonce must not be empty');
        }
        if ($timestamp < 1 || $difficulty < 1 || $difficulty > 50000 || $count < 1 || $count > 4) {
            throw new \InvalidArgumentException('secCptChallenge parameters are out of range');
        }
        if ($timeoutMs !== null && ($timeoutMs < 0 || $timeoutMs > 5000)) {
            throw new \InvalidArgumentException('secCptChallenge timeoutMs must be from 0 to 5000');
        }
        if ($durationSec !== null && ($durationSec < 0 || $durationSec > 30)) {
            throw new \InvalidArgumentException('secCptChallenge durationSec must be from 0 to 30');
        }
        $this->token = $trimmedToken;
        $this->nonce = $trimmedNonce;
    }

    /** @return array<string, mixed> */
    public function body(): array
    {
        return array_filter([
            'token' => $this->token,
            'timestamp' => $this->timestamp,
            'nonce' => $this->nonce,
            'difficulty' => $this->difficulty,
            'count' => $this->count,
            'timeout_ms' => $this->timeoutMs,
            'duration_sec' => $this->durationSec,
            'cpu' => $this->cpu,
        ], static fn (mixed $v): bool => $v !== null);
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return [
            'token' => '[redacted]',
            'timestamp' => $this->timestamp,
            'nonce' => '[redacted]',
            'difficulty' => $this->difficulty,
            'count' => $this->count,
        ];
    }
}
