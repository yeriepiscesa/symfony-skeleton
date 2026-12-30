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

    public function testFilterAndSetSuperadminInBulk(): void
    {
        $this->client->loginUser($this->createUser(superadmin: true));
        foreach (['Selected', 'Unselected'] as $name) {
            $role = new UserRole();
            $role->code = strtoupper($name);
            $role->name = $name;
            $this->entityManager->persist($role);
            $roles[$name] = $role;
        }
        $this->entityManager->flush();

        $page = $this->client->request('GET', $this->generateIndexUrl().'?filters[superadmin][value]=1');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('tbody', 'Test Admin');
        self::assertSelectorTextNotContains('tbody', 'Selected');

        $token = $page->filter('[data-action-name="setSuperadmin"]')->attr('data-action-csrf-token');
        self::assertNotEmpty($token);
        $data = [
            'batchActionName' => 'setSuperadmin',
            'entityFqcn' => UserRole::class,
            'batchActionEntityIds' => [$roles['Selected']->id],
            'batchActionCsrfToken' => 'invalid',
        ];
        $this->client->request('POST', '/admin/user-role/set-superadmin', $data);
        self::assertResponseStatusCodeSame(403);
        self::assertFalse($roles['Selected']->superadmin);

        $data['batchActionCsrfToken'] = $token;
        $this->client->request('POST', '/admin/user-role/set-superadmin', $data);
        self::assertResponseRedirects();
        $this->entityManager->clear();
        self::assertTrue($this->entityManager->find(UserRole::class, $roles['Selected']->id)->superadmin);
        self::assertFalse($this->entityManager->find(UserRole::class, $roles['Unselected']->id)->superadmin);
    }

    public function testRegularUserCannotSetSuperadminInBulk(): void
    {
        $this->client->loginUser($this->createUser());
        $this->client->request('POST', '/admin/user-role/set-superadmin');
        self::assertResponseStatusCodeSame(403);
    }

    public function testUnsetSuperadminProtectsOwnRolesAndUpdatesOthers(): void
    {
        $admin = $this->createUser(superadmin: true);
        $this->client->loginUser($admin);
        $ownRole = $admin->getActiveUserRoles()[0];
        $otherRole = new UserRole();
        $otherRole->code = 'OTHER';
        $otherRole->name = 'Other';
        $otherRole->superadmin = true;
        $this->entityManager->persist($otherRole);
        $this->entityManager->flush();

        $page = $this->client->request('GET', $this->generateIndexUrl());
        self::assertSelectorExists('.batch-actions .dropdown-menu [data-action-name="setSuperadmin"]');
        self::assertSelectorExists('.batch-actions .dropdown-menu [data-action-name="unsetSuperadmin"]');
        self::assertSelectorExists('.batch-actions .dropdown-menu [data-action-name="batchDelete"]');
        $token = $page->filter('[data-action-name="unsetSuperadmin"]')->attr('data-action-csrf-token');
        $data = [
            'batchActionName' => 'unsetSuperadmin',
            'entityFqcn' => UserRole::class,
            'batchActionEntityIds' => [$otherRole->id, $ownRole->id],
            'batchActionCsrfToken' => $token,
        ];
        $this->client->request('POST', '/admin/user-role/unset-superadmin', $data);
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('#flash-messages', 'You cannot revoke your own superadmin access.');
        self::assertTrue($otherRole->superadmin);
        self::assertTrue($ownRole->superadmin);

        $data['batchActionEntityIds'] = [$otherRole->id];
        $data['batchActionCsrfToken'] = 'invalid';
        $this->client->request('POST', '/admin/user-role/unset-superadmin', $data);
        self::assertResponseStatusCodeSame(403);
        self::assertTrue($otherRole->superadmin);
        $data['batchActionCsrfToken'] = $token;
        $this->client->request('POST', '/admin/user-role/unset-superadmin', $data);
        self::assertResponseRedirects();
        $this->entityManager->clear();
        self::assertFalse($this->entityManager->find(UserRole::class, $otherRole->id)->superadmin);
    }
}
