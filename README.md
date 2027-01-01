# SkipCap for PHP

The official PHP client for the [SkipCap](https://skipcap.io) CAPTCHA solving
API: image and text CAPTCHAs, grids, reCAPTCHA v2 and v3 (including
Enterprise), Cloudflare Turnstile, AWS WAF, hCaptcha and Akamai Web, in one call each.

- One method call per CAPTCHA. You get the answer as soon as it is ready,
  without writing a polling loop.
- Temporary errors are retried for you, without creating a second task.
- Typed: readonly result classes and an exception per kind of error.
- Works with any PSR-18 HTTP client.

Requires PHP 8.3 or newer.

## Install

```sh
composer require skipcap/skipcap
```

The SDK sends requests through a [PSR-18](https://www.php-fig.org/psr/psr-18/)
HTTP client and finds one that is installed in your project with
`php-http/discovery`. If your project has none yet, add one, for example:

```sh
composer require guzzlehttp/guzzle
```

or `symfony/http-client` with `nyholm/psr7`.

**Set the timeouts and turn off redirects on that client.** PSR-18 has no
per-request timeout, and a client found by discovery keeps its own defaults,
which may have no timeout at all. Give the SDK a client with a connect timeout
of 5 seconds, a total timeout of 65–75 seconds (never below that: the API holds
waiting requests for up to 60 seconds), and redirects off. See
[Timeouts and deadlines](#timeouts-and-deadlines).

## Quick start

Get an API key in your SkipCap dashboard and put it into the `SKIPCAP_API_KEY`
environment variable, or pass it as `new SkipCap('YOUR_API_KEY')`.

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use SkipCap\SkipCap;

$client = new SkipCap();
$solution = $client->image(imagePath: 'captcha.png');
echo $solution->answer;
```

Every method returns a `SkipCap\Solution`:

| Property | What it is |
|---|---|
| `taskId` | ID of the task, for `report()` and support |
| `answer` | the text, the grid tiles or the token |
| `solveTimeMs` | how long solving took, when known |
| `userAgent` | Turnstile, AWS WAF and hCaptcha: the User-Agent to send the token with |
| `respKey` | hCaptcha Enterprise: the response key returned alongside the token, or `null` |
| `requestId` | ID of the API response; quote it when you contact support |
| `metadata` | every other detail the API returned |
| `billing` | whether the task was charged: a `SkipCap\Billing` with `charged` and `reason`; `null` when the API did not say |

`billing->reason` is `null` for an ordinary task. `client_proxy_failure` means
the proxy you passed did not work, so the task is free;
`client_proxy_failure_limit` means it did not work, but its free failures are
used up, so the task is charged.
`client_page_failure` and `client_page_failure_limit` mean the same for
the page you passed when it turned out wrong once opened (its site key
was not found or did not match, or it led to another host). A reason this version does not know yet still
comes through as a plain string.

## Task types

The examples use named arguments; every option is optional unless shown.

### Image

Give the image as exactly one of `image` (bytes), `imagePath` (a file) or
`imageBase64` (a Base64 string).

```php
use SkipCap\SkipCap;

$client = new SkipCap();
$solution = $client->image(
    image: file_get_contents('captcha.png'),
    caseSensitive: true,
    numeric: 4, // both digits and letters
);
echo $solution->answer;
```

Options: `caseSensitive`, `numeric` (`0` any, `1` digits only, `2` letters
only, `3` only digits or only letters, `4` both), `phrase` (several words),
`calc` (the answer is the result of a math expression), `instructions` (up to
140 characters), `language` (such as `en` or `ru`).

### Text

```php
use SkipCap\SkipCap;

$client = new SkipCap();
$solution = $client->text('What is 5 + 3?');
echo $solution->answer;
```

Takes the same options as `image`.

### Grid

`instructions` is required and must not be empty. Options: `rows`, `cols`,
`language`.

```php
use SkipCap\SkipCap;

$client = new SkipCap();
$solution = $client->grid(
    imagePath: 'grid.png',
    instructions: 'Select all images with traffic lights',
    rows: 3,
    cols: 3,
);
echo $solution->answer; // such as "click:1/4/7", or "click:none"
```

### reCAPTCHA v2

reCAPTCHA v2 and reCAPTCHA Enterprise checkbox keys.

```php
use SkipCap\SkipCap;

$client = new SkipCap();
$solution = $client->recaptchaV2(
    siteKey: '6Le-wvkSAAAAAPBMRTvw0Q4Muexq9bi0DJwx_mJ-',
    pageUrl: 'https://example.com/login',
);
$token = $solution->answer; // send it in the g-recaptcha-response field
```

Some sites do not show the check to every address or country. If the task does
not find the widget on a page that opens for you, pass your own proxy:

```php
use SkipCap\SkipCap;
use SkipCap\TaskProxy;

$client = new SkipCap();
$solution = $client->recaptchaV2(
    siteKey: '6Le-wvkSAAAAAPBMRTvw0Q4Muexq9bi0DJwx_mJ-',
    pageUrl: 'https://example.com/login',
    taskProxy: new TaskProxy('http', '203.0.113.7', 8080, login: 'user', password: 'pass'),
);
$token = $solution->answer;
```

`TaskProxy` takes the type (`http`, `https`, `socks4` or `socks5`), the host,
the port (1 to 65535) and, if the proxy needs them, `login` and `password`
together; an empty login or password counts as none. A wrong type, port or a
login without a password throws `InvalidArgumentException`, a port PHP cannot
take as an `int` and a proxy given as a string throw `TypeError`, both before
any request. The API refuses a proxy it
cannot use with `InvalidRequestException` code `ErrorCode::INVALID_PROXY`; if
the proxy does not work for the task, the task fails with
`TaskFailedException` code `ErrorCode::PROXY_UNREACHABLE` and the SDK does not resubmit it. Check `$error->billing` (`charged` and `reason`) to see whether the failed task was charged. `taskProxy` is a parameter of the task, not the proxy of
your own connection to the API; that one is set on your HTTP client (see
[Configuration](#configuration)).

### reCAPTCHA v3

reCAPTCHA v3 and reCAPTCHA Enterprise score keys. `action` is the value the page
passes to `grecaptcha.execute`. The token does not guarantee a minimum score.

```php
use SkipCap\SkipCap;

$client = new SkipCap();
$solution = $client->recaptchaV3(
    siteKey: '6LcR_okUAAAAAPYrPe-HK_0RULO1aZM15ENyM-Mf',
    pageUrl: 'https://example.com/checkout',
    action: 'submit',
);
$token = $solution->answer;
```

### Cloudflare Turnstile

```php
use SkipCap\SkipCap;

$client = new SkipCap();
$solution = $client->turnstile(
    siteKey: '1x00000000000000000000AA',
    pageUrl: 'https://example.com/signup',
);
$token = $solution->answer; // send it in the cf-turnstile-response field
$userAgent = $solution->userAgent; // send the token with this User-Agent
```

For a Cloudflare challenge page, pass the values of that page: `pageData`
(`chlPageData`), `data` (`cData`) and `action`. `userAgent` is optional and
does not change the User-Agent the token is obtained with; use
`$solution->userAgent` from the answer if you need a matching one. These values
are valid once, so a failed challenge task is not sent again automatically.

```php
use SkipCap\SkipCap;
use SkipCap\TaskProxy;

$client = new SkipCap();
$solution = $client->turnstile(
    siteKey: '0x4AAAAAAADnPIDROrmt1Wwj',
    pageUrl: 'https://example.com/',
    action: 'managed',
    data: 'kEiFZbS0...',
    pageData: '3gAFo2l2MbhOYk...',
    userAgent: 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) ...',
    taskProxy: new TaskProxy('http', '203.0.113.7', 8080, login: 'user', password: 'pass'),
);
$token = $solution->answer;
```

`taskProxy` is your proxy, the same `TaskProxy` as for
[reCAPTCHA v2](#recaptcha-v2).

### AWS WAF

`websiteUrl` and `taskProxy` are required. Leave `key`, `iv` and `context`
empty to request a token for the URL only, or pass all three together for a
challenge response (partial sets throw `InvalidArgumentException` before any
request). `challengeScript`, `captchaScript` and `userAgent` are optional.
Unlike Turnstile, `userAgent` is applied when obtaining the token; the
effective User-Agent is returned in `$solution->userAgent`. Challenge
parameters (`key`, `iv`, `context`) are valid once, so a failed task that
includes them is never retried as a new task (transport retries for the initial
request reuse the same `Idempotency-Key` so at most one task is created).

```php
use SkipCap\AwsWafTask;
use SkipCap\SkipCap;
use SkipCap\TaskProxy;

$client = new SkipCap();
$task = new AwsWafTask(
    websiteUrl: 'https://example.com/',
    taskProxy: new TaskProxy('http', '203.0.113.7', 8080, login: 'user', password: 'pass'),
    key: 'challenge-key',
    iv: 'challenge-iv',
    context: 'challenge-context',
    challengeScript: 'https://example.com/challenge.js',
    captchaScript: 'https://example.com/captcha.js',
    userAgent: 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) ...',
);
$solution = $client->awsWaf($task);
$token = $solution->answer;
$userAgent = $solution->userAgent;
```

### hCaptcha

`siteKey` (the widget UUID) and `websiteUrl` are required. `taskProxy` is
optional: without it the token is obtained directly; pass it for a specific IP
(which is recommended for Enterprise `rqdata` tasks). `isInvisible` marks an
invisible widget. Pass an `HCaptchaEnterprisePayload` as `enterprisePayload` to
enable Enterprise mode, with an optional `rqdata` string. `domain` (up to 253
bytes), `userAgent` (up to 512 bytes, applied when obtaining the token) and
`fallbackToActualUa` (default `true`) are optional. The effective User-Agent is
returned in `$solution->userAgent`, and an Enterprise response key, when
returned, in `$solution->respKey`. Hash fragments in `websiteUrl` are ignored
by the API.

```php
use SkipCap\HCaptchaEnterprisePayload;
use SkipCap\HCaptchaTask;
use SkipCap\SkipCap;
use SkipCap\TaskProxy;

$client = new SkipCap();
$task = new HCaptchaTask(
    siteKey: '10000000-ffff-ffff-ffff-000000000001',
    websiteUrl: 'https://example.com/register',
    taskProxy: new TaskProxy('http', '203.0.113.7', 8080, login: 'user', password: 'pass'),
    isInvisible: false,
    enterprisePayload: new HCaptchaEnterprisePayload(rqdata: 'rqdata-value'),
    domain: 'hcaptcha.com',
    userAgent: 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) ...',
    fallbackToActualUa: true,
);
$solution = $client->hcaptcha($task);
$token = $solution->answer; // send it in the h-captcha-response field
$userAgent = $solution->userAgent;
$respKey = $solution->respKey;
```

### Akamai Web

Pass `AkamaiMaterial` and `pageUrl` (`pageUrl` is optional for `sec_cpt`). When
`$material->context` or `$material->secCptChallenge` is set, a failed task is
not sent again automatically.

```php
use SkipCap\AkamaiMaterial;
use SkipCap\AkamaiWebTask;
use SkipCap\SkipCap;

