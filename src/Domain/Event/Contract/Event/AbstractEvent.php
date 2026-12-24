<?php

namespace OneToMany\SaasBundle\Domain\Event\Contract\Event;

/**
 * @template T of object
 */
abstract readonly class AbstractEvent implements EventInterface
{
    /**
     * @param non-empty-lowercase-string $name
     * @param T $record
     * @param non-empty-list<non-empty-string> $normalizerGroups
     */
    public function __construct(
        public string $name,
        public object $record,
        public array $normalizerGroups = ['read:event'],
    ) {
    }
}
