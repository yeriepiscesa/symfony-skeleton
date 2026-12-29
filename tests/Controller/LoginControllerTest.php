<?php

namespace App\Tests\Controller;

final class LoginControllerTest extends ControllerTestCase
{
    public function testLoginUsesSessionLanguageAndAcceptsEmail(): void
    {
        $user = $this->createUser();
        $this->client->request('GET', '/login?_locale=id');
        self::assertSelectorTextContains('body', 'Nama pengguna atau email');
        $page = $this->client->request('GET', '/login');
        self::assertSelectorTextContains('body', 'Nama pengguna atau email');

        $this->client->submit($page->filter('form')->form(), [
            '_username' => $user->email,
            '_password' => $this->password,
        ]);
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertRouteSame('admin');
        self::assertSelectorTextContains('body', 'Dasbor Aplikasi');
        $this->client->request('GET', '/login');
        self::assertResponseRedirects('/admin');
    }

    public function testWrongPasswordKeepsTheDashboardPrivate(): void
    {
        $user = $this->createUser();
        $page = $this->client->request('GET', '/login');
        $this->client->submit($page->filter('form')->form(), [
            '_username' => $user->username,
            '_password' => bin2hex(random_bytes(16)),
        ]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Invalid credentials');
        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('http://localhost/login');
    }
}
