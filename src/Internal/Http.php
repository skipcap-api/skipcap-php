<?php

declare(strict_types=1);

namespace SkipCap\Internal;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use SkipCap\Clock;
use SkipCap\Exception\DeadlineExceededException;
use SkipCap\Exception\SkipCapException;

/** @internal One HTTP call to the API with its retries. */
final class Http
{
    public function __construct(
        private readonly ClientInterface $client,
        private readonly RequestFactoryInterface $requests,
        private readonly StreamFactoryInterface $streams,
        #[\SensitiveParameter] private readonly string $apiKey,
        private readonly string $baseUrl,
        private readonly string $userAgent,
        public readonly Clock $clock,
    ) {
    }

    /**
     * Sends the request until it succeeds or the retry rules give up.
     *
     * @return Reply a 2xx answer, or the 504 `solve_timeout` answer with `$acceptSolveTimeout`
     */
    public function call(
        #[\SensitiveParameter] Request $request,
        bool $safe,
        ?float $deadline = null,
        ?string $taskId = null,
        bool $acceptSolveTimeout = false,
    ): Reply {
        for ($retry = 0; ; ++$retry) {
            if ($deadline !== null && $deadline - $this->clock->now() <= 0) {
                throw new DeadlineExceededException($taskId);
            }
            $outcome = $this->exchange($request);
            if ($outcome instanceof Reply) {
                if ($outcome->ok() || ($acceptSolveTimeout && Retry::solveTimeoutTask($outcome) !== null)) {
                    return $outcome;
                }
                $error = Errors::api($outcome);
            } else {
                $error = Errors::connection($request, $outcome);
            }
            if (Retry::temporary($outcome) && $deadline !== null && $this->clock->now() >= $deadline) {
                throw new DeadlineExceededException($taskId, $error);
            }
            $retryable = Retry::retryable($request, $outcome, $safe);
            $pause = $retry < Retry::MAX_RETRIES && $retryable && !Retry::balanceLimited($request, $outcome)
                ? Retry::pause($outcome, $retry) : null;
            $this->pauseOrThrow($error, $pause, $deadline, $taskId);
        }
    }

