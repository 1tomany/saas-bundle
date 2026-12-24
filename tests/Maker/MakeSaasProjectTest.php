<?php

namespace OneToMany\SaasBundle\Tests\Maker;

use Composer\Autoload\ClassLoader;
use OneToMany\SaasBundle\Maker\MakeSaasProject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\MakerBundle\Command\MakerCommand;
use Symfony\Bundle\MakerBundle\Exception\RuntimeCommandException;
use Symfony\Bundle\MakerBundle\FileManager;
use Symfony\Bundle\MakerBundle\Generator;
use Symfony\Bundle\MakerBundle\Util\AutoloaderUtil;
use Symfony\Bundle\MakerBundle\Util\ComposerAutoloaderFinder;
use Symfony\Bundle\MakerBundle\Util\MakerFileLinkFormatter;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

use function basename;
use function bin2hex;
use function is_executable;
use function random_bytes;
use function sprintf;
use function str_repeat;
use function sys_get_temp_dir;

#[Group('UnitTests')]
#[Group('MakerTests')]
final class MakeSaasProjectTest extends TestCase
{
    private string $projectDirectory;
    private ClassLoader $classLoader;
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

        // The maker uses the Composer autoloader to locate classes in the project
        $this->classLoader = new ClassLoader();
        $this->classLoader->addPsr4('App\\', $this->projectDirectory.'/src');
        $this->classLoader->register(true);

        $fileManager = new FileManager($this->filesystem, new AutoloaderUtil(new ComposerAutoloaderFinder('App')), new MakerFileLinkFormatter(), $this->projectDirectory);

        $command = new MakerCommand(new MakeSaasProject($fileManager, $this->filesystem), $fileManager, new Generator($fileManager, 'App'));
        $command->setName(MakeSaasProject::getCommandName());

