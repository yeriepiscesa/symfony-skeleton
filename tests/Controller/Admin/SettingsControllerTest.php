<?php

namespace App\Tests\Controller\Admin;

use App\Tests\Controller\ControllerTestCase;

final class SettingsControllerTest extends ControllerTestCase
{
    public function testRegularUserCannotReadOrSaveSettings(): void
    {
        $this->client->loginUser($this->createUser());
        foreach (['GET', 'POST'] as $method) {
            $this->client->request($method, '/admin/settings');
            self::assertResponseStatusCodeSame(403);
        }
    }

    public function testSettingsAreValidatedAndAppliedAcrossPages(): void
    {
        $this->client->loginUser($this->createUser(superadmin: true));
        $this->client->request('GET', '/admin/settings');
        self::assertInputValueSame('form[application_name]', 'SIM');
        $this->client->submitForm('Save changes', ['form[application_name]' => '']);
        self::assertResponseIsUnprocessable();

        $this->client->submitForm('Save changes', [
            'form[application_name]' => 'SIM & Co',
            'form[number_format]' => '1.234,56',
            'form[default_language]' => 'id',
        ]);
        self::assertResponseRedirects('/admin/settings');
        $this->client->followRedirect();
        self::assertSelectorTextContains('#saved-formats', '1.234,56');
        $this->client->request('GET', '/admin');
        self::assertSelectorTextSame('#header-logo', 'SIM & Co');
        self::assertPageTitleSame('Dasbor Aplikasi');
        self::assertSelectorTextSame('h1', 'Dasbor Aplikasi');
    }
}
