<?php

namespace OneToMany\SaasBundle\Helper;

use OneToMany\SaasBundle\Exception\InvalidArgumentException;
use OneToMany\SaasBundle\Exception\RuntimeException;
use OneToMany\SaasBundle\Record\DatabaseConnection;
use Phinx\Config\Config;
use Uri\Rfc3986\Uri;

use function filter_var;
use function in_array;
use function is_string;
use function ltrim;
use function rawurldecode;
use function sprintf;
use function trim;

use const FILTER_VALIDATE_INT;

final readonly class PhinxHelper
{
    private function __construct()
    {
    }

    /**
     * @return array<non-empty-string, string|array<non-empty-string, int|string>>
     *
     * @throws RuntimeException when the database URL is missing in production
     * @throws InvalidArgumentException when the database URL is not a PostgreSQL URL
     */
    public static function createEnvironments(
        string $project,
        string $environment,
        #[\SensitiveParameter] ?string $databaseUrl,
    ): array {
        if ('prod' === $environment) {
            if (null === $databaseUrl) {
                throw new RuntimeException('The DATABASE_URL environment variable is required in production.');
            }

            return [
                'default_environment' => 'prod',
                'prod' => self::parseDatabaseUrl($databaseUrl)->toPhinxEnvironment(),
            ];
        }

        $connection = null !== $databaseUrl
            ? self::parseDatabaseUrl($databaseUrl)
            : new DatabaseConnection('127.0.0.1', 5432, $project, $project);

        return [
            'default_environment' => 'test',
            'dev' => $connection->toPhinxEnvironment(),
            'test' => $connection->toTestConnection()->toPhinxEnvironment(),
        ];
    }

    /**
     * @throws RuntimeException when the dev database is not local
     * @throws RuntimeException when the dev database is reserved by PostgreSQL
     * @throws RuntimeException when the test database does not match the dev database
     */
    public static function readLocalConnection(string $path): DatabaseConnection
    {
        $config = Config::fromPhp($path);

        $connection = self::parseEnvironment('dev', $config->getEnvironment('dev') ?? []);

        if (!$connection->isLocal()) {
            throw new RuntimeException(sprintf('The build requires a local PostgreSQL server, but the host is "%s".', $connection->host));
        }

        if ($connection->isReserved()) {
            throw new RuntimeException(sprintf('The database "%s" is reserved by PostgreSQL.', $connection->name));
        }

        $testConnection = self::parseEnvironment('test', $config->getEnvironment('test') ?? []);

        if ($testConnection->toPhinxEnvironment() !== $connection->toTestConnection()->toPhinxEnvironment()) {
            throw new RuntimeException(sprintf('The test database must use the same connection as the dev database and be named "%s_test".', $connection->name));
        }

        return $connection;
    }

    /**
     * @throws InvalidArgumentException when the database URL is not a PostgreSQL URL
     */
    private static function parseDatabaseUrl(
        #[\SensitiveParameter] string $databaseUrl,
    ): DatabaseConnection {
        $uri = Uri::parse($databaseUrl);

        if (null === $uri || !in_array($uri->getScheme(), ['pgsql', 'postgres', 'postgresql'], true)) {
            throw new InvalidArgumentException('The DATABASE_URL environment variable must be a PostgreSQL URL.');
        }

        return new DatabaseConnection(...[
            'host' => trim((string) $uri->getHost(), '[]'),
            'port' => $uri->getPort() ?? 5432,
            'name' => rawurldecode(ltrim($uri->getPath(), '/')),
            'user' => rawurldecode((string) $uri->getUsername()),
            'pass' => rawurldecode((string) $uri->getPassword()),
        ]);
    }

    /**
     * @param array<mixed> $config
     *
     * @throws InvalidArgumentException when the environment is not a PostgreSQL connection
     */
    private static function parseEnvironment(
        string $environment,
        #[\SensitiveParameter] array $config,
    ): DatabaseConnection {
        $host = $config['host'] ?? null;
        $port = filter_var($config['port'] ?? null, FILTER_VALIDATE_INT);
        $name = $config['name'] ?? null;
        $user = $config['user'] ?? null;
        $pass = $config['pass'] ?? null;

        if (
            'pgsql' !== ($config['adapter'] ?? null)
            || 'utf8' !== ($config['charset'] ?? null)
            || false === $port
            || !is_string($host)
            || !is_string($name)
            || !is_string($user)
            || !is_string($pass)
        ) {
            throw new InvalidArgumentException(sprintf('The Phinx environment "%s" must be a UTF-8 PostgreSQL connection.', $environment));
        }

        return new DatabaseConnection($host, $port, $name, $user, $pass);
    }
}