        $this->commandTester = new CommandTester($command);
    }

    /**
     * @see PHPUnit\Framework\TestCase
     */
    #[\Override]
    protected function tearDown(): void
    {
        $this->classLoader->unregister();
        $this->filesystem->remove($this->projectDirectory);

        parent::tearDown();
    }

    public function testGeneratingCreatesProjectFiles(): void
    {
        $this->assertSame(Command::SUCCESS, $this->generate());

        $this->assertTrue(is_executable($this->projectDirectory.'/build.sh'));
        $this->assertStringStartsWith("#!/usr/bin/env bash\n", $this->readFile('build.sh'));
        $this->assertFileExists($this->projectDirectory.'/migrations/.gitignore');
        $this->assertStringStartsWith("<?php\n\nnamespace App\\EventListener;\n", $this->readFile('src/EventListener/ExceptionListener.php'));
        $this->assertFileExists($this->projectDirectory.'/templates/error.html.twig');
        $this->assertStringContainsString("error_template: 'error.html.twig'", $this->readFile('config/packages/onetomany_saas.yaml'));
    }

    /**
     * @param non-empty-string $expectedContents
     */
    #[DataProvider('providerConfigurationFile')]
    public function testGeneratingCreatesConfigurationFiles(
        string $file,
        string $expectedContents,
    ): void {
        $this->generate();

        $this->assertStringStartsWith($expectedContents, $this->readFile($file));
    }

    /**
     * @return non-empty-list<array{non-empty-string, non-empty-string}>
     */
    public static function providerConfigurationFile(): array
    {
        return [
            ['.editorconfig', "# editorconfig.org\n\nroot = true\n"],
            ['.envrc', "PATH_add bin\n"],
            ['.php-cs-fixer.dist.php', "<?php\n\nuse PhpCsFixer\\Config;\n"],
            ['.prettierrc', '{ "embeddedLanguageFormatting": "off" }'],
            ['.symfony-lsp.json', "{\n  \"version\": 1,\n"],
            ['.symfony.local.yaml', "http:\n    daemon: true\n"],
            ['phpstan.dist.neon', "parameters:\n    level: max\n"],
            ['tests/bootstrap.php', "<?php\n\nuse Symfony\\Component\\Dotenv\\Dotenv;\n"],
            ['phpunit.dist.xml', "<?xml version=\"1.0\" encoding=\"UTF-8\" ?>\n<!--"],
        ];
    }

    public function testGeneratingReplacesVariables(): void
    {
        $this->generate();

        $deployFile = $this->readFile('deploy.php');

        $this->assertStringContainsString("set('application', 'shop');", $deployFile);
        $this->assertStringContainsString("set('repository', 'git@github.com:example/shop.git');", $deployFile);
        $this->assertStringContainsString("->set('hostname', 'shop.example.org')", $deployFile);
        $this->assertStringContainsString("->set('deploy_path', '/srv/shop/www');", $deployFile);

        $buildFile = $this->readFile('build.sh');

        $this->assertStringContainsString("DBUSER=\"shop\"\n", $buildFile);
        $this->assertStringContainsString("DBNAME=\"shop\"\n", $buildFile);

        $this->assertStringContainsString('<testsuite name="shop Test Suite">', $this->readFile('phpunit.dist.xml'));

        $phinxFile = $this->readFile('phinx.php');

        $this->assertStringContainsString("'name' => 'shop',", $phinxFile);
        $this->assertStringContainsString("'name' => 'shop_test',", $phinxFile);
        $this->assertStringContainsString("'user' => 'shop',", $phinxFile);
    }

    public function testGeneratingUsesDirectoryNameWhenProjectIsNotProvided(): void
    {
        $this->commandTester->execute(['--domain' => 'shop.example.org', '--repository' => 'git@github.com:example/shop.git', '--no-install-tools' => true], ['interactive' => false]);

        $this->assertStringContainsString(sprintf("'name' => '%s',", basename($this->projectDirectory)), $this->readFile('phinx.php'));
    }

    public function testGeneratingAsksForMissingValues(): void
    {
        $this->commandTester->setInputs(['shop.example.org', 'git@github.com:example/shop.git']);
        $this->commandTester->execute(['project' => 'shop', '--no-install-tools' => true]);

        $deployFile = $this->readFile('deploy.php');

        $this->assertStringContainsString("set('repository', 'git@github.com:example/shop.git');", $deployFile);
        $this->assertStringContainsString("->set('hostname', 'shop.example.org')", $deployFile);
    }

    public function testGeneratingDoesNotOverwriteExistingFiles(): void
    {
        $this->generate();

        $deployFile = $this->readFile('deploy.php');
        $this->filesystem->dumpFile($this->projectDirectory.'/build.sh', 'custom');
        $this->filesystem->dumpFile($this->projectDirectory.'/src/EventListener/ExceptionListener.php', 'custom');

        $this->assertSame(Command::SUCCESS, $this->generate(['--domain' => 'store.example.org']));
        $this->assertSame('custom', $this->readFile('build.sh'));
        $this->assertSame('custom', $this->readFile('src/EventListener/ExceptionListener.php'));
        $this->assertSame($deployFile, $this->readFile('deploy.php'));
    }

    public function testGeneratingWithForceOverwritesExistingFilesWhenConfirmed(): void
    {
        $this->generate();

        $buildFile = $this->readFile('build.sh');
        $listenerFile = $this->readFile('src/EventListener/ExceptionListener.php');

        $this->filesystem->dumpFile($this->projectDirectory.'/build.sh', 'custom');
        $this->filesystem->dumpFile($this->projectDirectory.'/src/EventListener/ExceptionListener.php', 'custom');

        $this->assertSame(Command::SUCCESS, $this->generateWithForce('yes'));
        $this->assertStringContainsString('Are you sure you want to overwrite these files?', $this->commandTester->getDisplay());
        $this->assertSame($buildFile, $this->readFile('build.sh'));
        $this->assertTrue(is_executable($this->projectDirectory.'/build.sh'));
        $this->assertSame($listenerFile, $this->readFile('src/EventListener/ExceptionListener.php'));
        $this->assertStringContainsString("->set('hostname', 'store.example.org')", $this->readFile('deploy.php'));
    }

    public function testGeneratingWithForceDoesNotChangeFilesWhenNotConfirmed(): void
    {
        $this->filesystem->dumpFile($this->projectDirectory.'/build.sh', 'custom');

        $this->assertSame(Command::SUCCESS, $this->generateWithForce('no'));
        $this->assertSame('custom', $this->readFile('build.sh'));
        $this->assertFileDoesNotExist($this->projectDirectory.'/deploy.php');
    }

    public function testGeneratingWithForceDoesNotChangeFilesWhenNotInteractive(): void
    {
        $this->filesystem->dumpFile($this->projectDirectory.'/build.sh', 'custom');

        $this->assertSame(Command::SUCCESS, $this->generate(['--force' => true]));
        $this->assertSame('custom', $this->readFile('build.sh'));
        $this->assertFileDoesNotExist($this->projectDirectory.'/deploy.php');
    }

    public function testGeneratingWithForceDoesNotAskForConfirmationWithoutExistingFiles(): void
    {
        $this->assertSame(Command::SUCCESS, $this->generate(['--force' => true]));
        $this->assertFileExists($this->projectDirectory.'/build.sh');
    }

    #[DataProvider('providerInvalidProject')]
    public function testGeneratingRequiresValidProject(string $project): void
    {
        $this->expectException(RuntimeCommandException::class);
        $this->expectExceptionMessageIsOrContains(sprintf('The project name "%s" is not valid', $project));

        $this->generate(['project' => $project]);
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

    #[DataProvider('providerReservedProject')]
    public function testGeneratingRequiresProjectThatIsNotReserved(string $project): void
    {
        $this->expectException(RuntimeCommandException::class);
        $this->expectExceptionMessageIsOrContains(sprintf('The project name "%s" is reserved by PostgreSQL.', $project));

        $this->generate(['project' => $project]);
    }

    /**
     * @return non-empty-list<array{non-empty-string}>
     */
    public static function providerReservedProject(): array
    {
        return [
            ['postgres'],
            ['template0'],
            ['template1'],
        ];
    }

    #[DataProvider('providerInvalidDomain')]
    public function testGeneratingRequiresValidDomain(string $domain): void
    {
        $this->expectException(RuntimeCommandException::class);
        $this->expectExceptionMessageIsOrContains('A valid public domain is required.');

        $this->generate(['--domain' => $domain]);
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
    public function testGeneratingWithValidRepository(string $repository): void
    {
        $this->assertSame(Command::SUCCESS, $this->generate(['--repository' => $repository]));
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
            ['ssh://git@git.example.org:2222/example/shop.git'],
        ];
    }

    #[DataProvider('providerHttpsRepository')]
    public function testGeneratingConvertsHttpsRepositoryToSsh(
        string $repository,
        string $expectedRepository,
    ): void {
        $this->assertSame(Command::SUCCESS, $this->generate(['--repository' => $repository]));
        $this->assertStringContainsString(sprintf("set('repository', '%s');", $expectedRepository), $this->readFile('deploy.php'));
    }

    /**
     * @return non-empty-list<array{non-empty-string, non-empty-string}>
     */
    public static function providerHttpsRepository(): array
    {
        return [
            ['https://github.com/example/shop.git', 'git@github.com:example/shop.git'],
            ['https://github.com/example/shop', 'git@github.com:example/shop'],
            ['https://github.com:443/example/shop.git', 'git@github.com:example/shop.git'],
        ];
    }

    #[DataProvider('providerInvalidRepository')]
    public function testGeneratingRequiresValidRepository(string $repository): void
    {
        $this->expectException(RuntimeCommandException::class);
        $this->expectExceptionMessageIsOrContains('that does not contain any credentials is required');

        try {
            $this->generate(['--repository' => $repository]);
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
     * @param array<string, bool|string> $input
     */
    private function generate(array $input = []): int
    {
        return $this->commandTester->execute([...[
            '--domain' => 'shop.example.org',
            '--repository' => 'git@github.com:example/shop.git',
            'project' => 'shop',
            '--no-install-tools' => true,
        ], ...$input], ['interactive' => false]);
    }

    private function generateWithForce(string $answer): int
    {
        $this->commandTester->setInputs([$answer]);

        return $this->commandTester->execute([
            'project' => 'shop',
            '--domain' => 'store.example.org',
            '--repository' => 'git@github.com:example/shop.git',
            '--no-install-tools' => true,
            '--force' => true,
        ]);
    }

    private function readFile(string $file): string
    {
        return $this->filesystem->readFile($this->projectDirectory.'/'.$file);
    }
}
