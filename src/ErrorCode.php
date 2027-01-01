<?php

declare(strict_types=1);

namespace SkipCap;

/**
 * Error codes of the SkipCap API.
 *
 * `ApiException::$errorCode` and `TaskFailedException::$errorCode` hold one of
 * these strings. A code that is not listed here still comes through as a plain
 * string.
 */
final class ErrorCode
{
    // Access
    public const MISSING_AUTH = 'missing_auth';
    public const INVALID_AUTH_FORMAT = 'invalid_auth_format';
    public const INVALID_API_KEY = 'invalid_api_key';
    public const IP_NOT_ALLOWED = 'ip_not_allowed';
    public const INSUFFICIENT_SCOPE = 'insufficient_scope';

    // Request
    public const INVALID_JSON = 'invalid_json';
    public const MISSING_TYPE = 'missing_type';
    public const INVALID_TYPE = 'invalid_type';
    public const UNSUPPORTED_TYPE = 'unsupported_type';
    public const EMPTY_IMAGE = 'empty_image';
    public const EMPTY_TEXT = 'empty_text';
    public const INVALID_IMAGE = 'invalid_image';
    public const IMAGE_TOO_LARGE = 'image_too_large';
    public const MISSING_RECAPTCHA_PARAMS = 'missing_recaptcha_params';
    public const INVALID_RECAPTCHA_ACTION = 'invalid_recaptcha_action';
    public const INVALID_RECAPTCHA_PARAMS = 'invalid_recaptcha_params';
    public const INVALID_PAGE_URL = 'invalid_page_url';
    public const UNSUPPORTED_RECAPTCHA_OPTION = 'unsupported_recaptcha_option';
    public const MISSING_TURNSTILE_PARAMS = 'missing_turnstile_params';
    public const INVALID_TURNSTILE_PARAMS = 'invalid_turnstile_params';
    public const FORBIDDEN_TURNSTILE_DESTINATION = 'forbidden_turnstile_destination';
    public const INVALID_PARAMS = 'invalid_params';
    public const INVALID_PROXY = 'invalid_proxy';
    public const MISSING_TASK_ID = 'missing_task_id';
    public const INVALID_WAIT = 'invalid_wait';
    public const INVALID_IDEMPOTENCY_KEY = 'invalid_idempotency_key';
    public const IDEMPOTENCY_CONFLICT = 'idempotency_conflict';
    public const INVALID_REPORT_RESULT = 'invalid_report_result';
    public const MISSING_AKAMAI_PARAMS = 'missing_akamai_params';
    public const UNSUPPORTED_FLOW_FAMILY = 'unsupported_flow_family';
    public const ERROR_RECAPTCHA_PARAMS = 'ERROR_RECAPTCHA_PARAMS';
    public const ERROR_TURNSTILE_PARAMS = 'ERROR_TURNSTILE_PARAMS';

    // Task
    public const TASK_NOT_FOUND = 'task_not_found';
    public const SOLVE_TIMEOUT = 'solve_timeout';
    public const ERROR_CAPTCHA_UNSOLVABLE = 'ERROR_CAPTCHA_UNSOLVABLE';
    public const ERROR_TURNSTILE_TIMEOUT = 'ERROR_TURNSTILE_TIMEOUT';
    public const ERROR_BAD_PROXY = 'ERROR_BAD_PROXY';
    public const PROXY_UNREACHABLE = 'proxy_unreachable';
    public const ERROR_TURNSTILE_CHALLENGE_PARAMS_REQUIRED = 'ERROR_TURNSTILE_CHALLENGE_PARAMS_REQUIRED';
    public const TASK_NOT_COMPLETED = 'task_not_completed';
    public const REPORT_WINDOW_EXPIRED = 'report_window_expired';
    public const AKAMAI_ERROR = 'akamai_error';
    public const AKAMAI_CONTEXT_EXPIRED = 'akamai_context_expired';
    public const AKAMAI_CONTEXT_INVALID = 'akamai_context_invalid';
    public const AKAMAI_SCRIPT_UNAVAILABLE = 'akamai_script_unavailable';
    public const RUNTIME_FAILED = 'runtime_failed';
    public const SOLVER_DEADLINE_EXCEEDED = 'solver_deadline_exceeded';

    // Limits
    public const QUOTA_EXCEEDED = 'quota_exceeded';
    public const INSUFFICIENT_BALANCE = 'insufficient_balance';
    public const ERROR_RATE_LIMIT = 'ERROR_RATE_LIMIT';
    public const QUOTA_UNAVAILABLE = 'quota_unavailable';

    // Availability
    public const NO_SLOT_AVAILABLE = 'no_slot_available';
    public const IDEMPOTENCY_UNAVAILABLE = 'idempotency_unavailable';
    public const BALANCE_UNAVAILABLE = 'balance_unavailable';
    public const INTERNAL_ERROR = 'internal_error';
    public const UNKNOWN_STATUS = 'unknown_status';
    public const SOLVER_NOT_CONFIGURED = 'solver_not_configured';
    public const RECAPTCHA_NOT_CONFIGURED = 'recaptcha_not_configured';
    public const TURNSTILE_NOT_CONFIGURED = 'turnstile_not_configured';
    public const AWS_WAF_NOT_CONFIGURED = 'aws_waf_not_configured';
    public const HCAPTCHA_NOT_CONFIGURED = 'hcaptcha_not_configured';
    public const AKAMAI_NOT_CONFIGURED = 'akamai_not_configured';
    public const ERROR_NO_SLOT_AVAILABLE = 'ERROR_NO_SLOT_AVAILABLE';
    public const ERROR_INTERNAL_ERROR = 'ERROR_INTERNAL_ERROR';

    /** @return list<string> every code above */
    public static function all(): array
    {
        $codes = [];
        foreach ((new \ReflectionClass(self::class))->getConstants() as $value) {
            if (is_string($value)) {
                $codes[] = $value;
            }
        }

        return $codes;
    }

    private function __construct()
    {
    }
}
