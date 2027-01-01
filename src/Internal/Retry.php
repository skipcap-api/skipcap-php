<?php

declare(strict_types=1);

namespace SkipCap\Internal;

use SkipCap\ErrorCode;
use SkipCap\Exception\ApiException;
use SkipCap\Exception\ConnectionException;
use SkipCap\Exception\SkipCapException;

/** @internal The retry rules of the SDK. */
final class Retry
{
    public const MAX_RETRIES = 2;
    public const MAX_RETRY_AFTER = 120.0;
    public const RATE_LIMIT_PAUSE = 15.0;
    public const RESEND_PAUSE = 10.0;
    public const MAX_WAIT = 60;

    /** GET /api/result is asked again for the same task after these codes (they come with 429 and 500). */
    public const POLL_AGAIN_CODES = [ErrorCode::ERROR_RATE_LIMIT, ErrorCode::INTERNAL_ERROR, ErrorCode::UNKNOWN_STATUS];

    /** A new task is sent after a task failed with one of these codes. */
    public const RESEND_CODES = [
        ErrorCode::ERROR_CAPTCHA_UNSOLVABLE,
        ErrorCode::ERROR_TURNSTILE_TIMEOUT,
        ErrorCode::ERROR_INTERNAL_ERROR,
        ErrorCode::ERROR_NO_SLOT_AVAILABLE,
        ErrorCode::RUNTIME_FAILED,
        ErrorCode::SOLVER_DEADLINE_EXCEEDED,
    ];

    // No task was created, so these are safe to retry even without a key.
    private const RETRY_ON_503 = [ErrorCode::NO_SLOT_AVAILABLE, ErrorCode::QUOTA_UNAVAILABLE];
    private const RETRY_ON_5XX = [null, ErrorCode::INTERNAL_ERROR, ErrorCode::UNKNOWN_STATUS, ErrorCode::BALANCE_UNAVAILABLE];
    // A long wait for a task ends early only on these answers: the task keeps
    // being solved on the server whatever else happens to one request.
    private const ENDS_WAIT = [400, 401, 403, 404];

    /**
     * `$safe` requests cannot create a second task. PSR-18 does not tell
     * whether a failed request reached the API, so an unsafe one is not sent
     * again after a failure without an answer.
     */
    public static function retryable(Request $request, Reply|Failure $outcome, bool $safe): bool
    {
        if ($outcome instanceof Failure) {
            return $safe;
        }
        $hasKey = $request->idempotencyKey !== null;
        [$code] = Errors::code($outcome);
        if ($outcome->status === 429) {
            // A balance 429 whose body broke off is still the limit; its
            // Retry-After decides the repeat.
            $cut = $outcome->content === '' && $request->path === '/api/balance';
            return $code === ErrorCode::ERROR_RATE_LIMIT || $cut;
        }
        if ($outcome->status === 503 && in_array($code, self::RETRY_ON_503, true)) {
            return true;
        }
        if ($outcome->status === 503 && $code === ErrorCode::IDEMPOTENCY_UNAVAILABLE) {
            return $hasKey;
        }

        return $safe && $outcome->status >= 500 && in_array($code, self::RETRY_ON_5XX, true);
    }

    /**
     * The balance limit is counted per minute, so a repeat without a
     * Retry-After of the API would only be refused again.
     */
    public static function balanceLimited(Request $request, Reply|Failure $outcome): bool
    {
        return $request->path === '/api/balance' && $outcome instanceof Reply
            && $outcome->status === 429 && self::retryAfter($outcome) === null;
    }

    /** Seconds of `Retry-After`: below 0 is 0, anything but a finite number is absent. */
    public static function retryAfter(Reply $reply): ?float
    {
        $value = trim($reply->retryAfter ?? '');
        if (!is_numeric($value) || !is_finite((float) $value)) {
            return null;
        }

        return max(0.0, (float) $value);
    }

    /** Seconds before the next retry, or null when the API says not to retry. */
    public static function pause(Reply|Failure $outcome, int $retry): ?float
    {
        if ($outcome instanceof Reply) {
            $seconds = self::retryAfter($outcome);
            if ($seconds !== null) {
                return $seconds <= self::MAX_RETRY_AFTER ? $seconds : null;
            }
            if ($outcome->status === 429 && Errors::code($outcome)[0] === ErrorCode::ERROR_RATE_LIMIT) {
                return self::RATE_LIMIT_PAUSE;
            }
        }
        $shorten = random_int(0, 1_000_000) / 1_000_000 * 0.25;

        return min(0.5 * 2 ** min($retry, 4), 8.0) * (1 - $shorten);
    }

    /** The pause the last answer asked for before interval polling asks again, capped. */
    public static function askedPause(SkipCapException $error): float
    {
        if (!$error instanceof ApiException) {
            return 0.0;
        }
        $seconds = $error->retryAfter;
        if ($seconds === null && $error->status === 429 && $error->errorCode === ErrorCode::ERROR_RATE_LIMIT) {
            $seconds = self::RATE_LIMIT_PAUSE;
        }

        return min($seconds ?? 0.0, self::MAX_RETRY_AFTER);
    }

    /** A long wait goes on after this outcome: the task keeps being solved on the server. */
    public static function keepsWaiting(Reply|Failure $outcome): bool
    {
        if ($outcome instanceof Failure) {
            return true;
        }
        if (in_array($outcome->status, self::ENDS_WAIT, true)) {
            return false;
        }

        return self::transient($outcome->status, Errors::code($outcome)[0]);
    }

    /** Interval polling goes on after this error, even when the retries of one request are used up. */
    public static function pollAgain(SkipCapException $error): bool
    {
        return $error instanceof ConnectionException
            || ($error instanceof ApiException && self::transient($error->status, $error->errorCode));
    }

    /** The task_id of a 504 `solve_timeout` answer of POST /api/solve. */
    public static function solveTimeoutTask(Reply $reply): ?string
    {
        if ($reply->status !== 504 || Errors::code($reply)[0] !== ErrorCode::SOLVE_TIMEOUT) {
            return null;
        }
        $taskId = Errors::fields(Errors::decode($reply->content))['task_id'] ?? null;

        return is_string($taskId) && $taskId !== '' ? $taskId : null;
    }

    /** Any outcome that is a temporary failure, whether or not this request may be retried. */
    public static function temporary(Reply|Failure $outcome): bool
    {
        return $outcome instanceof Failure || self::transient($outcome->status, Errors::code($outcome)[0]);
    }

    // Any 5xx and any 429, with a code or without, except quota_exceeded.
    private static function transient(int $status, ?string $code): bool
    {
        return $status >= 500 || ($status === 429 && $code !== ErrorCode::QUOTA_EXCEEDED);
    }

    private function __construct()
    {
    }
}
