<?php

declare(strict_types=1);

namespace SkipCap;

use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\Psr18ClientDiscovery;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use SkipCap\Exception\SkipCapException;
use SkipCap\Internal\Duration;
use SkipCap\Internal\Flow;
use SkipCap\Internal\Http;
use SkipCap\Internal\SystemClock;

/**
 * Client of the SkipCap API.
 *
 * Every kind method and `solve()` throw TaskFailedException when the task is
 * not solved, DeadlineExceededException when the deadline passes first, and
 * the other SkipCapException subclasses when a request fails.
 */
final class SkipCap
{
    public const VERSION = '0.4.1';
    public const DEFAULT_BASE_URL = 'https://api.skipcap.io';

    private readonly Flow $flow;

    /**
     * @param string|null                  $apiKey         default: the SKIPCAP_API_KEY environment variable
     * @param string|null                  $baseUrl        default: SKIPCAP_BASE_URL, then https://api.skipcap.io
     * @param int                          $attempts       how many tasks `solve()` may send when a task fails
     *                                                     for a reason that a new task can fix; 1 sends one
     * @param bool                         $idempotency    send an Idempotency-Key with every new task, so that
     *                                                     a repeated request cannot create a second task
     * @param ClientInterface|null         $httpClient     your own PSR-18 client: its timeouts, proxy, TLS and
     *                                                     redirect policy apply; default: a discovered one
     * @param float                        $httpTimeout    the total request timeout set on the HTTP client, in
     *                                                     seconds, at least 10; the API is asked to answer
     *                                                     waiting requests 5 s before it
     * @param RequestFactoryInterface|null $requestFactory default: a discovered PSR-17 factory
     * @param StreamFactoryInterface|null  $streamFactory  default: a discovered PSR-17 factory
     * @param Clock|null                   $clock          default: the system clock
     */
    public function __construct(
        #[\SensitiveParameter] ?string $apiKey = null,
        ?string $baseUrl = null,
        ?Deadlines $deadlines = null,
        int $attempts = 2,
        bool $idempotency = true,
        ?ClientInterface $httpClient = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
        ?Clock $clock = null,
        float $httpTimeout = 75.0,
    ) {
        $apiKey = self::option($apiKey, 'SKIPCAP_API_KEY');
        if ($apiKey === null || $apiKey === '') {
            throw new SkipCapException('no API key: pass apiKey or set SKIPCAP_API_KEY');
        }
        if ($attempts < 1) {
            throw new \InvalidArgumentException('attempts must be at least 1');
        }
        Duration::check($httpTimeout, 'httpTimeout', min: 10.0);
        $resolvedBaseUrl = self::checkBaseUrl(self::option($baseUrl, 'SKIPCAP_BASE_URL') ?? self::DEFAULT_BASE_URL);
        $http = new Http(
            $httpClient ?? self::defaultHttpClient($httpTimeout),
            $requestFactory ?? Psr17FactoryDiscovery::findRequestFactory(),
            $streamFactory ?? Psr17FactoryDiscovery::findStreamFactory(),
            $apiKey,
            $resolvedBaseUrl,
            'skipcap-php/' . self::VERSION,
            $clock ?? new SystemClock(),
        );
        $this->flow = new Flow($http, $deadlines ?? new Deadlines(), $attempts, $idempotency, $httpTimeout);
    }

    /**
     * Read the text in an image. See {@see ImageTask}.
     *
     * @param string|null $image bytes of the image
     */
    public function image(
        #[\SensitiveParameter] ?string $image = null,
        ?string $imagePath = null,
        #[\SensitiveParameter] ?string $imageBase64 = null,
        ?bool $caseSensitive = null,
        ?int $numeric = null,
        ?bool $phrase = null,
        ?bool $calc = null,
        ?string $instructions = null,
        ?string $language = null,
        ?float $deadline = null,
        ?int $attempts = null,
        ?string $idempotencyKey = null,
    ): Solution {
        $task = new ImageTask($image, $imagePath, $imageBase64, $caseSensitive, $numeric, $phrase, $calc, $instructions, $language);

        return $this->solve($task, $deadline, $attempts, $idempotencyKey);
    }

