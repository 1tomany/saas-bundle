<?php

namespace OneToMany\SaasBundle\Tests;

use OneToMany\SaasBundle\Controller\Web\ErrorController;
use OneToMany\SaasBundle\EventListener\ExceptionListener;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

final class ErrorControllerTest extends TestCase
{
    public function testUsesSelectedTemplateAndPreservesHeaders(): void
    {
        $twig = new Environment(new ArrayLoader(['custom.html.twig' => 'Custom {{ error.description }}']));
        $response = new ErrorController($twig, 'custom.html.twig')(new MethodNotAllowedHttpException(['POST']));

        self::assertSame(405, $response->getStatusCode());
        self::assertSame('Custom 405 Method Not Allowed', $response->getContent());
        self::assertSame('POST', $response->headers->get('Allow'));
    }

    public function testMissingTemplateLeavesSymfonyToHandleOriginalError(): void
    {
        $controller = new ErrorController(new Environment(new ArrayLoader()), 'missing.html.twig');
        $event = new ExceptionEvent($this->createStub(HttpKernelInterface::class), Request::create('/'), HttpKernelInterface::MAIN_REQUEST, new \RuntimeException());
        new ExceptionListener($controller, new NullLogger())->onKernelException($event);

        self::assertFalse($event->hasResponse());
    }
}
