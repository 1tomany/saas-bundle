<?php

namespace OneToMany\SaasBundle\Tests;

use OneToMany\SaasBundle\Entity\Trait\StatusTrait;
use OneToMany\SaasBundle\Entity\Trait\StringableTrait;
use OneToMany\SaasBundle\Entity\Trait\TimestampTrait;
use PHPUnit\Framework\TestCase;

final class EntityTraitsTest extends TestCase
{
    public function testEntityLifecycle(): void
    {
        $entity = new class implements \Stringable {
            use StatusTrait;
            use StringableTrait;
            use TimestampTrait;

            private ?\DateTimeImmutable $disabledAt = null;
            private ?\DateTimeImmutable $createdAt = null;
            public ?\DateTimeImmutable $updatedAt = null;

            public function getId(): int
            {
                return 42;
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

            public function getCreatedAt(): ?\DateTimeImmutable
            {
                return $this->createdAt;
            }

            public function setCreatedAt(\DateTimeImmutable $createdAt): static
            {
                $this->createdAt = $createdAt;

                return $this;
            }

            public function setUpdatedAt(\DateTimeImmutable $updatedAt): static
            {
                $this->updatedAt = $updatedAt;

                return $this;
            }

            public function save(): void
            {
                $this->resolveTimestamps();
            }
        };

        $entity->save();
        $createdAt = $entity->getCreatedAt();
        self::assertNotNull($createdAt);
        $updatedAt = $entity->updatedAt;
        self::assertNotNull($updatedAt);
        self::assertStringEndsWith('(ID=42)', $entity->toString());
        self::assertTrue($entity->toggleAccess(false)->isDisabled());
        self::assertTrue($entity->toggleAccess(true)->isEnabled());
        $entity->save();
        self::assertSame($createdAt, $entity->getCreatedAt());
        self::assertNotSame($updatedAt, $entity->updatedAt);
    }
}
