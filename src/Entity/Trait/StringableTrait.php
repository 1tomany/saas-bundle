<?php

namespace OneToMany\SaasBundle\Entity\Trait;

use function sprintf;

trait StringableTrait
{
    /**
     * @see \Stringable
     *
     * @return non-empty-string
     */
    #[\Override]
    public function __toString(): string
    {
        return sprintf('%s(ID=%s)', new \ReflectionClass($this)->getShortName(), (string) $this->getId());
    }

    /**
     * @return non-empty-string
     */
    public function toString(): string
    {
        return $this->__toString();
    }
}
