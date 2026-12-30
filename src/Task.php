<?php

declare(strict_types=1);

namespace SkipCap;

/**
 * A task for `solve()` and `submit()`: one of ImageTask, TextTask, GridTask,
 * RecaptchaV2Task, RecaptchaV3Task, TurnstileTask, AwsWafTask and HCaptchaTask.
 */
interface Task
{
    /**
     * The JSON body of `POST /api/solve` and `POST /api/submit`.
     *
     * @internal
     *
     * @return array<string, mixed>
     */
    public function body(): array;
}
