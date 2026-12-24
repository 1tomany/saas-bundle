<?php

namespace OneToMany\SaasBundle\Tests;

use OneToMany\SaasBundle\Database\PostgresConfiguration;
use PHPUnit\Framework\TestCase;

use function array_keys;
use function array_replace;

final class PostgresConfigurationTest extends TestCase
{
    public function testDevelopmentAndTestUseTheSameConnectionWithDifferentNames(): void
    {
        $config = PostgresConfiguration::environments('postgresql://my%40user:p%3Ass%2B%25word@localhost:5555/shop?serverVersion=18&charset=utf8', 'dev');

        self::assertSame('test', $config['default_environment']);
        self::assertSame([
            'adapter' => 'pgsql',
            'host' => 'localhost',
            'port' => 5555,
            'name' => 'shop',
            'user' => 'my@user',
            'pass' => 'p:ss+%word',
            'charset' => 'utf8',
        ], $config['dev']);
        self::assertSame(array_replace($config['dev'], ['name' => 'shop_test']), $config['test']);
        self::assertArrayNotHasKey('prod', $config);
    }

    public function testProductionExposesOnlyTheProductionConnection(): void
    {
        $config = PostgresConfiguration::environments('postgres://shop@db.example.org/store', 'prod');
        self::assertSame(['default_environment', 'prod'], array_keys($config));
        self::assertSame('prod', $config['default_environment']);
        self::assertIsArray($config['prod']);
        self::assertSame('store', $config['prod']['name']);
        self::assertSame(5432, $config['prod']['port']);
    }

    public function testUnsupportedDatabaseUrlsFailInsteadOfUsingALocalDefault(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        PostgresConfiguration::environments('sqlite:///var/db/app.sqlite', 'dev');
    }
}
