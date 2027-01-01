<?php

declare(strict_types=1);

namespace SkipCap;

use SkipCap\Internal\Duration;

/**
 * Deadlines of whole calls, in seconds, with every request and pause in them.
 *
 * If a deadline is shorter than the time the task needs, the task may still
 * finish after the call has given up; `result($taskId)` shows it.
 */
final readonly class Deadlines
{
    /**
     * @param float $quick `solve()` of image, text and grid tasks
     * @param float $token `solve()` of reCAPTCHA, Turnstile, AWS WAF, hCaptcha and Akamai Web tasks, and `wait()` without an interval
     * @param float $poll  `wait()` with an interval
     */
    public function __construct(
        public float $quick = 70.0,
        public float $token = 300.0,
        public float $poll = 180.0,
    ) {
        Duration::check($quick, 'quick');
        Duration::check($token, 'token');
        Duration::check($poll, 'poll');
    }
}
