<?php

namespace OneToMany\SaasBundle\Record;

use OneToMany\SaasBundle\Exception\InvalidArgumentException;

use function ctype_alnum;
use function in_array;
use function sprintf;
use function str_replace;
use function strlen;

final readonly class DatabaseConnection
{
    /**
     * Maximum length of a PostgreSQL identifier.
     *
     * @var positive-int
     */
    public const int MAXIMUM_NAME_LENGTH = 63;

    /**
     * @throws InvalidArgumentException when the host is not valid
     * @throws InvalidArgumentException when the port is not valid
     * @throws InvalidArgumentException when the name is not valid
     * @throws InvalidArgumentException when the name is too long
     * @throws InvalidArgumentException when the user is empty
     */
    public function __construct(
        public string $host,
        public int $port,
        public string $name,
        public string $user,
        #[\SensitiveParameter] public string $pass = '',
    ) {
        if (!ctype_alnum(str_replace(['-', '.', ':', '_'], '', $host))) {
            throw new InvalidArgumentException(sprintf('The database host "%s" is not valid.', $host));
        }

        if ($port < 1 || $port > 65535) {
            throw new InvalidArgumentException(sprintf('The database port "%d" is not valid.', $port));
        }

        if (!ctype_alnum(str_replace(['-', '.', '_'], '', $name))) {
            throw new InvalidArgumentException(sprintf('The database name "%s" is not valid.', $name));
        }

        if (strlen($name) > self::MAXIMUM_NAME_LENGTH) {
            throw new InvalidArgumentException(sprintf('The database name "%s" cannot be longer than %d characters.', $name, self::MAXIMUM_NAME_LENGTH));
        }

        if ('' === $user) {
            throw new InvalidArgumentException('The database user cannot be empty.');
        }
    }

    public function isLocal(): bool
    {
        return in_array($this->host, ['127.0.0.1', '::1', 'localhost'], true);
    }

    public function isReserved(): bool
    {
        return in_array($this->name, ['postgres', 'template0', 'template1'], true);
    }

    /**
     * @throws InvalidArgumentException when the name of the test database is too long
     */
    public function toTestConnection(): self
    {
        return new self($this->host, $this->port, $this->name.'_test', $this->user, $this->pass);
    }

    /**
     * @return array{
     *   adapter: 'pgsql',
     *   host: string,
     *   name: string,
     *   user: string,
     *   pass: string,
     *   port: int,
     *   charset: 'utf8',
     * }
     */
    public function toPhinxEnvironment(): array
    {
        return [
            'adapter' => 'pgsql',
            'host' => $this->host,
            'name' => $this->name,
            'user' => $this->user,
            'pass' => $this->pass,
            'port' => $this->port,
            'charset' => 'utf8',
        ];
    }
}
