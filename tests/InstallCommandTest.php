<?php

namespace OneToMany\SaasBundle\Tests;

use OneToMany\SaasBundle\Command\BuildCommand;
use OneToMany\SaasBundle\Command\InstallCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

use function bin2hex;
use function is_executable;
use function random_bytes;
use function sys_get_temp_dir;

final class InstallCommandTest extends TestCase
{
    private string $directory;
    private Filesystem $files;
    private CommandTester $tester;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/saas-'.bin2hex(random_bytes(8));
        $this->files = new Filesystem();
        $this->files->mkdir($this->directory);
        $this->tester = new CommandTester(new InstallCommand($this->directory), interactive: false);
    }

    protected function tearDown(): void
    {
        $this->files->remove($this->directory);
    }

    public function testCreatesConfiguredFilesAndKeepsLocalEdits(): void
    {
        $result = $this->tester->run([
            '--skip-tools' => true,
            '--domain' => 'shop.example.org',
            '--repository' => 'git@github.com:example/shop.git',
            '--project' => 'shop',
        ]);

        self::assertSame(0, $result->statusCode);
        self::assertTrue(is_executable($this->directory.'/build.sh'));
        self::assertFileExists($this->directory.'/templates/error.html.twig');
        self::assertFileExists($this->directory.'/migrations/.gitignore');
        self::assertStringContainsString("error_template: 'error.html.twig'", $this->files->readFile($this->directory.'/config/packages/onetomany_saas.yaml'));
        self::assertStringContainsString('postgresql://shop@127.0.0.1:5432/shop', $this->files->readFile($this->directory.'/phinx.php'));
        $deploy = $this->files->readFile($this->directory.'/deploy.php');
        self::assertStringContainsString('git@github.com:example/shop.git', $deploy);
        self::assertStringContainsString('shop.example.org', $deploy);
        self::assertStringContainsString('/srv/shop/www', $deploy);

        $this->files->dumpFile($this->directory.'/build.sh', 'my custom build');
        $this->tester->run(['--skip-tools' => true]);
        self::assertSame('my custom build', $this->files->readFile($this->directory.'/build.sh'));
        self::assertSame($deploy, $this->files->readFile($this->directory.'/deploy.php'));
    }

    public function testRejectsEmbeddedRepositoryCredentialsBeforeWritingFiles(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        try {
            $this->tester->run([
                '--domain' => 'shop.example.org',
                '--repository' => 'https://user:secret@github.com/example/shop.git',
                '--skip-tools' => true,
            ]);
        } finally {
            self::assertFileDoesNotExist($this->directory.'/deploy.php');
        }
    }

    public function testBuildRejectsRemoteDatabaseEvenWhenForced(): void
    {
        $this->files->dumpFile($this->directory.'/phinx.php', <<<'CONFIG'
            <?php
            use OneToMany\SaasBundle\Database\PostgresConfiguration;

            return ['environments' => PostgresConfiguration::environments('postgresql://shop@db.example.org/shop', 'dev')];
            CONFIG);
        $application = new Application();
        $application->addCommand(new BuildCommand($this->directory));
        $tester = new CommandTester($application->get('saas:build'), interactive: false);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('local PostgreSQL');
        $tester->run(['--force' => true]);
    }
}
