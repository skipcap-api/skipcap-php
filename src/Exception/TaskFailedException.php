<?php

declare(strict_types=1);

namespace SkipCap\Exception;

use SkipCap\AkamaiFailure;
use SkipCap\Billing;

/**
 * The task finished without an answer; `$errorCode` says why. `$billing` says
 * whether the task was charged; it is null when the API did not say.
 */
class TaskFailedException extends SkipCapException
{
    public function __construct(
        public readonly string $taskId,
        public readonly string $errorCode,
        public readonly ?Billing $billing = null,
        public readonly ?AkamaiFailure $akamaiFailure = null,
    ) {
        // The code comes from the server: only a plain code goes into the message.
        $shown = preg_match('/^[A-Za-z0-9_.:-]{1,100}$/', $errorCode) === 1 ? $errorCode : 'unrecognized reason';
        parent::__construct("task {$taskId} failed: {$shown}");
    }
}