    /** One request; the answer comes as sent, with the secrets an exception must not keep. */
    public function exchange(#[\SensitiveParameter] Request $request): Reply|Failure
    {
        $url = $this->baseUrl . $request->path;
        if ($request->query !== []) {
            $url .= '?' . http_build_query($request->query, '', '&', PHP_QUERY_RFC3986);
        }
        $message = $this->requests->createRequest($request->method, $url)
            ->withHeader('Authorization', "Bearer {$this->apiKey}")
            ->withHeader('User-Agent', $this->userAgent)
            ->withHeader('Accept', 'application/json');
        if ($request->idempotencyKey !== null) {
            $message = $message->withHeader('Idempotency-Key', $request->idempotencyKey);
        }
        if ($request->body !== null) {
            try {
                $json = json_encode($request->body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            } catch (\JsonException $error) {
                // Do not attach the JsonException as previous: its trace holds $request->body.
                throw new \InvalidArgumentException('request body cannot be encoded as JSON: ' . $error->getMessage());
            }
            $message = $message->withHeader('Content-Type', 'application/json')
                ->withBody($this->streams->createStream($json));
        }
        try {
            $response = $this->client->sendRequest($message);
        } catch (ClientExceptionInterface $error) {
            // Some clients throw once the status has come, the answer attached or
            // only its status in the handler context (body cut off, timeout).
            $attached = method_exists($error, 'getResponse') ? $error->getResponse() : null;
            if ($attached instanceof ResponseInterface && self::finalWithoutBodyOrRedirect($attached->getStatusCode())) {
                $response = $attached;
            } else {
                $context = method_exists($error, 'getHandlerContext') ? $error->getHandlerContext() : null;
                $status = is_array($context) ? ($context['http_code'] ?? null) : null;
                if (!is_int($status) || !self::finalWithoutBodyOrRedirect($status)) {
                    return new Failure(self::isTimeout($error), $error::class);
                }
                return new Reply($status, '', null, null, $this->secrets($request));
            }
        }
        $header = static fn (string $name): ?string => $response->hasHeader($name) ? $response->getHeaderLine($name) : null;
        try {
            $stream = $response->getBody();
            if ($stream->isSeekable()) {
                $stream->rewind();
            }
            $content = $stream->getContents();
        } catch (\RuntimeException $error) {
            if (!self::finalWithoutBodyOrRedirect($response->getStatusCode())) {
                return new Failure(self::isTimeout($error), $error::class);
            }
            $content = '';
        }
        return new Reply(
            $response->getStatusCode(),
            $content,
            $header('Retry-After'),
            $header('X-Request-ID'),
            $this->secrets($request),
            $this->exactFieldSecrets($request),
        );
    }

    /**
     * A 402 or 429 is acted on by its status even without its body: a repeat
     * after a 402 could become a paid task once money is there, and one inside
     * the limit window only meets the same limit. A 3xx redirect is never
     * followed and must fail immediately instead of retrying as a connection error.
     */
    private static function finalWithoutBody(int $status): bool
    {
        return $status === 402 || $status === 429;
    }

    private static function finalWithoutBodyOrRedirect(int $status): bool
    {
        return self::finalWithoutBody($status) || ($status >= 300 && $status < 400);
    }

    /** Sleeps `$pause` seconds, or throws when there is no pause or it does not fit the deadline. */
    public function pauseOrThrow(SkipCapException $error, ?float $pause, ?float $deadline, ?string $taskId): void
    {
        if ($pause === null) {
            throw $error;
        }
        if ($deadline !== null && $this->clock->now() + $pause >= $deadline) {
            throw new DeadlineExceededException($taskId, $error);
        }
        $this->clock->sleep($pause);
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['baseUrl' => self::redactedBaseUrl($this->baseUrl)];
    }

    private static function redactedBaseUrl(string $baseUrl): string
    {
        $parts = parse_url($baseUrl);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return $baseUrl;
        }
        $port = isset($parts['port']) ? ':' . $parts['port'] : '';
        $path = $parts['path'] ?? '';
        $query = isset($parts['query']) ? '?' . $parts['query'] : '';
        $fragment = isset($parts['fragment']) ? '#' . $parts['fragment'] : '';

        return "{$parts['scheme']}://{$parts['host']}{$port}{$path}{$query}{$fragment}";
    }

    /**
     * Secret values derived from a request body so subsequent GET /api/result
     * polling keeps redacting echoed secrets if the task fails asynchronously.
     *
     * @param array<string, mixed>|null $body
     * @return array{0: list<string>, 1: list<string>}
     */
    public function bodySecrets(#[\SensitiveParameter] ?array $body): array
    {
        if ($body === null) {
            return [[], []];
        }
        $proxy = Errors::fields(Errors::fields($body['options'] ?? null)['proxy'] ?? null);
        $login = is_string($proxy['login'] ?? null) ? $proxy['login'] : '';
        $password = is_string($proxy['password'] ?? null) ? $proxy['password'] : '';
        $candidates = [];
        if ($login !== '' && $password !== '') {
            array_push($candidates, "{$login}:{$password}", $password, $login);
        }
        if (($body['type'] ?? null) === 'akamai_web') {
            foreach (Errors::fields($body['cookies'] ?? null) as $cookieValue) {
                if (is_string($cookieValue) && $cookieValue !== '') {
                    $candidates[] = $cookieValue;
                }
            }
            $material = Errors::fields($body['material'] ?? null);
            foreach (['abck', 'bmsz', 'sbsd_o', 'uuid', 'context', 'sec_cpt_cookie'] as $field) {
                $value = $material[$field] ?? null;
                if (is_string($value) && $value !== '') {
                    $candidates[] = $value;
                }
            }
            $challenge = Errors::fields($material['sec_cpt_challenge'] ?? null);
            foreach (['token', 'nonce'] as $field) {
                $value = $challenge[$field] ?? null;
                if (is_string($value) && $value !== '') {
                    $candidates[] = $value;
                }
            }
            $overrides = $material['xhr_overrides'] ?? null;
            if (is_array($overrides)) {
                foreach ($overrides as $ov) {
                    $urlContains = Errors::fields($ov)['url_contains'] ?? null;
                    if (is_string($urlContains) && $urlContains !== '') {
                        $candidates[] = $urlContains;
                    }
                }
            }
        }

        return [
            self::expandFreeTextSecrets($candidates),
            array_values(array_unique($candidates)),
        ];
    }

    /**
     * @param list<string> $candidates
     * @return list<string>
     */
    private static function expandFreeTextSecrets(#[\SensitiveParameter] array $candidates): array
    {
        $secrets = [];
        foreach ($candidates as $secret) {
            // UTF-8 code points: every byte except the continuation bytes.
            if (strlen($secret) - preg_match_all('/[\x80-\xBF]/', $secret) >= 8) {
                $secrets[] = $secret;
                foreach ([0, JSON_HEX_TAG | JSON_HEX_AMP, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE] as $flags) {
                    try {
                        $encoded = json_encode($secret, JSON_THROW_ON_ERROR | $flags);
                        $secrets[] = substr($encoded, 1, -1);
                    } catch (\JsonException) {
                    }
                }
            }
        }

        $secrets = array_values(array_unique($secrets));
        usort($secrets, static fn (string $a, string $b): int => strlen($b) <=> strlen($a) ?: strcmp($a, $b));

        return $secrets;
    }

    /**
     * The API key and the login and password of the task proxy, also as they
     * look inside JSON. Values shorter than 8 code points would match ordinary
     * text, so they are left alone.
     *
     * @return list<string>
     */
    private function secrets(#[\SensitiveParameter] Request $request): array
    {
        [$bodySecrets] = $this->bodySecrets($request->body);

        $merged = array_values(array_unique(array_merge(
            self::expandFreeTextSecrets([$this->apiKey]),
            $request->secrets,
            $bodySecrets,
        )));
        usort($merged, static fn (string $a, string $b): int => strlen($b) <=> strlen($a) ?: strcmp($a, $b));

        return $merged;
    }

    /**
     * Non-empty proxy credentials and API key of any length, redacted when
     * echoed under explicit JSON credential fields (`password`, `login`, etc.).
     *
     * @return list<string>
     */
    private function exactFieldSecrets(#[\SensitiveParameter] Request $request): array
    {
        [, $bodyExact] = $this->bodySecrets($request->body);
        $values = $this->apiKey !== '' ? [$this->apiKey] : [];

        return array_values(array_unique(array_merge(
            $values,
            $request->exactFieldSecrets,
            $bodyExact,
        )));
    }

    // PSR-18 has no exception type for a timeout; the HTTP clients name it in
    // the message ("Operation timed out", "Idle timeout reached", "Max duration").
    private static function isTimeout(\Throwable $error): bool
    {
        return preg_match('/timed? ?out|max duration/i', $error->getMessage()) === 1;
    }
}
