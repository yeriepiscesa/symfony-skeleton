<?php

namespace App\Tests\Entity;

use App\Entity\User;
use App\Entity\UserRole;
use App\Entity\UserRoleAssignment;
use PHPUnit\Framework\TestCase;

final class UserTest extends TestCase
{
    public function testIdentifierPreservesZeroAsAValidUsername(): void
    {
        $user = new User();
        $user->username = '0';
        self::assertSame('0', $user->getUserIdentifier());
    }

    public function testIdentifierRejectsAnEmptyUsername(): void
    {
        $user = new User();
        $user->username = '';
        $this->expectException(\LogicException::class);
        $user->getUserIdentifier();
    }

    public function testSuperadminRequiresAnActiveAccountAndActiveAssignment(): void
    {
        $user = new User();
        $role = new UserRole();
        $assignment = new UserRoleAssignment();
        $assignment->role = $role;
        $user->assignRole($assignment);

        self::assertFalse($user->isSuperadmin());

        $role->superadmin = true;
        self::assertTrue($user->isSuperadmin());

        $assignment->active = false;
        self::assertFalse($user->isSuperadmin());

        $assignment->active = true;
        $user->active = false;
        self::assertFalse($user->isSuperadmin());
    }
}
