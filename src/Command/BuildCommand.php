<?php

namespace OneToMany\SaasBundle\Command;

use OneToMany\SaasBundle\Database\PostgresConfiguration;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Process\Process;

use function is_file;
use function is_readable;
use function is_string;
use function sprintf;

use const PHP_BINARY;

/**
 * @phpstan-import-type Connection from PostgresConfiguration
 */
#[AsCommand(
    name: 'saas:build',
    description: 'Recreate the local development and test databases and build the application',
)]
final readonly class BuildCommand
{
    public function __construct(
        private string $projectDirectory,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        Application $application,
        #[Argument('Optional plain SQL dump for the development database')] ?string $dump = null,
        #[Option('Recreate both local databases without prompting')] bool $force = false,
    ): int {
        if (null !== $dump && (!is_file($dump) || !is_readable($dump))) {
            throw new \InvalidArgumentException('The SQL dump must be a readable file.');
        }

        $dev = PostgresConfiguration::forRebuild($this->projectDirectory.'/phinx.php');
        $io->warning(sprintf('This will drop and recreate "%s" and "%s_test" on %s:%d.', $dev['name'], $dev['name'], $dev['host'], $dev['port']));

        if (!$force && !$io->confirm('Continue?', false)) {
            return Command::FAILURE;
        }

        $this->rebuildDatabases($dev);
        if (null !== $dump) {
            $this->run($io, [
                'psql', '-X', '--set=ON_ERROR_STOP=1', '--host', $dev['host'], '--port', (string) $dev['port'],
                '--username', $dev['user'], '--dbname', $dev['name'], '--file', $dump,
            ], ['PGPASSWORD' => $dev['pass']]);
        }

        foreach (['dev', 'test'] as $environment) {
            $this->run($io, [PHP_BINARY, 'vendor/bin/phinx', 'migrate', '-e', $environment, '-n']);
            $this->run($io, [PHP_BINARY, 'bin/console', 'cache:clear', '-n'], ['APP_ENV' => $environment]);
        }

        $commands = ['tailwind:build', 'assets:install', 'messenger:setup-transports'];
        foreach ($commands as $command) {
            if ($application->has($command)) {
                $this->run($io, [PHP_BINARY, 'bin/console', $command, '-n']);
            }
        }
        if (null === $dump && $application->has('doctrine:fixtures:load')) {
            $this->run($io, [PHP_BINARY, 'bin/console', 'doctrine:fixtures:load', '--append', '-n']);
        }

        $io->success('Build complete.');

        return Command::SUCCESS;
    }

    /**
     * @param Connection $database
     */
    private function rebuildDatabases(#[\SensitiveParameter] array $database): void
    {
        $username = $_SERVER['DBSUDO'] ?? $_SERVER['USER'] ?? null;
        $admin = \PDO\Pgsql::connect(
            sprintf('pgsql:host=%s;port=%d;dbname=postgres', $database['host'], $database['port']),
            is_string($username) ? $username : null,
        );

        $owner = $admin->escapeIdentifier($database['user']);
        $role = $admin->prepare('SELECT 1 FROM pg_roles WHERE rolname = ?');
        $role->execute([$database['user']]);
        if (!$role->fetchColumn()) {
            $password = '' === $database['pass'] ? '' : ' PASSWORD '.$admin->quote($database['pass']);
            $admin->exec('CREATE ROLE '.$owner.' LOGIN'.$password);
        }

        foreach ([$database['name'], $database['name'].'_test'] as $name) {
            $identifier = $admin->escapeIdentifier($name);
            $admin->exec('DROP DATABASE IF EXISTS '.$identifier);
            $admin->exec('CREATE DATABASE '.$identifier.' OWNER '.$owner." ENCODING 'UTF8'");
        }
    }

    /**
     * @param list<string> $command
     * @param array<string, string> $env
     */
    private function run(SymfonyStyle $io, array $command, array $env = []): void
    {
        new Process($command, $this->projectDirectory, $env, timeout: null)
            ->mustRun(static fn (string $type, string $output) => $io->write($output));
    }
}
