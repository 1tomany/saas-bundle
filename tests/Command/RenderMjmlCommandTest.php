<?php

namespace OneToMany\SaasBundle\Tests\Command;

use OneToMany\SaasBundle\Command\RenderMjmlCommand;
use OneToMany\SaasBundle\Exception\RuntimeException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Translation\IdentityTranslator;

use function bin2hex;
use function random_bytes;
use function sprintf;
use function sys_get_temp_dir;

#[Group('UnitTests')]
#[Group('CommandTests')]
final class RenderMjmlCommandTest extends TestCase
{
    private string $directory;

    /**
     * @see PHPUnit\Framework\TestCase
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sprintf('%s/saas-bundle-%s', sys_get_temp_dir(), bin2hex(random_bytes(8)));

        new Filesystem()->mkdir($this->directory);
    }

    /**
     * @see PHPUnit\Framework\TestCase
     */
    #[\Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);

        parent::tearDown();
    }

    public function testRenderingWithoutMjmlFiles(): void
    {
        $commandTester = $this->createCommandTester(new Filesystem());

        $this->assertSame(Command::SUCCESS, $commandTester->execute([]));
        $this->assertStringContainsString('No MJML files were found', $commandTester->getDisplay());
    }

    public function testRenderingRequiresReadableMjmlFiles(): void
    {
        new Filesystem()->dumpFile($this->directory.'/welcome.mjml', '<mjml></mjml>');

        $filesystem = $this->createStub(Filesystem::class);
        $filesystem->method('readFile')->willThrowException(new IOException('Failed to read file.'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('Reading the MJML file "welcome.mjml" failed.');

        $this->createCommandTester($filesystem)->execute([]);
    }

    private function createCommandTester(Filesystem $filesystem): CommandTester
    {
        return new CommandTester(new RenderMjmlCommand($this->directory, $this->directory, $filesystem, new IdentityTranslator()));
    }
}