$client = new SkipCap();
$task = new AkamaiWebTask(
    material: new AkamaiMaterial(
        family: 'sensor_v3',
        profile: 'mac154',
        scriptUrl: 'https://example.com/sensor.js',
        script: 'window._example = 1;',
    ),
    pageUrl: 'https://example.com/',
    userAgent: 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36',
    acceptLanguage: 'en-US,en;q=0.9',
);
$solution = $client->akamaiWeb($task);
$payload = $solution->answer;
```

### Any task with `solve()`

The methods above build a task and call `solve()`. You can build the task
yourself, for example to create it in one place and solve it in another:

```php
use SkipCap\RecaptchaV2Task;
use SkipCap\SkipCap;

$task = new RecaptchaV2Task(
    siteKey: '6Le-wvkSAAAAAPBMRTvw0Q4Muexq9bi0DJwx_mJ-',
    pageUrl: 'https://example.com/login',
);
$client = new SkipCap();
$solution = $client->solve($task);
```

The task classes are `ImageTask`, `TextTask`, `GridTask`, `RecaptchaV2Task`,
`RecaptchaV3Task`, `TurnstileTask`, `AwsWafTask`, `HCaptchaTask` and `AkamaiWebTask`, with the
same arguments as the methods (except `awsWaf()`, `hcaptcha()` and `akamaiWeb()`, which take
their task class).

## How waiting works

`solve()` and the task methods send the task and wait for the answer in the same
request. If the answer is not ready within the request, the client keeps
waiting for the same task, and returns as soon as the answer is ready. It never
sends a second task while waiting.

The wait ends with the deadline of the call: 70 seconds for `image`, `text` and
`grid`, 300 seconds for reCAPTCHA, Turnstile, AWS WAF, hCaptcha and Akamai Web. Then
`DeadlineExceededException` is thrown. Set your own with `deadline:` on any
call:

```php
use SkipCap\SkipCap;

