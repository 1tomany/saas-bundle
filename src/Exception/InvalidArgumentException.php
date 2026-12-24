<?php

namespace OneToMany\SaasBundle\Exception;

use OneToMany\SaasBundle\Contract\Exception\ExceptionInterface;

class InvalidArgumentException extends \InvalidArgumentException implements ExceptionInterface
{
}