    /** Answer a question given as text. See {@see TextTask}. */
    public function text(
        string $text,
        ?bool $caseSensitive = null,
        ?int $numeric = null,
        ?bool $phrase = null,
        ?bool $calc = null,
        ?string $instructions = null,
        ?string $language = null,
        ?float $deadline = null,
        ?int $attempts = null,
        ?string $idempotencyKey = null,
    ): Solution {
        $task = new TextTask($text, $caseSensitive, $numeric, $phrase, $calc, $instructions, $language);

        return $this->solve($task, $deadline, $attempts, $idempotencyKey);
    }

    /** Select the matching tiles of a grid image. See {@see GridTask}. */
    public function grid(
        #[\SensitiveParameter] ?string $image = null,
        ?string $imagePath = null,
        #[\SensitiveParameter] ?string $imageBase64 = null,
        ?string $instructions = null,
        ?int $rows = null,
        ?int $cols = null,
        ?string $language = null,
        ?float $deadline = null,
        ?int $attempts = null,
        ?string $idempotencyKey = null,
    ): Solution {
        $task = new GridTask($image, $imagePath, $imageBase64, $instructions, $rows, $cols, $language);

        return $this->solve($task, $deadline, $attempts, $idempotencyKey);
    }

    /** Get a reCAPTCHA v2 token. See {@see RecaptchaV2Task}. */
    public function recaptchaV2(
        string $siteKey,
        string $pageUrl,
        #[\SensitiveParameter] ?TaskProxy $taskProxy = null,
        ?float $deadline = null,
        ?int $attempts = null,
        ?string $idempotencyKey = null,
    ): Solution {
        return $this->solve(new RecaptchaV2Task($siteKey, $pageUrl, $taskProxy), $deadline, $attempts, $idempotencyKey);
    }

    /** Get a reCAPTCHA v3 token. See {@see RecaptchaV3Task}. */
    public function recaptchaV3(
        string $siteKey,
        string $pageUrl,
        string $action,
        ?float $deadline = null,
        ?int $attempts = null,
        ?string $idempotencyKey = null,
    ): Solution {
        return $this->solve(new RecaptchaV3Task($siteKey, $pageUrl, $action), $deadline, $attempts, $idempotencyKey);
    }

    /** Get a Turnstile token, also for a challenge page. See {@see TurnstileTask}. */
    public function turnstile(
        string $siteKey,
        string $pageUrl,
        ?string $action = null,
        ?string $data = null,
        ?string $pageData = null,
        ?string $userAgent = null,
        #[\SensitiveParameter] ?TaskProxy $taskProxy = null,
        ?float $deadline = null,
        ?int $attempts = null,
        ?string $idempotencyKey = null,
    ): Solution {
        $task = new TurnstileTask($siteKey, $pageUrl, $action, $data, $pageData, $userAgent, $taskProxy);

        return $this->solve($task, $deadline, $attempts, $idempotencyKey);
    }

    /** Get an AWS WAF token. See {@see AwsWafTask}. */
    public function awsWaf(
        #[\SensitiveParameter] AwsWafTask $task,
        ?float $deadline = null,
        ?int $attempts = null,
        ?string $idempotencyKey = null,
    ): Solution {
        return $this->solve($task, $deadline, $attempts, $idempotencyKey);
    }

    /** Get an hCaptcha token. See {@see HCaptchaTask}. */
    public function hcaptcha(
        #[\SensitiveParameter] HCaptchaTask $task,
        ?float $deadline = null,
        ?int $attempts = null,
        ?string $idempotencyKey = null,
    ): Solution {
        return $this->solve($task, $deadline, $attempts, $idempotencyKey);
    }

    /** Generate an Akamai Web challenge payload. See {@see AkamaiWebTask}. */
    public function akamaiWeb(
        #[\SensitiveParameter] AkamaiWebTask $task,
        ?float $deadline = null,
        ?int $attempts = null,
        ?string $idempotencyKey = null,
    ): Solution {
        return $this->solve($task, $deadline, $attempts, $idempotencyKey);
    }

