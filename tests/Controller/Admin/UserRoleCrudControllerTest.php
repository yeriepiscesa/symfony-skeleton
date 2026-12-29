<?php

namespace App\Tests\Controller\Admin;

use App\Controller\Admin\UserRoleCrudController;
use App\Entity\UserRole;

/** @extends UserReferenceCrudControllerTestCase<UserRole> */
final class UserRoleCrudControllerTest extends UserReferenceCrudControllerTestCase
{
    protected function getControllerFqcn(): string
    {
        return UserRoleCrudController::class;
    }

    public function testCannotRevokeOwnSuperadminRole(): void
    {
        $admin = $this->createUser(superadmin: true);
        $this->client->loginUser($admin);
        $role = $admin->getActiveUserRoles()[0];
        self::assertNotNull($role->id);
        $page = $this->client->request('GET', $this->generateEditFormUrl($role->id));
        self::assertSelectorExists('#UserRole_superadmin[disabled]:checked');
        $this->client->submit($page->filter('button.action-saveAndReturn')->form(), [
            'UserRole[name]' => 'Renamed Admin',
        ]);
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('tbody', 'Renamed Admin');
        $saved = $this->entityManager->find(UserRole::class, $role->id);
        self::assertNotNull($saved);
        self::assertTrue($saved->superadmin);
    }
}
