<?php

namespace OneToMany\SaasBundle\Tests\Entity\Trait;

use OneToMany\SaasBundle\Tests\Fixture\Entity\Account;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('UnitTests')]
#[Group('EntityTests')]
final class TimestampTraitTest extends TestCase
{
    public function testResolvingTimestampsSetsMissingTimestamps(): void
    {
        $account = new Account()->save();

        $this->assertNotNull($account->getCreatedAt());
        $this->assertNotNull($account->getUpdatedAt());
    }

    public function testResolvingTimestampsOnlyChangesUpdatedTimestamp(): void
    {
        $timestamp = new \DateTimeImmutable('2026-01-01 00:00:00');

        $account = new Account()
            ->setCreatedAt($timestamp)
            ->setUpdatedAt($timestamp)
            ->save();

        $this->assertSame($timestamp, $account->getCreatedAt());
        $this->assertGreaterThan($timestamp, $account->getUpdatedAt());
    }
}