$client = new SkipCap();
$solution = $client->text('What is 5 + 3?', deadline: 20);
```

If your deadline is shorter than the time the task needs, the task may still be
solved after the call has given up. `result($taskId)` shows it.

An `image`, `text` or `grid` task that is not ready in time fails with the code
`solve_timeout`.

When a task fails for a reason that a new task can fix, `solve()` sends one more
task after 10 seconds. `attempts: 1` turns this off; `attempts: 3` allows three
tasks in all. If those 10 seconds do not fit the deadline,
`DeadlineExceededException` is thrown with the `TaskFailedException` as its
previous exception.

## Submit now, wait later

To do other work while a task is being solved, create it with `submit()` and
wait for it with `wait()`. Without `interval`, `wait()` returns as soon as the
answer is ready:

```php
use SkipCap\SkipCap;
use SkipCap\TurnstileTask;

$client = new SkipCap();
$taskId = $client->submit(new TurnstileTask(
    siteKey: '1x00000000000000000000AA',
    pageUrl: 'https://example.com/signup',
));
// ... other work ...
$solution = $client->wait($taskId);
```

If you prefer to poll, pass `interval`: the client then asks every `interval`
seconds, for up to 180 seconds unless you pass `deadline`. The first request
goes at once; a lost connection, a timeout, a server error or too many
requests do not end the polling. When the API asks for a longer pause than
`interval`, the next request waits for that pause.

```php
use SkipCap\RecaptchaV2Task;
use SkipCap\SkipCap;

