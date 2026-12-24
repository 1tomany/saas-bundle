<?php

namespace OneToMany\SaasBundle\Controller\Web;

use OneToMany\RichBundle\Error\HttpError;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

final readonly class ErrorController
{
    /**
     * @param non-empty-string $errorTemplate
     */
    public function __construct(
        private Environment $twig,
        private string $errorTemplate,
    ) {
    }

    public function __invoke(\Throwable $throwable): Response
    {
        $error = new HttpError($throwable);

        $content = $this->twig->render($this->errorTemplate, [
            'error' => $error,
        ]);

        return new Response($content, $error->getStatus(), $error->getHeaders());
    }
}
