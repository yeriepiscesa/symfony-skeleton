<?php

namespace App\Tests\Controller\Admin;

use App\Entity\ProfileField;
use App\Entity\ProfileSet;
use App\Entity\ProfileTarget;
use App\Entity\User;
use App\Region\LocalRegionCatalog;
use App\Region\RegionIndex;
use App\Service\ProfilePhotos;
use App\Tests\Controller\ControllerTestCase;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Security\Core\Authentication\Token\RememberMeToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class ProfileOwnerControllerTest extends ControllerTestCase
{
    private string $temp;
    private User $admin;
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->temp = sys_get_temp_dir().'/sim-pb10-'.bin2hex(random_bytes(8));
        mkdir($this->temp, 0700);
        RegionIndex::build(new \PDO('sqlite:'.$this->temp.'/catalog.sqlite'), [[
            'id' => 1, 'iso2' => 'ID', 'name' => 'Indonesia',
            'states' => [['id' => 10, 'iso2' => 'JB', 'name' => 'West Java', 'cities' => [['id' => 20, 'name' => 'Bandung']]]],
        ]], [
            ['id' => 20, 'name' => 'Bandung', 'country_id' => 1, 'country_code' => 'ID', 'country_name' => 'Indonesia', 'state_id' => 10, 'state_code' => 'JB', 'state_name' => 'West Java'],
        ]);
        $container = self::getContainer();
        $validator = $container->get(ValidatorInterface::class);
        self::assertInstanceOf(ValidatorInterface::class, $validator);
        $container->set(LocalRegionCatalog::class, new LocalRegionCatalog($this->temp.'/catalog.sqlite'));
        $container->set(ProfilePhotos::class, new ProfilePhotos($validator, $this->temp.'/private'));
        $this->seedProfiles();
        $this->admin = $this->createUser(true);
        $this->owner = $this->createUser();
        $this->owner->replaceProfileData(['personal' => ['secret' => 'classified', 'bio' => 'Visible bio']]);
        $this->entityManager->flush();
    }

    protected function tearDown(): void
    {
        if (isset($this->temp)) {
            (new Filesystem())->remove($this->temp);
        }
        parent::tearDown();
    }

    public function testOwnerSeesReadableFieldsAndSavesWritableValues(): void
    {
        $this->client->loginUser($this->owner);
        $page = $this->client->request('GET', '/admin/profile');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[name="form[profile][personal][note]"]');
        self::assertSelectorExists('[name="form[profile][personal][photo][file]"]');
        self::assertSelectorExists('[name="form[profile][personal][region][country_code]"]');
        self::assertSelectorExists('[name="form[profile][personal][bio]"][disabled]');
        self::assertSelectorNotExists('[name="form[profile][personal][secret]"]');
        self::assertStringNotContainsString('classified', (string) $this->client->getResponse()->getContent());
        self::assertStringContainsString('Visible bio', (string) $this->client->getResponse()->getContent());
        self::assertStringContainsString('&lt;b&gt;Markup&lt;/b&gt;', (string) $this->client->getResponse()->getContent());
        self::assertStringContainsString('Data by Countries States Cities Database', (string) $this->client->getResponse()->getContent());

        $form = $page->filter('button[type=submit]')->form();
        $form->disableValidation();
        $form['form[profile][personal][note]'] = 'Owner note';
        $form['form[profile][personal][region][country_code]'] = 'ID';
        $form['form[profile][personal][region][state_id]'] = '10';
        $form['form[profile][personal][region][city_id]'] = '20';
        $form['form[currentPassword]'] = $this->password;
        $this->client->submit($form);
        self::assertResponseRedirects('/admin/profile');

        $saved = $this->entityManager->find(User::class, $this->owner->id);
        self::assertInstanceOf(User::class, $saved);
        self::assertSame('Owner note', $saved->getProfileData()['personal']['note'] ?? null);
        self::assertSame(['country_code' => 'ID', 'state_id' => 10, 'city_id' => 20], $saved->getProfileData()['personal']['region'] ?? null);
        self::assertSame('classified', $saved->getProfileData()['personal']['secret'] ?? null);
        self::assertSame('Visible bio', $saved->getProfileData()['personal']['bio'] ?? null);

        $this->client->request('GET', '/admin/profile?_locale=id');
        self::assertStringContainsString('Catatan', (string) $this->client->getResponse()->getContent());
        self::assertStringContainsString('Profil saya', (string) $this->client->getResponse()->getContent());
        self::assertNotNull($saved->id);
        $this->client->request('GET', '/profiles/user/'.$saved->id.'/fields/personal.region/regions?country=ID');
        self::assertResponseIsSuccessful();
    }

    public function testPhotoUploadReplaceDeleteAndWrongPassword(): void
    {
        $this->client->loginUser($this->owner);
        $page = $this->client->request('GET', '/admin/profile');
        $form = $page->filter('button[type=submit]')->form();
        $form['form[currentPassword]'] = bin2hex(random_bytes(16));
        $photo = $form['form[profile][personal][photo][file]'];
        self::assertInstanceOf(FileFormField::class, $photo);
        $photo->upload($this->upload()->getPathname());
        $this->client->submit($form);
        self::assertResponseIsUnprocessable();
        $this->entityManager->clear();
        $unchanged = $this->entityManager->find(User::class, $this->owner->id);
        self::assertInstanceOf(User::class, $unchanged);
        self::assertArrayNotHasKey('photo', $unchanged->getProfileData()['personal'] ?? []);

        $page = $this->client->request('GET', '/admin/profile');
        $form = $page->filter('button[type=submit]')->form();
        $form['form[currentPassword]'] = $this->password;
        $photo = $form['form[profile][personal][photo][file]'];
        self::assertInstanceOf(FileFormField::class, $photo);
        $photo->upload($this->upload()->getPathname());
        $this->client->submit($form);
        self::assertResponseRedirects('/admin/profile');
        $uploaded = $this->entityManager->find(User::class, $this->owner->id);
        self::assertInstanceOf(User::class, $uploaded);
        $firstId = $uploaded->getProfileData()['personal']['photo'] ?? null;
        self::assertIsString($firstId);
        self::assertFileExists($this->temp.'/private/'.$firstId);
        self::assertNotNull($uploaded->id);
        $this->client->request('GET', '/profiles/user/'.$uploaded->id.'/fields/personal.photo/photo');
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString($firstId, (string) $this->client->getRequest()->getUri());

        $page = $this->client->request('GET', '/admin/profile');
        self::assertSelectorExists('img[src$="/fields/personal.photo/photo"]');
        $form = $page->filter('button[type=submit]')->form();
        $form['form[currentPassword]'] = $this->password;
        $photo = $form['form[profile][personal][photo][file]'];
        self::assertInstanceOf(FileFormField::class, $photo);
        $photo->upload($this->upload()->getPathname());
        $this->client->submit($form);
        self::assertResponseRedirects('/admin/profile');
        $replaced = $this->entityManager->find(User::class, $this->owner->id);
        self::assertInstanceOf(User::class, $replaced);
        $secondId = $replaced->getProfileData()['personal']['photo'] ?? null;
        self::assertIsString($secondId);
        self::assertNotSame($firstId, $secondId);
        self::assertFileDoesNotExist($this->temp.'/private/'.$firstId);
        self::assertFileExists($this->temp.'/private/'.$secondId);

        $page = $this->client->request('GET', '/admin/profile');
        $form = $page->filter('button[type=submit]')->form();
        $form['form[currentPassword]'] = $this->password;
        $form['form[profile][personal][photo][remove]'] = '1';
        $this->client->submit($form);
        self::assertResponseRedirects('/admin/profile');
        $cleared = $this->entityManager->find(User::class, $this->owner->id);
        self::assertInstanceOf(User::class, $cleared);
        self::assertArrayNotHasKey('photo', $cleared->getProfileData()['personal'] ?? []);
        self::assertFileDoesNotExist($this->temp.'/private/'.$secondId);
        self::assertNotNull($cleared->id);
        $this->client->request('GET', '/profiles/user/'.$cleared->id.'/fields/personal.photo/photo');
        self::assertResponseStatusCodeSame(404);
    }

    public function testHiddenReadonlyCsrfPasswordAndAccessStayClosed(): void
    {
        $this->client->request('GET', '/admin/profile');
        self::assertResponseRedirects('/login');

        $storage = self::getContainer()->get('security.untracked_token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $storage);
        $storage->setToken(new RememberMeToken($this->owner, 'main'));
        $this->client->request('GET', '/admin/profile');
        self::assertContains($this->client->getResponse()->getStatusCode(), [302, 403]);

        $this->client->loginUser($this->owner);
        $page = $this->client->request('GET', '/admin/profile');
        $token = $page->filter('[name="form[_token]"]')->attr('value');
        self::assertIsString($token);
        $this->client->request('POST', '/admin/profile', [
            'form' => [
                'firstName' => 'Test',
                'lastName' => 'Reader',
                'email' => 'reader@example.org',
                'currentPassword' => $this->password,
                'profile' => ['personal' => ['secret' => 'injected']],
                '_token' => $token,
            ],
        ]);
        self::assertResponseIsUnprocessable();
        $this->entityManager->clear();
        $afterHidden = $this->entityManager->find(User::class, $this->owner->id);
        self::assertInstanceOf(User::class, $afterHidden);
        self::assertSame('classified', $afterHidden->getProfileData()['personal']['secret'] ?? null);
        self::assertStringNotContainsString('injected', (string) $this->client->getResponse()->getContent());

        $page = $this->client->request('GET', '/admin/profile');
        $token = $page->filter('[name="form[_token]"]')->attr('value');
        self::assertIsString($token);
        $this->client->request('POST', '/admin/profile', [
            'form' => [
                'firstName' => 'Test',
                'lastName' => 'Reader',
                'email' => 'reader@example.org',
                'currentPassword' => $this->password,
                'profile' => ['personal' => ['bio' => 'Hacked bio', 'note' => 'Keep']],
                '_token' => $token,
            ],
        ]);
        self::assertResponseIsUnprocessable();
        $this->entityManager->clear();
        $afterRead = $this->entityManager->find(User::class, $this->owner->id);
        self::assertInstanceOf(User::class, $afterRead);
        self::assertSame('Visible bio', $afterRead->getProfileData()['personal']['bio'] ?? null);

        $page = $this->client->request('GET', '/admin/profile');
        $this->client->request('POST', '/admin/profile', [
            'form' => [
                'firstName' => 'Hacked',
                'email' => 'reader@example.org',
                'currentPassword' => $this->password,
                'profile' => ['personal' => ['note' => 'Nope']],
                '_token' => 'invalid',
            ],
        ]);
        self::assertResponseIsUnprocessable();
        $this->entityManager->clear();
        $afterCsrf = $this->entityManager->find(User::class, $this->owner->id);
        self::assertInstanceOf(User::class, $afterCsrf);
        self::assertSame('Test Reader', (string) $afterCsrf);
        unset($page);

        $next = bin2hex(random_bytes(16));
        $page = $this->client->request('GET', '/admin/profile');
        $form = $page->filter('button[type=submit]')->form();
        $form['form[currentPassword]'] = $this->password;
        $form['form[newPassword][first]'] = $next;
        $form['form[newPassword][second]'] = $next;
        $this->client->submit($form);
        self::assertResponseRedirects('/admin/profile');
        $changed = $this->entityManager->find(User::class, $this->owner->id);
        self::assertInstanceOf(User::class, $changed);
        $hasher = self::getContainer()->get(\Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface::class);
        self::assertInstanceOf(\Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface::class, $hasher);
        self::assertTrue($hasher->isPasswordValid($changed, $next));

        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/admin/profile');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[name="form[profile][personal][secret]"]');
        self::assertNotNull($this->owner->id);
        $this->client->request('GET', '/admin/user/'.$this->owner->id.'/edit');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[name="User[profile][personal][secret]"]');
        $this->client->request('GET', '/admin/user/'.$this->admin->id.'/edit');
        self::assertResponseStatusCodeSame(403);
    }

    private function seedProfiles(): void
    {
        $personal = new ProfileSet('personal', ProfileTarget::User, ['en' => 'Personal', 'id' => 'Pribadi'], active: true);
        foreach ([
            $personal,
            new ProfileField($personal, 'note', 'text', 'text', 'plain', ['en' => 'Note', 'id' => 'Catatan'], ownerAccess: 'edit', active: true),
            new ProfileField($personal, 'photo', 'image', 'file', 'image', ['en' => 'Photo', 'id' => 'Foto'], ownerAccess: 'edit', active: true),
            new ProfileField($personal, 'region', 'region', 'region', 'label', ['en' => 'Region', 'id' => 'Wilayah'], ownerAccess: 'edit', active: true),
            new ProfileField($personal, 'bio', 'text', 'text', 'plain', ['en' => 'Bio', 'id' => 'Bio'], ownerAccess: 'read', active: true),
            new ProfileField($personal, 'secret', 'text', 'text', 'plain', ['en' => 'Secret', 'id' => 'Rahasia'], ownerAccess: 'hidden', active: true),
            new ProfileField($personal, 'markup', 'text', 'text', 'plain', ['en' => '<b>Markup</b>', 'id' => '<b>Markup</b>'], ownerAccess: 'edit', active: true),
        ] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();
    }

    private function upload(): UploadedFile
    {
        $path = $this->temp.'/'.bin2hex(random_bytes(4)).'.png';
        file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));

        return new UploadedFile($path, 'photo.png', 'image/jpeg', test: true);
    }
}
