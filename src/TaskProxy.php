<?php

declare(strict_types=1);

namespace SkipCap;

/**
 * Your proxy to solve a task through: `$type` is `http`, `https`, `socks4` or
 * `socks5`, `$port` is 1 to 65535, `$login` and `$password` come together or
 * not at all; an empty one counts as none. It is not the proxy of your own connection to the API; that one
 * is set on your PSR-18 client.
 */
final readonly class TaskProxy
{
    public const TYPES = ['http', 'https', 'socks4', 'socks5'];

    /** Only what is cheap to check here; the API checks the rest. */
    public function __construct(
        public string $type,
        public string $host,
        public int $port,
        #[\SensitiveParameter] public ?string $login = null,
        #[\SensitiveParameter] public ?string $password = null,
    ) {
        if (!in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException('taskProxy type must be one of ' . implode(', ', self::TYPES));
        }
        if ($port < 1 || $port > 65535) {
            throw new \InvalidArgumentException("taskProxy port must be from 1 to 65535, not {$port}");
        }
        if (self::given($login) !== self::given($password)) {
            throw new \InvalidArgumentException('taskProxy needs both login and password, or neither');
        }
    }

    /** @return array<string, string|int> */
    public function body(): array
    {
        $body = ['type' => $this->type, 'host' => $this->host, 'port' => $this->port];
        [$login, $password] = [$this->login, $this->password];
        if ($login !== null && $login !== '' && $password !== null && $password !== '') {
            $body['login'] = $login;
            $body['password'] = $password;
        }

        return $body;
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['type' => $this->type, 'host' => $this->host, 'port' => $this->port, 'login' => self::given($this->login)];
    }

    private static function given(#[\SensitiveParameter] ?string $value): bool
    {
        return $value !== null && $value !== '';
    }
}
