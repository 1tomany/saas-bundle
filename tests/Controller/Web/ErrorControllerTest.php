<?php

namespace OneToMany\SaasBundle\Tests\Controller\Web;

use OneToMany\SaasBundle\Controller\Web\ErrorController;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

#[Group('UnitTests')]
#[Group('ControllerTests')]
final class ErrorControllerTest extends TestCase
{
    public function testRenderingErrorTemplate(): void
    {
        $twig = new Environment(new ArrayLoader([
            'custom.html.twig' => 'Custom {{ error.description }}',
        ]));

        $response = new ErrorController($twig, 'custom.html.twig')(new MethodNotAllowedHttpException(['POST']));

        $this->assertSame(Response::HTTP_METHOD_NOT_ALLOWED, $response->getStatusCode());
        $this->assertSame('Custom 405 Method Not Allowed', $response->getContent());
        $this->assertSame('POST', $response->headers->get('Allow'));
    }
}
