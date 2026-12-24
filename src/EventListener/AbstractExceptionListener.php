<?php

namespace OneToMany\SaasBundle\EventListener;

use OneToMany\RichBundle\Error\HttpError;
use OneToMany\SaasBundle\Controller\Web\ErrorController;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Twig\Error\Error as TwigError;

abstract readonly class AbstractExceptionListener implements EventSubscriberInterface
{
    public function __construct(
        protected LoggerInterface $logger,
        protected ErrorController $errorController,
    ) {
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
        if (!$event->isMainRequest()) {
            return;
        }

        if ('html' !== $event->getRequest()->getPreferredFormat()) {
            return;
        }

        try {
            $event->setResponse(($this->errorController)($event->getThrowable()));
        } catch (TwigError $e) {
            $this->logger->error('Rendering the error template failed.', [
                'exception' => $e,
            ]);
        }
    }
}
