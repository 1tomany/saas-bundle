<?= "<?php\n"; ?>

namespace <?= $namespace; ?>;

use OneToMany\SaasBundle\EventListener\AbstractExceptionListener;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;

final readonly class <?= $class_name; ?> extends AbstractExceptionListener
{
    /**
     * @see Symfony\Component\EventDispatcher\EventSubscriberInterface
     */
    #[\Override]
    public static function getSubscribedEvents(): array
    {
        return [
            ExceptionEvent::class => [
                ['logKernelException', 8],
                ['onKernelException', 0],
            ],
        ];
    }
}
