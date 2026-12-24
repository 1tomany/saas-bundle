<?php

namespace App\EventListener;

use OneToMany\SaasBundle\EventListener\AbstractExceptionListener;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;

final readonly class ExceptionListener extends AbstractExceptionListener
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
