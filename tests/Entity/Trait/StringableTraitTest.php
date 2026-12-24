<?php

namespace OneToMany\SaasBundle\Tests\Entity\Trait;

use OneToMany\SaasBundle\Tests\Fixture\Entity\Account;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('UnitTests')]
#[Group('EntityTests')]
final class StringableTraitTest extends TestCase
{
    public function testToString(): void
    {
        $account = new Account();

        $this->assertSame('Account(ID=42)', $account->toString());
        $this->assertSame($account->toString(), $account->__toString());
    }
}