    /**
     * Solve a task of any kind in one call and return its Solution.
     *
     * If the answer is not ready within the request, the client keeps waiting
     * for the same task until `$deadline` seconds pass. Your own
     * `$idempotencyKey` is sent unchanged and turns off new tasks after a
     * failed one.
     */
    public function solve(#[\SensitiveParameter] Task $task, ?float $deadline = null, ?int $attempts = null, ?string $idempotencyKey = null): Solution
    {
        return $this->flow->solve($task, $deadline, $attempts, $idempotencyKey);
    }

    /**
     * Create a task and return its task ID at once.
     *
     * Remembers task-bound secrets in a bounded in-memory ring of up to 1,024
     * recent task IDs on this client so subsequent polling and feedback calls
     * continue to redact them on error.
     */
    public function submit(#[\SensitiveParameter] Task $task, ?string $idempotencyKey = null): string
    {
        return $this->flow->submit($task, $idempotencyKey);
    }

    /**
     * The Solution of the task, or null while it is still being solved.
     *
     * With `$wait` (up to 60 seconds) the API answers as soon as the task
     * finishes, or after `$wait` seconds if it is still being solved.
     * Errors redact secrets from the API key and up to 1,024 recent task IDs
     * tracked by this client.
     */
    public function result(string $taskId, int $wait = 0): ?Solution
    {
        return $this->flow->result($taskId, $wait);
    }

    /**
     * Wait until the task finishes and return its Solution.
     *
     * Without `$interval` the API answers as soon as the task finishes; the
     * deadline is 300 s. With `$interval` the client asks every `$interval`
     * seconds instead; the deadline is 180 s.
     * Errors redact secrets from the API key and up to 1,024 recent task IDs
     * tracked by this client.
     */
    public function wait(string $taskId, ?float $interval = null, ?float $deadline = null): Solution
    {
        return $this->flow->wait($taskId, $interval, $deadline);
    }

    /**
     * Tell whether the answer worked on the target site.
     *
     * Send it within 5 minutes after the task is solved; a new report replaces
     * the previous one. The client never sends a report by itself.
     * Errors redact secrets from the API key and up to 1,024 recent task IDs
     * tracked by this client.
     *
     * @param 'good'|'bad' $result
     */
    public function report(string $taskId, string $result): void
    {
        $this->flow->report($taskId, $result);
    }

    /**
     * Read the balance of the account. It is free and creates no task.
     *
     * When the balance is too low for a task, the kind methods, `solve()` and
     * `submit()` throw InsufficientBalanceException.
     */
    public function balance(): Balance
    {
        return $this->flow->balance();
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return [];
    }

    private static function defaultHttpClient(float $httpTimeout): ClientInterface
    {
        $discovered = Psr18ClientDiscovery::find();
        if ($discovered::class === \GuzzleHttp\Client::class) {
            return new \GuzzleHttp\Client([
                'allow_redirects' => false,
                'connect_timeout' => 5.0,
                'timeout' => $httpTimeout,
                'http_errors' => false,
            ]);
        }
        $symfonyPsr18 = 'Symfony\\Component\\HttpClient\\Psr18Client';
        $symfonyFactory = 'Symfony\\Component\\HttpClient\\HttpClient';
        if ($discovered::class === $symfonyPsr18 && class_exists($symfonyPsr18) && class_exists($symfonyFactory)) {
            /** @var object $symfonyClient */
            $symfonyClient = $symfonyFactory::create([
                'max_redirects' => 0,
                'timeout' => $httpTimeout,
            ]);
            $client = new $symfonyPsr18($symfonyClient);
            if ($client instanceof ClientInterface) {
                return $client;
            }
        }

        return $discovered;
    }

    private static function checkBaseUrl(string $baseUrl): string
    {
        $parts = parse_url($baseUrl);
        $scheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';
        $host = is_array($parts) ? ($parts['host'] ?? '') : '';
        if ($parts === false || !in_array($scheme, ['http', 'https'], true) || $host === '' || preg_match('/[\s\x00-\x1F\x7F]/', $baseUrl) === 1) {
            throw new \InvalidArgumentException('baseUrl must be a valid http or https URL');
        }

        return rtrim($baseUrl, '/');
    }

    private static function option(?string $value, string $variable): ?string
    {
        if ($value !== null) {
            return $value;
        }
        $fromEnvironment = getenv($variable);

        return is_string($fromEnvironment) && $fromEnvironment !== '' ? $fromEnvironment : null;
    }
}
