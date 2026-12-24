<?php

namespace OneToMany\SaasBundle\Tests;

use OneToMany\SaasBundle\Command\BuildCommand;
use OneToMany\SaasBundle\Command\RenderMjmlCommand;
use OneToMany\SaasBundle\Controller\Web\ErrorController;
use OneToMany\SaasBundle\Maker\MakeSaasProject;
use OneToMany\SaasBundle\SaasBundle;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\MakerBundle\MakerBundle;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;

use function sys_get_temp_dir;

#[Group('UnitTests')]
#[Group('BundleTests')]
final class SaasBundleTest extends TestCase
{
    public function testGettingExtensionAlias(): void
    {
        $this->assertSame('onetomany_saas', new SaasBundle()->getContainerExtension()?->getAlias());
    }

    public function testLoadingExtensionUsesDefaultErrorTemplate(): void
    {
        $container = $this->loadExtension('prod');

        $this->assertSame('error.html.twig', $container->getDefinition(ErrorController::class)->getArgument('$errorTemplate'));
    }

    public function testLoadingExtensionUsesConfiguredErrorTemplate(): void
    {
        $container = $this->loadExtension('prod', [
            'error_template' => 'custom.html.twig',
        ]);

        $this->assertSame('custom.html.twig', $container->getDefinition(ErrorController::class)->getArgument('$errorTemplate'));
    }

    public function testLoadingExtensionRequiresNonEmptyErrorTemplate(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->loadExtension('prod', [
            'error_template' => '',
        ]);
    }

    public function testLoadingExtensionRegistersRenderMjmlCommand(): void
    {
        $definition = $this->loadExtension('prod')->getDefinition(RenderMjmlCommand::class);

        $this->assertTrue($definition->hasTag('console.command'));
        $this->assertSame('%twig.default_path%/emails/mjml', $definition->getArgument('$sourceDirectory'));
        $this->assertSame('%twig.default_path%/emails', $definition->getArgument('$targetDirectory'));
    }

    public function testLoadingExtensionUsesConfiguredMjmlDirectories(): void
    {
        $container = $this->loadExtension('prod', [
            'mjml' => [
                'source_directory' => '/emails/sources',
                'target_directory' => '/emails',
            ],
        ]);

        $definition = $container->getDefinition(RenderMjmlCommand::class);

        $this->assertSame('/emails/sources', $definition->getArgument('$sourceDirectory'));
        $this->assertSame('/emails', $definition->getArgument('$targetDirectory'));
    }

    public function testLoadingExtensionRegistersBuildCommandInDevEnvironment(): void
    {
        $container = $this->loadExtension('dev');

        $this->assertTrue($container->getDefinition(BuildCommand::class)->hasTag('console.command'));
    }

    public function testLoadingExtensionDoesNotRegisterBuildCommandInOtherEnvironments(): void
    {
        $container = $this->loadExtension('prod');

        $this->assertFalse($container->hasDefinition(BuildCommand::class));
    }

    public function testLoadingExtensionRegistersMakerWhenMakerBundleIsEnabled(): void
    {
        $container = $this->loadExtension('dev', bundles: [
            'MakerBundle' => MakerBundle::class,
        ]);

        $this->assertTrue($container->getDefinition(MakeSaasProject::class)->hasTag('maker.command'));
    }

    public function testLoadingExtensionDoesNotRegisterMakerWhenMakerBundleIsNotEnabled(): void
    {
        $this->assertFalse($this->loadExtension('dev')->hasDefinition(MakeSaasProject::class));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, class-string> $bundles
     */
    private function loadExtension(
        string $environment,
        array $config = [],
        array $bundles = [],
    ): ContainerBuilder {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', $bundles);
        $container->setParameter('kernel.environment', $environment);
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());

        new SaasBundle()->getContainerExtension()?->load([$config], $container);

        return $container;
    }
}
