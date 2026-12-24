<?php

namespace OneToMany\SaasBundle\Tests\Entity\Trait;

use OneToMany\SaasBundle\Tests\Fixture\Entity\Account;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('UnitTests')]
#[Group('EntityTests')]
final class StatusTraitTest extends TestCase
{
    public function testMarkingAsEnabled(): void
    {
        $account = new Account()->setDisabledAt(new \DateTimeImmutable());
        $this->assertTrue($account->isDisabled());

        $account->markAsEnabled();
        $this->assertTrue($account->isEnabled());
    }

    public function testMarkingAsDisabled(): void
    {
        $account = new Account();
        $this->assertTrue($account->isEnabled());

        $account->markAsDisabled();
        $this->assertTrue($account->isDisabled());
    }

    public function testMarkingAsDisabledDoesNotChangeExistingTimestamp(): void
    {
        $disabledAt = new \DateTimeImmutable('2026-01-01 00:00:00');

        $this->assertSame($disabledAt, new Account()->setDisabledAt($disabledAt)->markAsDisabled()->getDisabledAt());
    }

    public function testTogglingAccess(): void
    {
        $account = new Account();

        $this->assertTrue($account->toggleAccess(false)->isDisabled());
        $this->assertTrue($account->toggleAccess(null)->isDisabled());
        $this->assertTrue($account->toggleAccess(true)->isEnabled());
        $this->assertTrue($account->toggleAccess(null)->isEnabled());
    }
}