$client = new SkipCap();
$taskId = $client->submit(new RecaptchaV2Task(
    siteKey: '6Le-wvkSAAAAAPBMRTvw0Q4Muexq9bi0DJwx_mJ-',
    pageUrl: 'https://example.com/login',
));
$solution = $client->wait($taskId, interval: 5);
```

`result($taskId)` asks once: it returns the `Solution`, or `null` while the task
is still being solved. `result($taskId, wait: 30)` waits up to 30 seconds (60 at
most) for the answer before it returns `null`.

```php
use SkipCap\SkipCap;
use SkipCap\TextTask;

$client = new SkipCap();
$taskId = $client->submit(new TextTask('What is 5 + 3?'));
$solution = $client->result($taskId, wait: 30);
if ($solution === null) {
    echo 'still being solved';
}
```

`wait()` and `result()` throw the same exceptions as `solve()`.

## Report whether the answer worked

After you have used the answer, tell SkipCap whether the site accepted it. Send
the report within 5 minutes after the task is solved; a new report for the same
task replaces the previous one. The client never sends a report by itself.

```php
use SkipCap\SkipCap;

$client = new SkipCap();
$solution = $client->recaptchaV2(
    siteKey: '6Le-wvkSAAAAAPBMRTvw0Q4Muexq9bi0DJwx_mJ-',
    pageUrl: 'https://example.com/login',
);
$accepted = false; // what the site said about the token
$client->report($solution->taskId, $accepted ? 'good' : 'bad');
```

## Balance

`balance()` reads the balance of your account in US dollars. It is free and
creates no task.

```php
use SkipCap\SkipCap;

