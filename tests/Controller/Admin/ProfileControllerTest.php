<?php

namespace App\Tests\Controller\Admin;

use App\Tests\Controller\ControllerTestCase;

final class ProfileControllerTest extends ControllerTestCase
{
    public function testGuestMustLogIn(): void
    {
        $this->client->request('GET', '/admin/profile');
        self::assertResponseRedirects('/login');
    }

    public function testChangingNameRequiresTheCurrentPassword(): void
    {
        $this->client->loginUser($this->createUser());
        $this->client->request('GET', '/admin/profile');
        self::assertSelectorExists('#form_currentPassword');
        self::assertSelectorExists('#form_newPassword_first');
        self::assertSelectorExists('script[src$="/js/password-toggle.js"]');
        $this->client->submitForm('Save changes', [
            'form[fullName]' => 'Updated Reader',
            'form[currentPassword]' => bin2hex(random_bytes(16)),
        ]);
        self::assertResponseIsUnprocessable();
        $this->client->request('GET', '/admin/profile');
        self::assertInputValueSame('form[fullName]', 'Test Reader');

        $this->client->submitForm('Save changes', [
            'form[fullName]' => 'Updated Reader',
            'form[currentPassword]' => $this->password,
        ]);
        self::assertResponseRedirects('/admin/profile');
        $this->client->followRedirect();
        self::assertInputValueSame('form[fullName]', 'Updated Reader');
    }
}
