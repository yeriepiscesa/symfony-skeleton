<?php

namespace App\Tests\Controller\Admin;

use App\Tests\Controller\ControllerTestCase;

final class DashboardControllerTest extends ControllerTestCase
{
    public function testRegularUserSeesOnlyPersonalNavigation(): void
    {
        $this->client->loginUser($this->createUser());
        $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Application Dashboard');
        self::assertSelectorExists('a[href$="/admin/profile"]');
        self::assertSelectorTextNotContains('body', 'User Management');
        self::assertSelectorNotExists('a[href$="/admin/company-entity"]');
        self::assertSelectorNotExists('a[href$="/admin/settings"]');
    }

    public function testSuperadminSeesAllManagementLinks(): void
    {
        $this->client->loginUser($this->createUser(superadmin: true));
        $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
        foreach (['user', 'user-group', 'user-role'] as $path) {
            self::assertSelectorExists('li.has-submenu:contains("User Management") a[href$="/admin/'.$path.'"]');
        }
        self::assertSelectorCount(1, 'a[href$="/admin/company-entity"]');
        self::assertSelectorTextSame('li.has-submenu:contains("Application") a[href$="/admin/company-entity"]', 'Entity');
        self::assertSelectorTextSame('li.has-submenu:contains("Application") a[href$="/admin/settings"]', 'Settings');
        $this->client->request('GET', '/admin/company-entity?_locale=id');
        self::assertSelectorTextSame('li.has-submenu:contains("Aplikasi") a[href$="/admin/company-entity"]', 'Entitas');
        self::assertSelectorTextContains('h1', 'Entitas Perusahaan');
    }
}