$client = new SkipCap();
$balance = $client->balance();
if (!$balance->limited) {
    echo 'the account is not limited by a balance';
} else {
    echo $balance->available;      // what new tasks may cost, such as "10.0700"
    echo $balance->real;           // the money you paid in
    echo $balance->bonus;          // bonus money, spent after real
    echo $balance->frozen;         // the part of real set aside for a refund you asked for
    echo $balance->bonusExpiresAt; // when the bonus that expires first expires (RFC 3339), null without a bonus
    echo $balance->bonusExpiring;  // unused remainder of the bonus with the nearest expiry, null without a bonus
}
```

Sums are decimal strings with four fraction digits, exactly as the API sent
them. Compute with them as decimals (for example with bcmath), never as
floats. A task is created when its price is not above `available`; when it
is, the task methods, `solve()` and `submit()` throw
`InsufficientBalanceException`. An account that a balance does not limit has
`limited` false and every sum null. A key without the right to read the balance
gets an `ApiException` with HTTP 403 `insufficient_scope`. Too many balance
reads from one address in a minute are refused with `RateLimitException`;
`balance()` throws it at once, without a repeat, unless the API names a pause
in `Retry-After`.

## Errors

Every exception is a `SkipCap\Exception\SkipCapException`:

```
SkipCapException
├── ConnectionException               the request did not reach the API
│   └── TimeoutException              the HTTP client gave up waiting for the answer
├── ApiException                      the API answered with an error
│   ├── AuthenticationException       401: the API key is missing or not valid
│   ├── RateLimitException            429 ERROR_RATE_LIMIT: too many requests
│   ├── QuotaExceededException        429 quota_exceeded: the quota is used up
│   ├── InsufficientBalanceException  402 insufficient_balance: the balance is too low
│   │                                 for this task; top it up in the dashboard
│   ├── InvalidRequestException       400, 422, 409 idempotency_conflict: fix the request
│   ├── NotFoundException             404: no such task
│   └── ServerException               5xx
├── TaskFailedException               the task was not solved
└── DeadlineExceededException         the task did not finish before the deadline
```

- `ApiException` has `status`, `errorCode`, `requestId` and `body`;
  `getMessage()` holds the message of the API.
- `TaskFailedException` has `taskId`, `errorCode`, such as
  `ERROR_CAPTCHA_UNSOLVABLE`, and `billing`, as in `Solution`.
- `DeadlineExceededException` has `taskId`; `getPrevious()` is the last error
  while waiting, if any.
- "Still being solved" is never an error.
- The code is in `errorCode` because `getCode()` of a PHP exception is an
  integer.
- Wrong arguments, such as two image sources, missing or empty `instructions`
  on a grid task, an invalid `baseUrl` (must be `http` or `https` with a host),
  or a deadline that is not a finite number, throw `InvalidArgumentException`
  before any request.
- Missing or empty `apiKey` (when `SKIPCAP_API_KEY` is not set or `''` is
  passed explicitly) throws `SkipCapException` in `new SkipCap()`.

Compare codes with the constants of `SkipCap\ErrorCode`. A code that this
version does not know yet still comes through as a plain string.

```php
use SkipCap\ErrorCode;
use SkipCap\Exception\InsufficientBalanceException;
use SkipCap\Exception\QuotaExceededException;
use SkipCap\Exception\TaskFailedException;
use SkipCap\SkipCap;

