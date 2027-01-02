<?php

namespace App\Tests\Controller\Admin;

use App\Entity\Option;
use App\Tests\Controller\ControllerTestCase;
use Symfony\Component\DomCrawler\Field\FileFormField;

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
        $crawler = $this->client->request('GET', '/admin/settings');
        self::assertInputValueSame('form[application_name]', 'SIM');
        self::assertInputValueSame('form[flash_toast_autohide_seconds]', '6');
        $toastPosition = $crawler->filter('select[name="form[flash_toast_position]"]');
        self::assertGreaterThan(0, $toastPosition->count());
        self::assertSame('bottom-right', $toastPosition->filter('option[selected]')->attr('value'));
        self::assertSelectorExists('#form_login_image');
        self::assertSelectorExists('#form_copyright');
        $this->client->submitForm('Save changes', ['form[application_name]' => '']);
        self::assertResponseIsUnprocessable();

        $this->client->submitForm('Save changes', [
            'form[application_name]' => 'SIM & Co',
            'form[copyright]' => '© 2026 SIM',
            'form[number_format]' => '1.234,56',
            'form[default_language]' => 'id',
        ]);
        self::assertResponseRedirects('/admin/settings');
        $this->client->followRedirect();
        self::assertSelectorExists('#flash-messages .alert.alert-dismissible [data-bs-dismiss="alert"]');
        self::assertSelectorTextContains('#saved-formats', '1.234,56');
        $this->client->request('GET', '/admin');
        self::assertSelectorTextSame('#header-logo', 'SIM & Co');
        self::assertPageTitleSame('Dasbor Aplikasi');
        self::assertSelectorTextSame('h1', 'Dasbor Aplikasi');
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', '/login');
        self::assertSelectorTextSame('.auth-copyright', '© 2026 SIM');
    }

    public function testSidebarWidthRejectsInvalidInput(): void
    {
        $this->client->loginUser($this->createUser(superadmin: true));
        foreach (['199', '401', '300.5', '300px'] as $width) {
            $this->client->request('GET', '/admin/settings?_locale=id');
            $this->client->submitForm('Simpan perubahan', ['form[sidebar_width]' => $width]);
            self::assertResponseIsUnprocessable();
            self::assertSelectorTextContains('.invalid-feedback', 'Masukkan bilangan bulat antara 200 dan 400.');
        }
    }

    public function testLoginImageCanBeUploadedAndShownOnTheSignInPage(): void
    {
        $this->client->loginUser($this->createUser(superadmin: true));
        $crawler = $this->client->request('GET', '/admin/settings');
        $form = $crawler->selectButton('Save changes')->form();
        $upload = $form['form[login_image]'];
        self::assertInstanceOf(FileFormField::class, $upload);
        $upload->upload($this->pngPath());
        $this->client->submit($form);
        self::assertResponseRedirects('/admin/settings');
        $this->client->followRedirect();
        self::assertSelectorExists('img[alt="Current login image"]');

        $filename = $this->entityManager->find(Option::class, 'login_image')?->value;
        self::assertIsString($filename);
        self::assertNotSame('', $filename);

        $this->client->getCookieJar()->clear();
        $this->client->request('GET', '/login');
        self::assertSelectorExists('.auth-aside.has-cover .auth-cover[src$="/uploads/logos/'.$filename.'"]');

        $stored = dirname(__DIR__, 3).'/public/uploads/logos/'.$filename;
        if (is_file($stored)) {
            unlink($stored);
        }
    }

    private function pngPath(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'login');
        self::assertNotFalse($path);
        $png = $path.'.png';
        rename($path, $png);
        file_put_contents($png, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true));

        return $png;
    }
}
