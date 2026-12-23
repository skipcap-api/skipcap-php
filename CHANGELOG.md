# Changelog

## 0.1.0

First release.

- Breaking against the earlier drafts: `taskProxy` is a `TaskProxy` (type,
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
