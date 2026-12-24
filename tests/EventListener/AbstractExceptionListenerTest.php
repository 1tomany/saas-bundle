<?php

namespace OneToMany\SaasBundle\Tests\EventListener;

use OneToMany\SaasBundle\Controller\Web\ErrorController;
use OneToMany\SaasBundle\EventListener\AbstractExceptionListener;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

#[Group('UnitTests')]
#[Group('EventListenerTests')]
final class AbstractExceptionListenerTest extends TestCase
{
    #[DataProvider('providerThrowableAndLogLevel')]
    public function testLogKernelExceptionUsesLogLevelFromError(
        \Throwable $throwable,
        string $logLevel,
    ): void {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('log')->with($logLevel, $throwable->getMessage(), ['exception' => $throwable]);

        $this->createListener('error.html.twig', $logger)->logKernelException($this->createEvent('application/json', throwable: $throwable));
    }

    /**
     * @return non-empty-list<array{\Throwable, non-empty-string}>
     */
    public static function providerThrowableAndLogLevel(): array
    {
        return [
            [new \RuntimeException('The database is unavailable.'), LogLevel::CRITICAL],
            [new NotFoundHttpException('The account was not found.'), LogLevel::ERROR],
        ];
    }

    public function testOnKernelExceptionSetsResponse(): void
    {
        $event = $this->createEvent('text/html');
        $this->createListener('error.html.twig')->onKernelException($event);

        $this->assertSame('500 Internal Server Error', $event->getResponse()?->getContent());
    }

    public function testOnKernelExceptionRequiresMainRequest(): void
    {
        $event = $this->createEvent('text/html', HttpKernelInterface::SUB_REQUEST);
        $this->createListener('error.html.twig')->onKernelException($event);

        $this->assertFalse($event->hasResponse());
    }

    public function testOnKernelExceptionRequiresHtmlFormat(): void
    {
        $event = $this->createEvent('application/json');
        $this->createListener('error.html.twig')->onKernelException($event);

        $this->assertFalse($event->hasResponse());
    }

    public function testOnKernelExceptionDoesNotSetResponseWhenRenderingTemplateFails(): void
    {
        $event = $this->createEvent('text/html');
        $this->createListener('missing.html.twig')->onKernelException($event);

        $this->assertFalse($event->hasResponse());
    }

    /**
     * @param non-empty-string $errorTemplate
     */
    private function createListener(
        string $errorTemplate,
        LoggerInterface $logger = new NullLogger(),
    ): AbstractExceptionListener {
        $twig = new Environment(new ArrayLoader([
            'error.html.twig' => '{{ error.description }}',
        ]));

        return new readonly class($logger, new ErrorController($twig, $errorTemplate)) extends AbstractExceptionListener {
            #[\Override]
            public static function getSubscribedEvents(): array
            {
                return [];
            }
        };
    }

    private function createEvent(
        string $accept,
        int $requestType = HttpKernelInterface::MAIN_REQUEST,
        \Throwable $throwable = new \RuntimeException(),
    ): ExceptionEvent {
        $request = Request::create('/', server: [
            'HTTP_ACCEPT' => $accept,
        ]);

        return new ExceptionEvent($this->createStub(HttpKernelInterface::class), $request, $requestType, $throwable);
    }
}
