<?php

declare(strict_types=1);

namespace SkipCap\Internal;

use SkipCap\ErrorCode;
use SkipCap\Exception\ApiException;
use SkipCap\Exception\AuthenticationException;
use SkipCap\Exception\ConnectionException;
use SkipCap\Exception\InsufficientBalanceException;
use SkipCap\Exception\InvalidRequestException;
use SkipCap\Exception\NotFoundException;
use SkipCap\Exception\QuotaExceededException;
use SkipCap\Exception\RateLimitException;
use SkipCap\Exception\ServerException;
use SkipCap\Exception\TimeoutException;

/** @internal Parsing of API answers into exceptions. */
final class Errors
{
    public const UNEXPECTED = 'unexpected response';
    private const REDACTED = '[redacted]';

    public static function decode(string $content): mixed
    {
        try {
            return json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
    }

    /** @return array<string, mixed> */
    public static function fields(mixed $value): array
    {
        /** @var array<string, mixed> */
        return is_array($value) ? $value : [];
    }

    /** @return array{?string, string} the code and the message of an error answer */
    public static function code(#[\SensitiveParameter] Reply $reply): array
    {
        $body = self::fields(self::decode($reply->content));
        $error = self::fields($body['error'] ?? null);
        $code = $error['code'] ?? null;
        $message = $error['message'] ?? null;
        $message = is_string($message) ? $message : '';
        if (is_string($code)) {
            return [$code, $message];
        }
        // Too many requests also comes as plain text or as {"status":0,"request":...}.
        $request = $body['request'] ?? null;
        if (is_string($request) && ($body['status'] ?? null) === 0) {
            return [$request, $message];
        }
        if (trim($reply->content) === ErrorCode::ERROR_RATE_LIMIT) {
            return [ErrorCode::ERROR_RATE_LIMIT, $message];
        }

        return [null, $message];
    }

    /** The exception class follows the status and, where it matters, the code too. */
    public static function api(#[\SensitiveParameter] Reply $reply, ?string $message = null): ApiException
    {
        [$code, $serverMessage] = self::code($reply);
        $status = $reply->status;
        if ($code === null && $status === 402) {
            $code = ErrorCode::INSUFFICIENT_BALANCE;
        }
        $class = match (true) {
            $status >= 500 => ServerException::class,
            $status === 401 => AuthenticationException::class,
            $status === 429 && $code === ErrorCode::ERROR_RATE_LIMIT => RateLimitException::class,
            $status === 429 && $code === ErrorCode::QUOTA_EXCEEDED => QuotaExceededException::class,
            $status === 402 && $code === ErrorCode::INSUFFICIENT_BALANCE => InsufficientBalanceException::class,
            $status === 400, $status === 422,
            $status === 409 && $code === ErrorCode::IDEMPOTENCY_CONFLICT => InvalidRequestException::class,
            $status === 404 => NotFoundException::class,
            default => ApiException::class,
        };
        if ($status >= 300 && $status < 400) {
            // A redirect is never followed: the API does not send one.
            $message = self::UNEXPECTED;
        }
        // Only the copy kept for display is redacted; the code and task_id come as sent.
        $shown = str_replace($reply->secrets, self::REDACTED, $reply->content);
        $body = self::decode($shown);
        $taskId = self::fields(self::decode($reply->content))['task_id'] ?? null;
        if (is_array($body) && $taskId !== null) {
            $body['task_id'] = $taskId;
        }
        $serverMessage = str_replace($reply->secrets, self::REDACTED, $serverMessage);

        return new $class(
            $message ?? ($serverMessage !== '' ? $serverMessage : 'the API returned an error'),
            $status,
            $code,
            $reply->requestId,
            $body ?? $shown,
            Retry::retryAfter($reply),
        );
    }

    /** A 2xx answer of a shape the SDK does not know; its answer is not kept. */
    public static function unexpected(#[\SensitiveParameter] Reply $reply): ApiException
    {
        $body = self::decode($reply->content);
        if (is_array($body)) {
            unset($body['answer']);
            $reply = new Reply($reply->status, json_encode($body, JSON_THROW_ON_ERROR), $reply->retryAfter, $reply->requestId, $reply->secrets);
        }

        return self::api($reply, self::UNEXPECTED);
    }

    public static function connection(#[\SensitiveParameter] Request $request, Failure $failure): ConnectionException
    {
        $target = "{$request->method} {$request->path}";
        if ($failure->timeout) {
            return new TimeoutException("{$target} timed out");
        }

        return new ConnectionException("{$target} failed: {$failure->cause}");
    }

    private function __construct()
    {
    }
}
