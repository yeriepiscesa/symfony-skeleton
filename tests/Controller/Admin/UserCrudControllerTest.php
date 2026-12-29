<?php

namespace App\Tests\Controller\Admin;

use App\Controller\Admin\UserCrudController;
use App\Entity\User;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use Symfony\Component\DomCrawler\Crawler;

/** @extends CrudControllerTestCase<User> */
final class UserCrudControllerTest extends CrudControllerTestCase
{
    protected function getControllerFqcn(): string
    {
        return UserCrudController::class;
    }

    public function testSearchExcludesProfileData(): void
    {
        $reader = $this->createUser();
        $reader->replaceProfileData(['personal' => ['privatefield' => true]]);
        $this->client->loginUser($this->createUser(superadmin: true));

        foreach (['reader' => 1, 'Test Reader' => 1, 'reader@example.org' => 1, 'privatefield' => 0] as $query => $count) {
            $this->client->request('GET', $this->generateIndexUrl($query));
            self::assertResponseIsSuccessful();
            $this->assertIndexPageEntityCount($count);
        }
    }

    public function testCannotEditOwnAccountFromCrud(): void
    {
        $admin = $this->createUser(superadmin: true);
        $this->client->loginUser($admin);
        self::assertNotNull($admin->id);
        $this->client->request('GET', $this->generateIndexUrl());
        self::assertResponseIsSuccessful();
        $this->assertIndexEntityActionNotExists(Action::EDIT, $admin->id);
        $this->client->request('GET', $this->generateEditFormUrl($admin->id));
        self::assertResponseStatusCodeSame(403);
    }

    public function testCreatingAUserRequiresMatchingPasswords(): void
    {
        $this->client->loginUser($this->createUser(superadmin: true));
        $page = $this->client->request('GET', $this->generateNewFormUrl());
        $sections = $page->filter('.form-fieldset');
        self::assertSame(['User Data', 'Memberships'], $sections->filter('.form-fieldset-title')->each(static fn (Crawler $title) => $title->text()));
        self::assertSelectorExists('#User_username.form-control');
        self::assertSelectorExists('#User_fullName.form-control');
        self::assertSelectorExists('#User_email.form-control');
        self::assertSelectorExists('#User_active');
        self::assertSelectorExists('.form-group #User_username');
        self::assertCount(1, $sections->eq(0)->filter('#User_newPassword_first'));
        self::assertCount(7, $sections->eq(1)->filter('table[aria-label="Memberships"] th'));
        $prototype = $page->filter('[data-ea-collection-field]')->attr('data-prototype');
        $row = new Crawler('<table><tbody>'.$prototype.'</tbody></table>');
        self::assertCount(7, $row->filter('tr.field-collection-item > td'));
        self::assertCount(2, $row->filter('input[type="checkbox"][aria-label]'));
        $password = bin2hex(random_bytes(16));
        $values = [
            'User[username]' => 'new.reader',
            'User[fullName]' => 'New Reader',
            'User[email]' => 'new.reader@example.org',
            'User[newPassword][first]' => $password,
            'User[newPassword][second]' => bin2hex(random_bytes(16)),
        ];
        $invalid = $this->client->submit($page->filter('button.action-saveAndReturn')->form(), $values);
        self::assertSelectorTextContains('#main', 'Passwords do not match');
        $repository = $this->entityManager->getRepository(User::class);
        self::assertSame(0, $repository->count(['username' => 'new.reader']));

        $values['User[newPassword][second]'] = $password;
        $this->client->submit($invalid->filter('button.action-saveAndReturn')->form(), $values);
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('tbody', 'New Reader');
        $created = $repository->findOneBy(['username' => 'new.reader']);
        self::assertNotNull($created);
        self::assertSame(['ROLE_USER'], $created->getRoles());
        self::assertTrue($this->hasher->isPasswordValid($created, $password));
    }

    public function testCanEditAnotherUserWithoutChangingTheirPassword(): void
    {
        $reader = $this->createUser();
        $hash = $reader->getPassword();
        $this->client->loginUser($this->createUser(superadmin: true));
        self::assertNotNull($reader->id);
        $page = $this->client->request('GET', $this->generateEditFormUrl($reader->id).'?_locale=id');
        self::assertResponseIsSuccessful();
        self::assertSame(
            ['Data Pengguna', 'Keanggotaan'],
            $page->filter('.form-fieldset-title')->each(static fn (Crawler $title) => $title->text()),
        );
        $this->client->submit($page->filter('button.action-saveAndReturn')->form(), [
            'User[fullName]' => 'Updated Reader',
        ]);
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('tbody', 'Updated Reader');
        $updated = $this->entityManager->find(User::class, $reader->id);
        self::assertNotNull($updated);
        self::assertSame($hash, $updated->getPassword());
        $this->assertIndexEntityActionNotExists(Action::DELETE, $reader->id);
    }
}
