<?php

namespace OneToMany\SaasBundle\Entity\Trait;

trait StatusTrait
{
    /**
     * @phpstan-assert-if-true null $this->getDisabledAt()
     */
    public function isEnabled(): bool
    {
        return null === $this->getDisabledAt();
    }

    /**
     * @phpstan-assert-if-true \DateTimeImmutable $this->getDisabledAt()
     */
    public function isDisabled(): bool
    {
        return !$this->isEnabled();
    }

    public function markAsEnabled(): static
    {
        return $this->setDisabledAt(null);
    }

    public function markAsDisabled(): static
    {
        if (!$disabledAt = $this->getDisabledAt()) {
            $disabledAt = new \DateTimeImmutable();
        }

        return $this->setDisabledAt($disabledAt);
    }

    public function toggleAccess(?bool $isEnabled): static
    {
        if (true === $isEnabled) {
            $this->markAsEnabled();
        } elseif (false === $isEnabled) {
            $this->markAsDisabled();
        }

        return $this;
    }
}
