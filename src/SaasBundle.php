<?php

namespace OneToMany\SaasBundle;

use OneToMany\SaasBundle\Command\BuildCommand;
use OneToMany\SaasBundle\Command\InstallCommand;
use OneToMany\SaasBundle\Command\RenderMjmlCommand;
use OneToMany\SaasBundle\Controller\Web\ErrorController;
use Spatie\Mjml\Mjml;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function class_exists;
use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

class SaasBundle extends AbstractBundle
{
    protected string $extensionAlias = 'onetomany_saas';

    /**
     * @see Symfony\Component\Config\Definition\ConfigurableInterface
     *
     * @param DefinitionConfigurator<'array'> $definition
     */
    #[\Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition
            ->rootNode()
                ->addDefaultsIfNotSet()
                ->children()
                    ->stringNode('error_template')
                        ->cannotBeEmpty()
                        ->defaultValue('error.html.twig')
                    ->end()
                    ->arrayNode('mjml')
                        ->addDefaultsIfNotSet()
                        ->children()
                            ->stringNode('source_directory')
                                ->cannotBeEmpty()
                                ->defaultValue('%twig.default_path%/emails/mjml')
                            ->end()
                            ->stringNode('target_directory')
                                ->cannotBeEmpty()
                                ->defaultValue('%twig.default_path%/emails')
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @see Symfony\Component\DependencyInjection\Extension\ConfigurableExtensionInterface
     *
     * @param array{
     *   error_template: non-empty-string,
     *   mjml: array{
     *     source_directory: non-empty-string,
     *     target_directory: non-empty-string,
     *   },
     * } $config
     */
    #[\Override]
    public function loadExtension(
        array $config,
        ContainerConfigurator $container,
        ContainerBuilder $builder,
    ): void {
        $container
            ->services()
                // Controllers
                ->set(ErrorController::class)
                    ->arg('$twig', service('twig'))
                    ->arg('$errorTemplate', $config['error_template'])
        ;

        // Register the MJML renderer
        if (class_exists(Mjml::class)) {
            $container
                ->services()
                    ->set(RenderMjmlCommand::class)
                        ->tag('console.command')
                        ->arg('$sourceDirectory', $config['mjml']['source_directory'])
                        ->arg('$targetDirectory', $config['mjml']['target_directory'])
                        ->arg('$filesystem', service('filesystem'))
                        ->arg('$translator', service('translator'))
            ;
        }

        // These commands create project files and drop databases
        if ('dev' === $builder->getParameter('kernel.environment')) {
            $container
                ->services()
                    ->set(BuildCommand::class)
                        ->tag('console.command')
                        ->arg('$projectDirectory', param('kernel.project_dir'))
                    ->set(InstallCommand::class)
                        ->tag('console.command')
                        ->arg('$projectDirectory', param('kernel.project_dir'))
                        ->arg('$filesystem', service('filesystem'))
            ;
        }
    }
}
