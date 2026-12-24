<?php

namespace OneToMany\SaasBundle;

use OneToMany\SaasBundle\Command\BuildCommand;
use OneToMany\SaasBundle\Command\InstallCommand;
use OneToMany\SaasBundle\Controller\Web\ErrorController;
use OneToMany\SaasBundle\EventListener\ExceptionListener;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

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
                ->children()
                    ->stringNode('error_template')
                        ->cannotBeEmpty()
                        ->defaultValue('error.html.twig')
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @see Symfony\Component\DependencyInjection\Extension\ConfigurableExtensionInterface
     *
     * @param array{error_template: non-empty-string} $config
     */
    #[\Override]
    public function loadExtension(
        array $config,
        ContainerConfigurator $container,
        ContainerBuilder $builder,
    ): void {
        $services = $container->services();
        $services
            ->set(ErrorController::class)
                ->arg('$twig', service('twig'))
                ->arg('$errorTemplate', $config['error_template'])
            ->set(ExceptionListener::class)
                ->arg('$errorController', service(ErrorController::class))
                ->arg('$logger', service('logger'))
                ->tag('kernel.event_subscriber');

        if ('dev' === $builder->getParameter('kernel.environment')) {
            foreach ([InstallCommand::class, BuildCommand::class] as $command) {
                $services->set($command)
                    ->arg('$projectDirectory', param('kernel.project_dir'))
                    ->tag('console.command');
            }
        }
    }
}
