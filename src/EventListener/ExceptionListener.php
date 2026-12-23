<?php

namespace OneToMany\SaasBundle\EventListener;

use OneToMany\RichBundle\Error\HttpError;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;

final readonly class ExceptionListener implements EventSubscriberInterface
{
    public function __construct(
        private LoggerInterface $logger,
        // private ErrorController $errorController,
    ) {
    }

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

    public function logKernelException(ExceptionEvent $event): void
    {
        // Flatten and normalize the exception
        $error = new HttpError($event->getThrowable());

        $this->logger->log($error->getLogLevel(), $error->getThrowable()->getMessage(), [
            'exception' => $event->getThrowable(),
        ]);
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        // $event->setResponse(($this->errorController)($event->getThrowable()));
    }
}
