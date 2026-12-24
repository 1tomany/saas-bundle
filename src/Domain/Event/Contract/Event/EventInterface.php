<?php

namespace OneToMany\SaasBundle\Domain\Event\Contract\Event;

interface EventInterface
{
    /**
     * @var non-empty-lowercase-string
     */
    public string $name { get; }

    public object $record { get; }

    /**
     * @var non-empty-list<non-empty-string>
     */
    public array $normalizerGroups { get; }
}
