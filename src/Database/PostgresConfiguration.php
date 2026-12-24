<?php

namespace OneToMany\SaasBundle\Database;

use Phinx\Config\Config;
use Uri\Rfc3986\Uri;

use function array_replace;
use function filter_var;
use function in_array;
use function is_string;
use function ltrim;
use function preg_match;
use function rawurldecode;
use function strlen;
use function trim;

use const FILTER_VALIDATE_INT;

/**
 * @phpstan-type Connection array{adapter: 'pgsql', host: string, port: int, name: string, user: string, pass: string, charset: 'utf8'}
 */
final class PostgresConfiguration
{
    /**
     * @return Connection
     */
    public static function forRebuild(string $path): array
    {
        $config = Config::fromPhp($path);
        $dev = $config->getEnvironment('dev');
        $test = $config->getEnvironment('test');
        $port = filter_var($dev['port'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        if ('pgsql' !== ($dev['adapter'] ?? null)
            || !in_array($dev['host'] ?? null, ['127.0.0.1', 'localhost', '::1'], true)
            || false === $port
            || !is_string($dev['name'] ?? null) || !preg_match('/^[a-zA-Z0-9_.-]{1,58}$/D', $dev['name'])
            || in_array($dev['name'], ['postgres', 'template0', 'template1'], true)
            || !is_string($dev['user'] ?? null) || !is_string($dev['pass'] ?? null)
            || 'utf8' !== ($dev['charset'] ?? null)
            || $test !== array_replace($dev, ['name' => $dev['name'].'_test'])) {
            throw new \RuntimeException('The build requires matching local PostgreSQL dev and test databases with the _test suffix.');
        }

        $dev['port'] = $port;

        return $dev;
    }

    /**
     * @return array<string, string|Connection>
     */
    public static function environments(#[\SensitiveParameter] string $url, string $environment): array
    {
        $uri = Uri::parse($url);
        if (!$uri || !in_array($uri->getScheme(), ['postgres', 'postgresql', 'pgsql'], true)) {
            throw new \InvalidArgumentException('DATABASE_URL must be a PostgreSQL URL.');
        }

        $name = rawurldecode(ltrim($uri->getPath(), '/'));
        $host = trim((string) $uri->getHost(), '[]');
        $user = rawurldecode((string) $uri->getUsername());
        if (!$host || !$user || !preg_match('/^[a-zA-Z0-9_.-]{1,63}$/D', $name) || !preg_match('/^[a-zA-Z0-9_.:-]+$/D', $host)) {
            throw new \InvalidArgumentException('DATABASE_URL must contain a valid host, user and database name.');
        }

        $database = [
            'adapter' => 'pgsql',
            'host' => $host,
            'port' => $uri->getPort() ?? 5432,
            'name' => $name,
            'user' => $user,
            'pass' => rawurldecode((string) $uri->getPassword()),
            'charset' => 'utf8',
        ];

        if ('prod' === $environment) {
            return ['default_environment' => 'prod', 'prod' => $database];
        }

        if (strlen($name) > 58) {
            throw new \InvalidArgumentException('The database name is too long for the _test suffix.');
        }

        return [
            'default_environment' => 'test',
            'dev' => $database,
            'test' => array_replace($database, ['name' => $name.'_test']),
        ];
    }
}
