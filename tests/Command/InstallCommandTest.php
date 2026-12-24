<?php

namespace OneToMany\SaasBundle\Tests\Command;

use OneToMany\SaasBundle\Command\InstallCommand;
use OneToMany\SaasBundle\Exception\InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

use function bin2hex;
use function is_executable;
use function random_bytes;
use function sprintf;
use function str_repeat;
use function sys_get_temp_dir;

#[Group('UnitTests')]
#[Group('CommandTests')]
final class InstallCommandTest extends TestCase
{
    private string $projectDirectory;
    private Filesystem $filesystem;
    private CommandTester $commandTester;

    /**
     * @see PHPUnit\Framework\TestCase
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->projectDirectory = sprintf('%s/saas-bundle-%s', sys_get_temp_dir(), bin2hex(random_bytes(8)));

        $this->filesystem = new Filesystem();
        $this->filesystem->mkdir($this->projectDirectory);

        $this->commandTester = new CommandTester(new InstallCommand($this->projectDirectory, $this->filesystem));
    }

    /**
     * @see PHPUnit\Framework\TestCase
     */
    #[\Override]
    protected function tearDown(): void
    {
        $this->filesystem->remove($this->projectDirectory);

        parent::tearDown();
    }

    public function testInstallingCreatesProjectFiles(): void
    {
        $this->assertSame(Command::SUCCESS, $this->install());

        $this->assertTrue(is_executable($this->projectDirectory.'/build.sh'));
        $this->assertFileExists($this->projectDirectory.'/migrations/.gitignore');
        $this->assertFileExists($this->projectDirectory.'/src/EventListener/ExceptionListener.php');
        $this->assertFileExists($this->projectDirectory.'/templates/error.html.twig');
        $this->assertStringContainsString("error_template: 'error.html.twig'", $this->readFile('config/packages/onetomany_saas.yaml'));
    }

    public function testInstallingReplacesVariables(): void
    {
        $this->install();

        $deployFile = $this->readFile('deploy.php');

        $this->assertStringContainsString("set('application', 'shop');", $deployFile);
        $this->assertStringContainsString("set('repository', 'git@github.com:example/shop.git');", $deployFile);
        $this->assertStringContainsString("->set('hostname', 'shop.example.org')", $deployFile);
        $this->assertStringContainsString("->set('deploy_path', '/srv/shop/www');", $deployFile);
        $this->assertStringContainsString("'project' => 'shop',", $this->readFile('phinx.php'));
    }

    public function testInstallingDoesNotOverwriteExistingFiles(): void
    {
        $this->install();

        $deployFile = $this->readFile('deploy.php');
        $this->filesystem->dumpFile($this->projectDirectory.'/build.sh', 'custom');
        $this->filesystem->dumpFile($this->projectDirectory.'/src/EventListener/ExceptionListener.php', 'custom');

        $this->assertSame(Command::SUCCESS, $this->install(['--domain' => 'store.example.org']));
        $this->assertSame('custom', $this->readFile('build.sh'));
        $this->assertSame('custom', $this->readFile('src/EventListener/ExceptionListener.php'));
        $this->assertSame($deployFile, $this->readFile('deploy.php'));
    }

    #[DataProvider('providerInvalidProject')]
    public function testInstallingRequiresValidProject(string $project): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains(sprintf('The project name "%s" is not valid', $project));

        $this->install(['--project' => $project]);
    }

    /**
     * @return non-empty-list<array{string}>
     */
    public static function providerInvalidProject(): array
    {
        return [
            [''],
            ['Shop'],
            ['-shop'],
            ['shop.dev'],
            ["shop'"],
            [str_repeat('a', 59)],
        ];
    }

    #[DataProvider('providerInvalidDomain')]
    public function testInstallingRequiresValidDomain(string $domain): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('A valid public domain is required.');

        $this->install(['--domain' => $domain]);
    }

    /**
     * @return non-empty-list<array{string}>
     */
    public static function providerInvalidDomain(): array
    {
        return [
            [''],
            ['localhost'],
            ['127.0.0.1'],
            ['https://shop.example.org'],
            ["shop'.example.org"],
        ];
    }

    #[DataProvider('providerValidRepository')]
    public function testInstallingWithValidRepository(string $repository): void
    {
        $this->assertSame(Command::SUCCESS, $this->install(['--repository' => $repository]));
        $this->assertStringContainsString(sprintf("set('repository', '%s');", $repository), $this->readFile('deploy.php'));
    }

    /**
     * @return non-empty-list<array{non-empty-string}>
     */
    public static function providerValidRepository(): array
    {
        return [
            ['git@github.com:example/shop.git'],
            ['git@github.extract:example/shop.git'],
            ['https://github.com/example/shop.git'],
            ['ssh://git@git.example.org:2222/example/shop.git'],
        ];
    }

    #[DataProvider('providerInvalidRepository')]
    public function testInstallingRequiresValidRepository(string $repository): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('that does not contain any credentials is required');

        try {
            $this->install(['--repository' => $repository]);
        } finally {
            $this->assertFileDoesNotExist($this->projectDirectory.'/deploy.php');
        }
    }

    /**
     * @return non-empty-list<array{string}>
     */
    public static function providerInvalidRepository(): array
    {
        return [
            [''],
            ['../shop'],
            ['git@github.com/example/shop.git'],
            ['https://github.com/'],
            ['http://github.com/example/shop.git'],
            ['https://token@github.com/example/shop.git'],
            ['https://user:secret@github.com/example/shop.git'],
            ['https://github.com/example/shop.git?token=secret'],
            ['ssh://git:secret@github.com/example/shop.git'],
            ['git@user:secret@github.com:example/shop.git'],
            ["git@github.com:example/shop'.git"],
            ["git@github.com:example/shop.git\n"],
            ["https://github.com:443'/example/shop.git"],
        ];
    }

    /**
     * @param array<string, string> $options
     */
    private function install(array $options = []): int
    {
        return $this->commandTester->execute([...[
            '--domain' => 'shop.example.org',
            '--repository' => 'git@github.com:example/shop.git',
            '--project' => 'shop',
            '--skip-tools' => true,
        ], ...$options], ['interactive' => false]);
    }

    private function readFile(string $file): string
    {
        return $this->filesystem->readFile($this->projectDirectory.'/'.$file);
    }
}
