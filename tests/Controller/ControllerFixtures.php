<?php

namespace App\Tests\Controller;

use App\Entity\User;
use App\Entity\UserRole;
use App\Entity\UserRoleAssignment;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

trait ControllerFixtures
{
    protected string $password;
    protected UserPasswordHasherInterface $hasher;

    protected function initializeDatabase(): void
    {
        // Keep the in-memory database alive across requests within this test.
        $this->client->disableReboot();
        $params = $this->entityManager->getConnection()->getParams();
        self::assertSame('pdo_sqlite', $params['driver'] ?? null);
        self::assertTrue($params['memory'] ?? false);
        (new SchemaTool($this->entityManager))->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());

        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertInstanceOf(UserPasswordHasherInterface::class, $hasher);
        $this->hasher = $hasher;
        $this->password = bin2hex(random_bytes(16));
    }

    protected function createUser(bool $superadmin = false): User
    {
        $user = new User();
        $user->username = $superadmin ? 'manager' : 'reader';
        $user->email = $user->username.'@example.org';
        $user->firstName = 'Test';
        $user->lastName = $superadmin ? 'Manager' : 'Reader';
        $user->setPassword($this->hasher->hashPassword($user, $this->password));

        if ($superadmin) {
            $role = new UserRole();
            $role->code = 'ADMIN';
            $role->name = 'Test Admin';
            $role->superadmin = true;
            $this->entityManager->persist($role);
            $assignment = new UserRoleAssignment();
            $assignment->role = $role;
            $user->assignRole($assignment);
        }

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}
