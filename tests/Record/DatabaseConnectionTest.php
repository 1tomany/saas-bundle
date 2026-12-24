<?php

namespace OneToMany\SaasBundle\Tests\Record;

use OneToMany\SaasBundle\Exception\InvalidArgumentException;
use OneToMany\SaasBundle\Record\DatabaseConnection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

use function str_repeat;

#[Group('UnitTests')]
#[Group('RecordTests')]
final class DatabaseConnectionTest extends TestCase
{
    public function testConstructorRequiresValidHost(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The database host "localhost;port=1" is not valid.');

        new DatabaseConnection('localhost;port=1', 5432, 'shop', 'shop');
    }

    public function testConstructorRequiresValidPort(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The database port "65536" is not valid.');

        new DatabaseConnection('localhost', 65536, 'shop', 'shop');
    }

    public function testConstructorRequiresValidName(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The database name "shop;host=example.org" is not valid.');

        new DatabaseConnection('localhost', 5432, 'shop;host=example.org', 'shop');
    }

    public function testConstructorRequiresNonEmptyUser(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The database user cannot be empty.');

        new DatabaseConnection('localhost', 5432, 'shop', '');
    }

    #[DataProvider('providerHostAndIsLocal')]
    public function testIsLocal(
        string $host,
        bool $isLocal,
    ): void {
        $this->assertSame($isLocal, new DatabaseConnection($host, 5432, 'shop', 'shop')->isLocal());
    }

    /**
     * @return non-empty-list<array{non-empty-string, bool}>
     */
    public static function providerHostAndIsLocal(): array
    {
        return [
            ['127.0.0.1', true],
            ['::1', true],
            ['localhost', true],
            ['db.example.org', false],
            ['localhost.example.org', false],
        ];
    }

    public function testNameTestDefaultsToNameWithSuffix(): void
    {
        $this->assertSame('shop_test', new DatabaseConnection('localhost', 5432, 'shop', 'shop')->nameTest);
    }

    public function testNameTestCanBeChanged(): void
    {
        $this->assertSame('store', new DatabaseConnection('localhost', 5432, 'shop', 'shop', nameTest: 'store')->nameTest);
    }

    public function testConstructorRequiresValidNameTest(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The database name "shop;host=example.org" is not valid.');

        new DatabaseConnection('localhost', 5432, 'shop', 'shop', nameTest: 'shop;host=example.org');
    }

    public function testToPhinxTestEnvironmentOnlyChangesName(): void
    {
        $connection = new DatabaseConnection('localhost', 5555, 'shop', 'admin', 'password');

        $this->assertSame(new DatabaseConnection('localhost', 5555, 'shop_test', 'admin', 'password')->toPhinxEnvironment(), $connection->toPhinxTestEnvironment());
    }

    public function testToPhinxTestEnvironmentRequiresNameTestToFitMaximumLength(): void
    {
        $connection = new DatabaseConnection('localhost', 5432, str_repeat('a', 59), 'shop');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('cannot be longer than 63 characters');

        $connection->toPhinxTestEnvironment();
    }
}
