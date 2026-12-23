<?php

namespace OneToMany\SaasBundle\Entity\Trait;

trait TimestampTrait
{
    public function markAsCreated(): static
    {
        if (null === $createdAt = $this->getCreatedAt()) {
            $createdAt = new \DateTimeImmutable();
        }

        return $this->setCreatedAt($createdAt);
    }

    public function markAsUpdated(): static
    {
        return $this->setUpdatedAt(new \DateTimeImmutable());
    }

    private function resolveTimestamps(): static
    {
        return $this->markAsCreated()->markAsUpdated();
    }
}
