<?php

declare(strict_types=1);

namespace SkipCap\Exception;

/** HTTP 402 `insufficient_balance`: the balance is too low for this task; top it up in the dashboard. */
class InsufficientBalanceException extends ApiException
{
}
