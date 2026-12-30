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
            if ($attached instanceof ResponseInterface && self::finalWithoutBody($attached->getStatusCode())) {
                $response = $attached;
            } else {
                $context = method_exists($error, 'getHandlerContext') ? $error->getHandlerContext() : null;
                $status = is_array($context) ? ($context['http_code'] ?? null) : null;
                if (!is_int($status) || !self::finalWithoutBody($status)) {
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
            if (!self::finalWithoutBody($response->getStatusCode())) {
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
     * the limit window only meets the same limit.
     */
    private static function finalWithoutBody(int $status): bool
    {
        return $status === 402 || $status === 429;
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
     * The API key and the login and password of the task proxy, also as they
     * look inside JSON. Values shorter than 8 code points would match ordinary
     * text, so they are left alone.
     *
     * @return list<string>
     */
    private function secrets(#[\SensitiveParameter] Request $request): array
    {
        $proxy = Errors::fields(Errors::fields($request->body['options'] ?? null)['proxy'] ?? null);
        $login = is_string($proxy['login'] ?? null) ? $proxy['login'] : '';
        $password = is_string($proxy['password'] ?? null) ? $proxy['password'] : '';
        $candidates = [$this->apiKey];
        if ($login !== '' && $password !== '') {
            array_push($candidates, "{$login}:{$password}", $password, $login);
        }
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

        return array_values(array_unique($secrets));
    }

    /**
     * Non-empty proxy credentials and API key of any length, redacted when
     * echoed under explicit JSON credential fields (`password`, `login`, etc.).
     *
     * @return list<string>
     */
    private function exactFieldSecrets(#[\SensitiveParameter] Request $request): array
    {
        $proxy = Errors::fields(Errors::fields($request->body['options'] ?? null)['proxy'] ?? null);
        $login = is_string($proxy['login'] ?? null) ? $proxy['login'] : '';
        $password = is_string($proxy['password'] ?? null) ? $proxy['password'] : '';
        $values = [];
        foreach ([$this->apiKey, $password, $login] as $value) {
            if ($value !== '') {
                $values[] = $value;
            }
        }

        return array_values(array_unique($values));
    }

    // PSR-18 has no exception type for a timeout; the HTTP clients name it in
    // the message ("Operation timed out", "Idle timeout reached", "Max duration").
    private static function isTimeout(\Throwable $error): bool
    {
        return preg_match('/timed? ?out|max duration/i', $error->getMessage()) === 1;
    }
}
