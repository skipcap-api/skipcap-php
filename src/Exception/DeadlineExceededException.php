<?php

declare(strict_types=1);

namespace SkipCap\Exception;

/**
 * The task did not finish before the deadline of the call.
 *
 * `$taskId` is null when the deadline passed before the API returned one. The
 * task may still finish later; `result($taskId)` shows it. The previous
 * exception is the last error while waiting, if any.
 */
class DeadlineExceededException extends SkipCapException
{
    public function __construct(
        public readonly ?string $taskId,
        ?\Throwable $previous = null,
    ) {
        $subject = $taskId === null ? 'the task' : "task {$taskId}";
        parent::__construct("{$subject} did not finish before the deadline", 0, $previous);
    }
}
