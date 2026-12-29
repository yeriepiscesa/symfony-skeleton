<?php

namespace App\Tests\Controller;

final class LoginControllerTest extends ControllerTestCase
{
    public function testLoginUsesSessionLanguageAndAcceptsEmail(): void
    {
        $user = $this->createUser();
        $this->client->request('GET', '/login?_locale=id');
        self::assertSelectorTextContains('body', 'Nama pengguna atau email');
        self::assertSelectorExists('.auth-shell');
        self::assertSelectorExists('.auth-aside');
        self::assertSelectorExists('.auth-language a.is-active[lang="id"]');
        self::assertSelectorExists('#password');
        self::assertSelectorExists('#remember_me');
        self::assertSelectorExists('button[type="submit"]');
        self::assertSelectorExists('script[src$="/js/password-toggle.js"]');
        self::assertStringContainsString('#2563eb', (string) $this->client->getResponse()->getContent());
        self::assertStringContainsString('fas fa-arrow-right', (string) $this->client->getResponse()->getContent());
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
        self::assertSelectorExists('.alert.alert-danger.alert-dismissible [data-bs-dismiss="alert"]');
        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('http://localhost/login');
    }
}