$client = new SkipCap();
try {
    $solution = $client->image(imagePath: 'captcha.png');
} catch (TaskFailedException $error) {
    if ($error->errorCode === ErrorCode::ERROR_CAPTCHA_UNSOLVABLE) {
        echo 'the image could not be read';
    } else {
        echo 'task failed: ' . $error->errorCode;
    }
} catch (QuotaExceededException) {
    echo 'the quota of this API key is used up';
} catch (InsufficientBalanceException) {
    echo 'top up the balance in the dashboard';
}
```

Exception messages, traces and debug dumps of the SDK objects never contain
your API key, the image, the login and password of the task proxy or the
answer.

### What is retried

Each request is retried up to 2 times after a short pause when the error is
temporary: no connection, a timeout, too many requests (after 15 seconds), or a
temporary server error. A `Retry-After` header is respected. Every new task
carries an `Idempotency-Key`, the same one in each retry of the request, so a
retry never creates a second task. Pass `idempotencyKey:` to use your own
key; it also turns off new tasks after a failed one.

With `idempotency: false`, a request that creates a task is not sent again
after a failure without an answer: PSR-18 does not tell whether such a request
reached the API.

While the client waits for the answer of a task, temporary errors do not end
the wait: it keeps waiting for the same task until the deadline, with a pause
after each error. The wait ends early only on an invalid request, a wrong API
key, an unknown task, `quota_exceeded`, or a failed task.

Never retried: `quota_exceeded`, `insufficient_balance`, invalid requests (400, 422), a wrong API key
(401), conflicts (409, such as one `Idempotency-Key` used for two different
tasks) and task types that are not available right now.

## Configuration

```php
use GuzzleHttp\Client;
use SkipCap\Deadlines;
use SkipCap\SkipCap;

$client = new SkipCap(
    apiKey: 'YOUR_API_KEY',              // default: SKIPCAP_API_KEY
    baseUrl: 'https://api.skipcap.io',   // default: SKIPCAP_BASE_URL, then this
    deadlines: new Deadlines(quick: 40), // seconds for whole calls
    attempts: 2,                         // tasks per solve() call
    httpClient: new Client([
        'connect_timeout' => 5,
        'timeout' => 75,
        'allow_redirects' => false,
        'proxy' => 'http://proxy.example.com:3128',
    ]),
    httpTimeout: 75,                     // the timeout set on httpClient
);
```

- `httpClient` is any PSR-18 client: its proxy, TLS settings, timeouts and
  redirect policy apply to every request to the API. Turn redirects off: the
  API never redirects, and the SDK treats a redirect it receives as an
  unexpected response, never following it itself. Without it, the SDK uses the client that
  `php-http/discovery` finds. Pass `requestFactory` and `streamFactory`
  (PSR-17) too if discovery cannot find them.
- `idempotency: false` sends no `Idempotency-Key`.
- The client sends `User-Agent: skipcap-php/<version>` and nothing else about
  your machine. It has no telemetry, no logging and no global state.

### Timeouts and deadlines

A timeout limits one HTTP request; a deadline limits a whole call with all its
requests and pauses. All values are in seconds.

PSR-18 has no way to set a timeout per request, so **request timeouts are set
on your HTTP client**, and one setting covers every request to the API:

- connect timeout: 5 seconds;
- total timeout: 65–75 seconds, not below. `solve()` and `wait()` send requests
  that the API holds for up to 60 seconds while the task is being solved; a
  shorter timeout cuts them off.

Tell the SDK the total timeout with `httpTimeout:` (default 75, at least 10):
it asks the API to answer waiting requests 5 seconds before that timeout.

A client found by discovery keeps its own defaults, which may have no timeout
at all; pass a configured client in production. With Guzzle use
`connect_timeout`, `timeout` and `'allow_redirects' => false`, as in the
example above; with Symfony HttpClient use `timeout`, `max_duration` and
`max_redirects: 0`, and wrap it in `Psr18Client`.

The SDK checks its deadlines before each request and pause; a request that is
already in flight ends with the timeout of your HTTP client.

| `Deadlines` argument | Default | Covers |
|---|---|---|
| `quick` | 70 | `solve()` of `image`, `text` and `grid` |
| `token` | 300 | `solve()` of reCAPTCHA, Turnstile, AWS WAF, hCaptcha and Akamai Web, and `wait()` without `interval` |
| `poll` | 180 | `wait()` with `interval` |

Change them for one client with `new Deadlines(...)`, or for one call with
`deadline:`. Every duration must be a finite number of seconds; a deadline
starts when the method is called, so reading an image file counts too.

### Tests

Pass your own `httpClient` that answers like the API, and your own
`SkipCap\Clock` to run retries and polling without real pauses.

## License

MIT
