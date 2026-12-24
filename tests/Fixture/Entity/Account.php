<?php

namespace OneToMany\SaasBundle\Tests\Fixture\Entity;

use OneToMany\SaasBundle\Entity\Trait\StatusTrait;
use OneToMany\SaasBundle\Entity\Trait\StringableTrait;
use OneToMany\SaasBundle\Entity\Trait\TimestampTrait;

final class Account implements \Stringable
{
    use StatusTrait;
    use StringableTrait;
    use TimestampTrait;

    private ?\DateTimeImmutable $createdAt = null;
    private ?\DateTimeImmutable $updatedAt = null;
    private ?\DateTimeImmutable $disabledAt = null;

    public function getId(): int
    {
        return 42;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(?\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(?\DateTimeImmutable $updatedAt): static
    {
        $this->updatedAt = $updatedAt;

        return $this;
    }

    public function getDisabledAt(): ?\DateTimeImmutable
    {
        return $this->disabledAt;
    }

    public function setDisabledAt(?\DateTimeImmutable $disabledAt): static
    {
        $this->disabledAt = $disabledAt;

        return $this;
    }

    public function save(): static
    {
        return $this->resolveTimestamps();
    }
}
