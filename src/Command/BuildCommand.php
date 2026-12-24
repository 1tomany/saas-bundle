<?php

namespace OneToMany\SaasBundle\Command;

use OneToMany\SaasBundle\Command\Trait\ProcessTrait;
use OneToMany\SaasBundle\Exception\RuntimeException;
use OneToMany\SaasBundle\Helper\PhinxHelper;
use OneToMany\SaasBundle\Record\DatabaseConnection;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Style\SymfonyStyle;

use function is_string;
use function sprintf;

use const PHP_BINARY;

#[AsCommand(
    name: 'saas:build',
    description: 'Recreates the local databases and builds the application',
)]
final readonly class BuildCommand
{
    use ProcessTrait;

    public function __construct(
        private string $projectDirectory,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        Application $application,
        #[Option('Recreate the databases without asking for confirmation')] bool $force = false,
    ): int {
        $io->title('Build Application');

        $connection = PhinxHelper::readLocalConnection($this->projectDirectory.'/phinx.php');
        $testConnection = $connection->toTestConnection();

        $io->warning(sprintf('This will drop and recreate the databases "%s" and "%s" on "%s:%d".', $connection->name, $testConnection->name, $connection->host, $connection->port));

        if (!$force && !$io->confirm('Do you want to continue?', false)) {
            return Command::FAILURE;
        }

        $pdo = $this->connect($connection);

        $this->createUser($pdo, $connection);
        $this->createDatabase($pdo, $connection);
        $this->createDatabase($pdo, $testConnection);

        foreach (['dev', 'test'] as $environment) {
            $this->migrateDatabase($io, $environment);
        }

        foreach (['tailwind:build', 'assets:install', 'messenger:setup-transports'] as $command) {
            if ($application->has($command)) {
                $this->runCommand($io, $application, $command);
            }
        }

        if ($application->has('doctrine:fixtures:load')) {
            $this->runCommand($io, $application, 'doctrine:fixtures:load', ['--append' => true]);
        }

        // Commands can fail when they are run after the cache is cleared
        foreach (['dev', 'test'] as $environment) {
            $this->clearCache($io, $environment);
        }

        $io->success('The application was built.');

        return Command::SUCCESS;
    }

    private function connect(DatabaseConnection $connection): \PDO\Pgsql
    {
        $username = $_SERVER['DBSUDO'] ?? $_SERVER['USER'] ?? null;

        return new \PDO\Pgsql(sprintf('pgsql:host=%s;port=%d;dbname=postgres', $connection->host, $connection->port), is_string($username) ? $username : null);
    }

    private function createUser(
        \PDO\Pgsql $pdo,
        DatabaseConnection $connection,
    ): void {
        $statement = $pdo->prepare('SELECT 1 FROM pg_roles WHERE rolname = ?');
        $statement->execute([$connection->user]);

        if (false !== $statement->fetchColumn()) {
            return;
        }

        $query = sprintf('CREATE ROLE %s LOGIN', $pdo->escapeIdentifier($connection->user));

        if ('' !== $connection->pass) {
            $query = sprintf('%s PASSWORD %s', $query, $pdo->quote($connection->pass));
        }

        $pdo->exec($query);
    }

    private function createDatabase(
        \PDO\Pgsql $pdo,
        DatabaseConnection $connection,
    ): void {
        $name = $pdo->escapeIdentifier($connection->name);

        $pdo->exec(sprintf('DROP DATABASE IF EXISTS %s', $name));
        $pdo->exec(sprintf("CREATE DATABASE %s OWNER %s ENCODING 'UTF8'", $name, $pdo->escapeIdentifier($connection->user)));
    }

    private function migrateDatabase(
        SymfonyStyle $io,
        string $environment,
    ): void {
        $this->runProcess($io, [PHP_BINARY, 'vendor/bin/phinx', 'migrate', '--no-interaction', '--environment='.$environment]);
    }

    private function clearCache(
        SymfonyStyle $io,
        string $environment,
    ): void {
        $this->runProcess($io, [PHP_BINARY, 'bin/console', 'cache:clear', '--no-interaction'], ['APP_ENV' => $environment]);
    }

    /**
     * @param array<string, bool|string> $parameters
     *
     * @throws RuntimeException when the command is not successful
     */
    private function runCommand(
        SymfonyStyle $io,
        Application $application,
        string $command,
        array $parameters = [],
    ): void {
        $input = new ArrayInput(['command' => $command] + $parameters);
        $input->setInteractive(false);

        if (Command::SUCCESS !== $application->doRun($input, $io)) {
            throw new RuntimeException(sprintf('The command "%s" failed.', $command));
        }
    }
}
