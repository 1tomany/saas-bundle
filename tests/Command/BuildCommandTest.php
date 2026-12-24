<?php

namespace OneToMany\SaasBundle\Tests\Command;

use OneToMany\SaasBundle\Command\BuildCommand;
use OneToMany\SaasBundle\Exception\InvalidArgumentException;
use OneToMany\SaasBundle\Exception\RuntimeException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

use function bin2hex;
use function random_bytes;
use function sprintf;
use function sys_get_temp_dir;

#[Group('UnitTests')]
#[Group('CommandTests')]
final class BuildCommandTest extends TestCase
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

        $application = new Application();
        $application->addCommand(new BuildCommand($this->projectDirectory));

        $this->commandTester = new CommandTester($application->get('saas:build'));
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

    public function testBuildingRequiresDatabaseDumpToExist(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The database dump "missing.sql" is not a readable file.');

        $this->commandTester->execute(['dump' => 'missing.sql', '--force' => true]);
    }

    public function testBuildingRequiresLocalDatabaseWhenForced(): void
    {
        $this->dumpPhinxFile('postgresql://shop@db.example.org/shop');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('local PostgreSQL');

        $this->commandTester->execute(['--force' => true]);
    }

    public function testBuildingRequiresConfirmation(): void
    {
        $this->dumpPhinxFile('postgresql://shop@localhost/shop');

        $this->assertSame(Command::FAILURE, $this->commandTester->execute([], ['interactive' => false]));
        $this->assertStringContainsString('"shop_test"', $this->commandTester->getDisplay());
    }

    private function dumpPhinxFile(string $databaseUrl): void
    {
        $contents = <<<'PHP'
            <?php

            use OneToMany\SaasBundle\Helper\PhinxHelper;

            return [
                'environments' => PhinxHelper::createEnvironments('shop', 'dev', '%s'),
            ];
            PHP;

        $this->filesystem->dumpFile($this->projectDirectory.'/phinx.php', sprintf($contents, $databaseUrl));
    }
}
