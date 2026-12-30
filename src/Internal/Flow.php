<?php

declare(strict_types=1);

namespace SkipCap\Internal;

use SkipCap\AwsWafTask;
use SkipCap\Balance;
use SkipCap\Billing;
use SkipCap\Deadlines;
use SkipCap\Exception\ApiException;
use SkipCap\Exception\ConnectionException;
use SkipCap\Exception\DeadlineExceededException;
use SkipCap\Exception\TaskFailedException;
use SkipCap\GridTask;
use SkipCap\ImageTask;
use SkipCap\Solution;
use SkipCap\Task;
use SkipCap\TextTask;
use SkipCap\TurnstileTask;

/** @internal What the client does for each public method. */
final class Flow
{
    public function __construct(
        private readonly Http $http,
        private readonly Deadlines $deadlines,
        private readonly int $attempts,
        private readonly bool $idempotency,
        private readonly float $httpTimeout,
    ) {
    }

    public function solve(#[\SensitiveParameter] Task $task, ?float $deadline, ?int $attempts, ?string $idempotencyKey): Solution
    {
        $quick = $task instanceof ImageTask || $task instanceof TextTask || $task instanceof GridTask;
        $end = $this->end($deadline, $quick ? $this->deadlines->quick : $this->deadlines->token);
        $attempts ??= $this->attempts;
        if ($attempts < 1) {
            throw new \InvalidArgumentException('attempts must be at least 1');
        }
        // A new task needs a new key, a key given by the caller is never
        // replaced, and challenge parameters are good for one try.
        if (
            $idempotencyKey !== null
            || ($task instanceof TurnstileTask && $task->pageData !== null && $task->pageData !== '')
            || ($task instanceof AwsWafTask && $task->hasChallengeParams())
        ) {
            $attempts = 1;
        }
        // Reading the image file counts towards the deadline: it started above.
        $body = $task->body();
        for ($attempt = 1; ; ++$attempt) {
            try {
                return $this->solveOnce($body, $idempotencyKey ?? $this->newKey(), $end);
            } catch (TaskFailedException $failure) {
                if ($attempt >= $attempts || !in_array($failure->errorCode, Retry::RESEND_CODES, true)) {
                    throw $failure;
                }
                if ($this->now() + Retry::RESEND_PAUSE >= $end) {
                    throw new DeadlineExceededException($failure->taskId, $failure);
                }
            }
            $this->http->clock->sleep(Retry::RESEND_PAUSE);
        }
    }

    public function submit(#[\SensitiveParameter] Task $task, ?string $idempotencyKey): string
    {
        $key = $idempotencyKey ?? $this->newKey();
        $reply = $this->http->call(new Request('POST', '/api/submit', body: $task->body(), idempotencyKey: $key), safe: $key !== null);
        $taskId = Errors::fields(Errors::decode($reply->content))['task_id'] ?? null;
        if (!is_string($taskId) || $taskId === '') {
            throw Errors::unexpected($reply);
        }

        return $taskId;
    }

    public function result(string $taskId, int $wait): ?Solution
    {
        if ($wait < 0 || $wait > Retry::MAX_WAIT) {
            throw new \InvalidArgumentException('wait must be from 0 to ' . Retry::MAX_WAIT . ' seconds');
        }
        $query = ['task_id' => $taskId];
        if ($wait > 0) {
            $query['wait'] = (string) $wait;
        }

        $reply = $this->http->call(new Request('GET', '/api/result', $query), safe: true, taskId: $taskId);

        return self::taskState($reply, $taskId)[1];
    }

    public function wait(string $taskId, ?float $interval, ?float $deadline): Solution
    {
        if ($interval === null) {
            return $this->longPoll($taskId, $this->end($deadline, $this->deadlines->token));
        }
        Duration::check($interval, 'interval', orEqual: false);

        return $this->poll($taskId, $interval, $this->end($deadline, $this->deadlines->poll));
    }

    public function report(string $taskId, string $result): void
    {
        if ($result !== 'good' && $result !== 'bad') {
            throw new \InvalidArgumentException('result must be "good" or "bad"');
        }
        $this->http->call(new Request('POST', '/api/report', body: ['task_id' => $taskId, 'result' => $result]), safe: true, taskId: $taskId);
    }

    public function balance(): Balance
    {
        $reply = $this->http->call(new Request('GET', '/api/balance'), safe: true);
        $balance = self::balanceOf(Errors::decode($reply->content));
        if ($balance === null) {
            throw Errors::unexpected($reply);
        }

        return $balance;
    }

    /** Null when the answer is not a balance. */
    private static function balanceOf(mixed $value): ?Balance
    {
        if (!is_array($value)) {
            return null;
        }
        $body = Errors::fields($value);
        $limited = $body['limited'] ?? null;
        // Sums in another currency would be misread as dollars.
        if (($body['currency'] ?? null) !== 'USD' || !is_bool($limited)) {
            return null;
        }
        if (!$limited) {
            return new Balance(false);
        }
        $sums = [];
        foreach (['real', 'bonus', 'frozen', 'available'] as $name) {
            $sum = $body[$name] ?? null;
            if (!self::isSum($sum)) {
                return null;
            }
            $sums[] = $sum;
        }
        $expiresAt = $body['bonus_expires_at'] ?? null;
        $expiring = $body['bonus_expiring'] ?? null;
        if ($expiresAt === null && $expiring === null) {
            return new Balance(true, $sums[0], $sums[1], $sums[2], $sums[3]);
        }
        // The expiry and its sum come together, or neither does.
        if (!self::isTime($expiresAt) || !self::isSum($expiring)) {
            return null;
        }

        return new Balance(true, $sums[0], $sums[1], $sums[2], $sums[3], $expiresAt, $expiring);
    }

    /**
     * The shape and the ranges of an RFC 3339 time, the same rule in every SDK:
     * no calendar check (2027-02-30 passes) and no local time zone.
     *
     * @phpstan-assert-if-true string $value
     */
    private static function isTime(mixed $value): bool
    {
        return is_string($value) && preg_match(
            '/^[0-9]{4}-(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])T([01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9](\.[0-9]+)?(Z|[+-]([01][0-9]|2[0-3]):[0-5][0-9])\z/',
            $value,
        ) === 1;
    }

    /** @phpstan-assert-if-true string $value */
    private static function isSum(mixed $value): bool
    {
        // \z: a trailing newline does not make a sum.
        return is_string($value) && preg_match('/^[0-9]+\.[0-9]{4}\z/', $value) === 1;
    }

    /** @param array<string, mixed> $body */
    private function solveOnce(#[\SensitiveParameter] array $body, ?string $key, float $end): Solution
    {
        $reply = $this->http->call(
            new Request('POST', '/api/solve', body: $body, idempotencyKey: $key),
            safe: $key !== null,
            deadline: $end,
            acceptSolveTimeout: true,
        );
        $taskId = Retry::solveTimeoutTask($reply);
        if ($taskId === null) {
            [$taskId, $solution] = self::taskState($reply, null);
            if ($solution !== null) {
                return $solution;
            }
        }

        // The server stopped waiting; the same task is waited for, not a new one.
        return $this->longPoll($taskId, $end);
    }

    /** GET /api/result?wait=… until the task finishes; temporary failures do not end the wait. */
    private function longPoll(string $taskId, float $end): Solution
    {
        $retry = 0;
        $lastError = null;
        while (true) {
            $remaining = $end - $this->now();
            if ($remaining < 1) {
                throw new DeadlineExceededException($taskId, $lastError);
            }
            // The HTTP client must not give up before the API answers.
            $wait = min(Retry::MAX_WAIT, (int) floor($remaining), (int) floor($this->httpTimeout - 5));
            $request = new Request('GET', '/api/result', ['task_id' => $taskId, 'wait' => (string) $wait]);
            $outcome = $this->http->exchange($request);
            if ($outcome instanceof Reply && $outcome->ok()) {
                $solution = self::taskState($outcome, $taskId)[1];
                if ($solution !== null) {
                    return $solution;
                }
                [$retry, $lastError] = [0, null];
                continue;
            }
            $lastError = $outcome instanceof Reply ? Errors::api($outcome) : Errors::connection($request, $outcome);
            if (!Retry::keepsWaiting($outcome)) {
                throw $lastError;
            }
            // A Retry-After above the cap is waited for as long as the cap.
            $pause = Retry::pause($outcome, $retry) ?? Retry::MAX_RETRY_AFTER;
            if ($this->now() + $pause >= $end) {
                throw new DeadlineExceededException($taskId, $lastError);
            }
            $this->http->clock->sleep($pause);
            ++$retry;
        }
    }

    /**
     * GET /api/result every `$interval` seconds until the task finishes, or
     * longer when the last answer asked for a longer pause.
     */
    private function poll(string $taskId, float $interval, float $end): Solution
    {
        while (true) {
            $lastError = null;
            try {
                $reply = $this->http->call(new Request('GET', '/api/result', ['task_id' => $taskId]), safe: true, deadline: $end, taskId: $taskId);
                $solution = self::taskState($reply, $taskId)[1];
                if ($solution !== null) {
                    return $solution;
                }
            } catch (ApiException|ConnectionException $error) {
                if (!Retry::pollAgain($error)) {
                    throw $error;
                }
                $lastError = $error;
            }
            $pause = max($interval, $lastError === null ? 0.0 : Retry::askedPause($lastError));
            if ($this->now() + $pause >= $end) {
                throw new DeadlineExceededException($taskId, $lastError);
            }
            $this->http->clock->sleep($pause);
        }
    }

    /**
     * The task_id and the Solution of a task result; no Solution while processing.
     *
     * `processing` without a task_id belongs to `$requested`, the task asked about.
     *
     * @return array{string, ?Solution}
     */
    private static function taskState(#[\SensitiveParameter] Reply $reply, ?string $requested): array
    {
        $body = Errors::fields(Errors::decode($reply->content));
        $taskId = $body['task_id'] ?? null;
        $status = $body['status'] ?? null;
        if ($status === 'processing' && $requested !== null && ($taskId === null || $taskId === '')) {
            return [$requested, null];
        }
        if (!is_string($taskId) || $taskId === '') {
            throw Errors::unexpected($reply);
        }
        if ($status === 'processing') {
            return [$taskId, null];
        }
        $metadata = Errors::fields($body['metadata'] ?? null);
        $answer = $body['answer'] ?? null;
        if ($status === 'completed' && is_string($answer)) {
            $solveTime = $metadata['solve_time_ms'] ?? null;
            $userAgent = $metadata['user_agent'] ?? null;
            $respKey = $metadata['resp_key'] ?? null;

            return [$taskId, new Solution(
                $taskId,
                $answer,
                is_int($solveTime) ? $solveTime : null,
                is_string($userAgent) ? $userAgent : null,
                $reply->requestId,
                $metadata,
                self::billing($body['billing'] ?? null),
                is_string($respKey) ? $respKey : null,
            )];
        }
        $error = Errors::fields($body['error'] ?? null);
        $code = $error['code'] ?? null;
        $message = $error['message'] ?? null;
        if ($status === 'failed' && is_string($code)) {
            // Every CAPTCHA task fails with solver_error; the message names the reason.
            if ($code === 'solver_error' && is_string($message) && $message !== '') {
                $code = $message;
            }
            throw new TaskFailedException($taskId, $code, self::billing($body['billing'] ?? null));
        }
        throw Errors::unexpected($reply);
    }

    /** Null when billing is missing or malformed; a reason that is not a string is left out. */
    private static function billing(mixed $value): ?Billing
    {
        $billing = Errors::fields($value);
        $charged = $billing['charged'] ?? null;
        if (!is_bool($charged)) {
            return null;
        }
        $reason = $billing['reason'] ?? null;

        return new Billing($charged, is_string($reason) ? $reason : null);
    }

    private function newKey(): ?string
    {
        if (!$this->idempotency) {
            return null;
        }
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    /** The end of a call that starts now. */
    private function end(?float $deadline, float $default): float
    {
        return $this->now() + ($deadline === null ? $default : Duration::check($deadline, 'deadline'));
    }

    private function now(): float
    {
        return $this->http->clock->now();
    }
}
