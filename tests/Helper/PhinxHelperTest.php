<?php

namespace OneToMany\SaasBundle\Tests\Helper;

use OneToMany\SaasBundle\Exception\InvalidArgumentException;
use OneToMany\SaasBundle\Exception\RuntimeException;
use OneToMany\SaasBundle\Helper\PhinxHelper;
use OneToMany\SaasBundle\Record\DatabaseConnection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

use function sprintf;
use function str_repeat;
use function sys_get_temp_dir;
use function var_export;

#[Group('UnitTests')]
#[Group('HelperTests')]
final class PhinxHelperTest extends TestCase
{
    private string $path;
    private Filesystem $filesystem;

    /**
     * @see PHPUnit\Framework\TestCase
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->filesystem = new Filesystem();
        $this->path = $this->filesystem->tempnam(sys_get_temp_dir(), 'phinx-', '.php');
    }

    /**
     * @see PHPUnit\Framework\TestCase
     */
    #[\Override]
    protected function tearDown(): void
    {
        $this->filesystem->remove($this->path);

        parent::tearDown();
    }

    public function testCreatingEnvironmentsDecodesDatabaseUrl(): void
    {
        $environments = PhinxHelper::createEnvironments('shop', 'dev', 'postgresql://my%40user:p%3Ass%2B%25word@localhost:5555/store?serverVersion=18&charset=utf8');

        $connection = new DatabaseConnection('localhost', 5555, 'store', 'my@user', 'p:ss+%word');

        $this->assertSame([
            'default_environment' => 'test',
            'dev' => $connection->toPhinxEnvironment(),
            'test' => $connection->toPhinxTestEnvironment(),
        ], $environments);
    }

    public function testCreatingEnvironmentsUsesProjectWhenDatabaseUrlIsNull(): void
    {
        $environments = PhinxHelper::createEnvironments('shop', 'dev', null);

        $this->assertSame(new DatabaseConnection('127.0.0.1', 5432, 'shop', 'shop')->toPhinxEnvironment(), $environments['dev']);
    }

    public function testCreatingEnvironmentsOnlyCreatesProductionEnvironmentInProduction(): void
    {
        $environments = PhinxHelper::createEnvironments('shop', 'prod', 'postgres://shop@db.example.org/store');

        $this->assertSame([
            'default_environment' => 'prod',
            'prod' => new DatabaseConnection('db.example.org', 5432, 'store', 'shop')->toPhinxEnvironment(),
        ], $environments);
    }

    public function testCreatingEnvironmentsRequiresDatabaseUrlInProduction(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('The DATABASE_URL environment variable is required in production.');

        PhinxHelper::createEnvironments('shop', 'prod', null);
    }

    public function testCreatingEnvironmentsRequiresPostgresDatabaseUrl(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The DATABASE_URL environment variable must be a PostgreSQL URL.');

        PhinxHelper::createEnvironments('shop', 'dev', 'sqlite:///var/db/app.sqlite');
    }

    public function testReadingLocalConnection(): void
    {
        $connection = new DatabaseConnection('localhost', 5432, 'shop', 'shop');

        // Phinx files that weren't created by this bundle use strings for the port
        $this->dumpEnvironments(['port' => '5432'] + $connection->toPhinxEnvironment(), $connection->toPhinxTestEnvironment());

        $this->assertEquals($connection, PhinxHelper::readLocalConnection($this->path));
    }

    public function testReadingLocalConnectionWithLongestName(): void
    {
        $connection = new DatabaseConnection('localhost', 5432, str_repeat('a', 58), 'shop');
        $this->dumpConnections($connection);

        $this->assertEquals($connection, PhinxHelper::readLocalConnection($this->path));
    }

    public function testReadingLocalConnectionRequiresPostgresEnvironment(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The Phinx environment "dev" must be a UTF-8 PostgreSQL connection.');

        $this->dumpEnvironments(['adapter' => 'mysql'], []);

        PhinxHelper::readLocalConnection($this->path);
    }

    public function testReadingLocalConnectionRequiresLocalHost(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('The build requires a local PostgreSQL server, but the host is "db.example.org".');

        $this->dumpConnections(new DatabaseConnection('db.example.org', 5432, 'shop', 'shop'));

        PhinxHelper::readLocalConnection($this->path);
    }

    public function testReadingLocalConnectionRequiresUnreservedName(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('The database "postgres" is reserved by PostgreSQL.');

        $this->dumpConnections(new DatabaseConnection('localhost', 5432, 'postgres', 'shop'));

        PhinxHelper::readLocalConnection($this->path);
    }

    public function testReadingLocalConnectionRequiresMatchingTestConnection(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('The test database must use the same connection as the dev database and be named "shop_test".');

        $connection = new DatabaseConnection('localhost', 5432, 'shop', 'shop');
        $this->dumpConnections($connection, $connection);

        PhinxHelper::readLocalConnection($this->path);
    }

    private function dumpConnections(
        DatabaseConnection $connection,
        ?DatabaseConnection $testConnection = null,
    ): void {
        $this->dumpEnvironments($connection->toPhinxEnvironment(), $testConnection?->toPhinxEnvironment() ?? $connection->toPhinxTestEnvironment());
    }

    /**
     * @param array<string, int|string> $dev
     * @param array<string, int|string> $test
     */
    private function dumpEnvironments(
        array $dev,
        array $test,
    ): void {
        $config = [
            'environments' => [
                'dev' => $dev,
                'test' => $test,
            ],
        ];

        $this->filesystem->dumpFile($this->path, sprintf('<?php return %s;', var_export($config, true)));
    }
}
