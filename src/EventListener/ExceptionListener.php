<?php

namespace OneToMany\SaasBundle\EventListener;

use OneToMany\SaasBundle\Controller\Web\ErrorController;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Twig\Error\Error;

final readonly class ExceptionListener implements EventSubscriberInterface
{
    public function __construct(
        private ErrorController $errorController,
        private LoggerInterface $logger,
    ) {
    }

    #[\Override]
    public static function getSubscribedEvents(): array
    {
        // Run after RICH, security and Symfony's logger, before the default error renderer.
        return [ExceptionEvent::class => ['onKernelException', -64]];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        if (!$event->isMainRequest() || 'html' !== $event->getRequest()->getPreferredFormat()) {
            return;
        }

        try {
            $event->setResponse(($this->errorController)($event->getThrowable()));
        } catch (Error $e) {
            $this->logger->error('Could not render the error template.', ['exception' => $e]);
        }
    }
}
