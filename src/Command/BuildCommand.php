<?php

namespace OneToMany\SaasBundle\Command;

use OneToMany\SaasBundle\Command\Trait\ProcessTrait;
use OneToMany\SaasBundle\Exception\InvalidArgumentException;
use OneToMany\SaasBundle\Helper\PhinxHelper;
use OneToMany\SaasBundle\Record\DatabaseConnection;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

use function is_file;
use function is_readable;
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

    /**
     * @throws InvalidArgumentException when the database dump is not a readable file
     */
    public function __invoke(
        SymfonyStyle $io,
        Application $application,
        #[Argument('Path to a plain SQL dump to import into the dev database')] ?string $dump = null,
        #[Option('Recreate the databases without asking for confirmation')] bool $force = false,
    ): int {
        $io->title('Build Application');

        if (null !== $dump && (!is_file($dump) || !is_readable($dump))) {
            throw new InvalidArgumentException(sprintf('The database dump "%s" is not a readable file.', $dump));
        }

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

        if (null !== $dump) {
            $this->importDatabase($io, $connection, $dump);
        }

        foreach (['dev', 'test'] as $environment) {
            $this->migrateDatabase($io, $environment);
            $this->runConsole($io, ['cache:clear'], ['APP_ENV' => $environment]);
        }

        foreach (['tailwind:build', 'assets:install', 'messenger:setup-transports'] as $command) {
            if ($application->has($command)) {
                $this->runConsole($io, [$command]);
            }
        }

        if (null === $dump && $application->has('doctrine:fixtures:load')) {
            $this->runConsole($io, ['doctrine:fixtures:load', '--append']);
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

    private function importDatabase(
        SymfonyStyle $io,
        DatabaseConnection $connection,
        string $dump,
    ): void {
        $command = [
            'psql',
            '--no-psqlrc',
            '--set=ON_ERROR_STOP=1',
            '--host='.$connection->host,
            '--port='.$connection->port,
            '--username='.$connection->user,
            '--dbname='.$connection->name,
            '--file='.$dump,
        ];

        $this->runProcess($io, $command, ['PGPASSWORD' => $connection->pass]);
    }

    private function migrateDatabase(
        SymfonyStyle $io,
        string $environment,
    ): void {
        $this->runProcess($io, [PHP_BINARY, 'vendor/bin/phinx', 'migrate', '--no-interaction', '--environment='.$environment]);
    }

    /**
     * @param non-empty-list<string> $command
     * @param array<string, string> $env
     */
    private function runConsole(
        SymfonyStyle $io,
        array $command,
        array $env = [],
    ): void {
        $this->runProcess($io, [PHP_BINARY, 'bin/console', ...$command, '--no-interaction'], $env);
    }
}
