# Changelog

## 0.4.1

Security and reliability fixes for the default HTTP client.

- Configure default PSR-18 HTTP clients (Guzzle / Symfony HttpClient) to disable HTTP redirects (`allow_redirects => false` / `max_redirects => 0`) and apply explicit connect (`5.0s`) and request (`$httpTimeout`) timeouts when no custom client is injected.
- Reject 3xx redirect responses immediately without retrying, including when a PSR-18 client surfaces a 3xx status via an exception or mid-stream read error.

## 0.4.0

Akamai Web support.

- Add `AkamaiWebTask`, `AkamaiMaterial`, `AkamaiScriptUnit`, `AkamaiXhrOverride`, `AkamaiSecCptChallenge` and `SkipCap::akamaiWeb()` for Akamai Web tasks (`type: "akamai_web"`), supporting `sensor_v2`, `sensor_v3`, `sbsd`, `interstitial` and `sec_cpt` flows.
- Add `AkamaiFailure` and `$akamaiFailure` on `TaskFailedException` and `ApiException`, plus Akamai codes (`MISSING_AKAMAI_PARAMS`, `UNSUPPORTED_FLOW_FAMILY`, `AKAMAI_NOT_CONFIGURED`, `AKAMAI_ERROR`, `AKAMAI_CONTEXT_EXPIRED`, `AKAMAI_CONTEXT_INVALID`, `AKAMAI_SCRIPT_UNAVAILABLE`, `RUNTIME_FAILED`, `SOLVER_DEADLINE_EXCEEDED`).
- Redact sensitive Akamai session cookies, script sources, `xhrOverrides`, `context` and `sec_cpt` inputs from `__debugInfo()` and error messages/bodies.

## 0.3.0

hCaptcha support.

- Add `HCaptchaTask`, `HCaptchaEnterprisePayload` and `SkipCap::hcaptcha()` for hCaptcha token tasks (`type: "hcaptcha"`), with required `siteKey` (UUID) and `websiteUrl`, optional `TaskProxy` (no proxy is required), `isInvisible`, `enterprisePayload` (`rqdata`), `domain`, `userAgent` and `fallbackToActualUa`.
- Add `Solution::$respKey` for the optional hCaptcha Enterprise response key (`metadata.resp_key`).
- Add `ErrorCode::HCAPTCHA_NOT_CONFIGURED` (`hcaptcha_not_configured`).

## 0.2.0

AWS WAF support and security hardening.

- Add `AwsWafTask` and `SkipCap::awsWaf()` for AWS WAF token tasks (`type: "aws_waf"`), with required `TaskProxy`, optional `key`/`iv`/`context` (all three together or all omitted; single-use when set), `challengeScript`, `captchaScript`, and applied `userAgent`.
- Add `ErrorCode::AWS_WAF_NOT_CONFIGURED` (`aws_waf_not_configured`) and `ErrorCode::INVALID_PARAMS` (`invalid_params`).
- Redact structured JSON credential fields (`password`, `proxy_password`, `login`, etc.) in error messages regardless of secret length.

## 0.1.1

Contract alignment and reliability fixes.

- Require a non-empty `$instructions` string on `GridTask` / `grid()` to match
  the API requirement while preserving positional parameter order.
- Raise `DeadlineExceededException` when a request fails or returns 5xx past
  the deadline with `idempotency: false`.
- Validate `baseUrl` in `SkipCap::__construct`, redact embedded `user:pass@`
  in `Http::__debugInfo()`, and stop `new SkipCap('')` from falling back to
  `SKIPCAP_API_KEY`.
- Wrap invalid UTF-8 `\JsonException` errors cleanly and align `page_data=""`,
  `client_page_failure*` billing reasons, and HTTP 504 handling without
  `task_id`.

## 0.1.0

First release.

- `taskProxy` is a `TaskProxy` (type,
  host, port, login, password) and no longer a string. `recaptchaV2` and
  `turnstile` take it; `recaptchaV3` has no proxy. A wrong type, a port
  outside 1–65535 or a login without a password throws
  `InvalidArgumentException` before any request. The login and password are
  kept out of exceptions, traces and dumps.
- Error code `ErrorCode::PROXY_UNREACHABLE` (`proxy_unreachable`): the task
  proxy did not work. The task is not sent again.
- `Solution::$billing` and `TaskFailedException::$billing`: a `Billing` with
  `charged` and `reason`, or `null` when the API did not say.
- `balance()` reads the balance of the account (`GET /api/balance`): a
  `Balance` with `limited`, `real`, `bonus`, `frozen`, `available`,
  `bonusExpiresAt` and `bonusExpiring`; sums are decimal strings as sent, so
  no digit is lost. A balance too low for a task throws
  `InsufficientBalanceException` (HTTP 402 `insufficient_balance`), never
  retried. Codes `ErrorCode::INSUFFICIENT_BALANCE`,
  `ErrorCode::BALANCE_UNAVAILABLE` (a balance read is retried after it),
  `ErrorCode::INSUFFICIENT_SCOPE` and `ErrorCode::IP_NOT_ALLOWED`.
- `balance()` throws too many balance reads (`ERROR_RATE_LIMIT`) at once, with
  no repeat, unless the answer has `Retry-After`. An HTTP 402 is final even
  when its body cannot be read: never repeated, code `insufficient_balance`.

- `SkipCap` client with `image`, `text`, `grid`, `recaptchaV2`, `recaptchaV3`,
  `turnstile`, `solve`, `submit`, `result`, `wait` and `report`, over any
  PSR-18 HTTP client.
- Defaults: deadlines 70 s (`image`, `text`, `grid`), 300 s (reCAPTCHA,
  Turnstile, `wait()`), 180 s (`wait()` with `interval`, every 5 s); 2 retries
  per request; 2 tasks per `solve()`. Request timeouts are set on the HTTP
  client: 5 s to connect and 65–75 s in all are recommended, with redirects
  off; `httpTimeout` (default 75 s) tells the SDK that total.
- While waiting for a task, temporary errors do not end the wait; only the
  deadline, a request error or a failed task does.
