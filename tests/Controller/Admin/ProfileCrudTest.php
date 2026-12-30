<?php

namespace App\Tests\Controller\Admin;

use App\Controller\Admin\CompanyEntityCrudController;
use App\Controller\Admin\DashboardController;
use App\Controller\Admin\UserCrudController;
use App\Entity\CompanyEntity;
use App\Entity\ProfileField;
use App\Entity\ProfileSet;
use App\Entity\ProfileTarget;
use App\Entity\User;
use App\Region\LocalRegionCatalog;
use App\Region\RegionIndex;
use App\Service\ProfilePhotos;
use App\Tests\Controller\ControllerFixtures;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Controller\CrudControllerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Test\AbstractCrudTestCase;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Security\Core\Authentication\Token\RememberMeToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** @extends AbstractCrudTestCase<CrudControllerInterface<User>> */
final class ProfileCrudTest extends AbstractCrudTestCase
{
    use ControllerFixtures;

    private string $temp;
    private User $admin;
    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->initializeDatabase();
        $this->temp = sys_get_temp_dir().'/sim-pb09-'.bin2hex(random_bytes(8));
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
        $this->reader = $this->createUser();
    }

    protected function tearDown(): void
    {
        if (isset($this->temp)) {
            (new Filesystem())->remove($this->temp);
        }
        parent::tearDown();
    }

    /** @return class-string<CrudControllerInterface<User>> */
    protected function getControllerFqcn(): string
    {
        return UserCrudController::class;
    }

    protected function getDashboardFqcn(): string
    {
        return DashboardController::class;
    }

    public function testCreateAndEditUserProfilePhotoAndIsolation(): void
    {
        $this->client->loginUser($this->admin);
        $page = $this->client->request('GET', $this->generateNewFormUrl());
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[name="User[profile][personal][note]"]');
        self::assertSelectorExists('[name="User[profile][personal][photo][file]"]');
        self::assertSelectorNotExists('[name="CompanyEntity[profile][company][npwp]"]');
        $password = bin2hex(random_bytes(16));
        $photo = $this->upload();
        $form = $page->filter('button.action-saveAndReturn')->form();
        $form['User[username]'] = 'profile.reader';
        $form['User[firstName]'] = 'Profile';
        $form['User[lastName]'] = 'Reader';
        $form['User[email]'] = 'profile.reader@example.org';
        $form['User[newPassword][first]'] = $password;
        $form['User[newPassword][second]'] = $password;
        $form['User[profile][personal][note]'] = 'Hello';
        $userPhoto = $form['User[profile][personal][photo][file]'];
        self::assertInstanceOf(FileFormField::class, $userPhoto);
        $userPhoto->upload($photo->getPathname());
        $this->client->submit($form);
        self::assertResponseRedirects();

        $created = $this->entityManager->getRepository(User::class)->findOneBy(['username' => 'profile.reader']);
        self::assertInstanceOf(User::class, $created);
        self::assertSame(['ROLE_USER'], $created->getRoles());
        self::assertSame('Hello', $created->getProfileData()['personal']['note'] ?? null);
        $photoId = $created->getProfileData()['personal']['photo'] ?? null;
        self::assertIsString($photoId);
        self::assertFileExists($this->temp.'/private/'.$photoId);

        $company = $this->company('BR09', 'Branch Nine');
        self::assertSame([], $company->getProfileData());
        self::assertNull($company->getNpwp());

        self::assertNotNull($created->id);
        $edit = $this->client->request('GET', $this->generateEditFormUrl($created->id).'?_locale=id');
        self::assertSelectorExists('[name="User[profile][personal][note]"]');
        self::assertStringContainsString('Catatan', (string) $this->client->getResponse()->getContent());
        $editForm = $edit->filter('button.action-saveAndReturn')->form();
        $editForm['User[profile][personal][note]'] = 'Updated';
        $this->client->submit($editForm);
        self::assertResponseRedirects();
        $updated = $this->entityManager->find(User::class, $created->id);
        self::assertInstanceOf(User::class, $updated);
        self::assertSame('Updated', $updated->getProfileData()['personal']['note'] ?? null);
        self::assertSame($photoId, $updated->getProfileData()['personal']['photo'] ?? null);
        self::assertSame(['ROLE_USER'], $updated->getRoles());
    }

    public function testCompanyProfileNpwpDuplicateSearchAndDirectAccess(): void
    {
        $this->client->loginUser($this->admin);
        $page = $this->client->request('GET', $this->companyUrl('new'));
        self::assertSelectorExists('[name="CompanyEntity[profile][company][npwp]"]');
        self::assertSelectorNotExists('[name="User[profile][personal][note]"]');
        $form = $page->filter('button.action-saveAndReturn')->form();
        $form->disableValidation();
        $form['CompanyEntity[code]'] = 'NP01';
        $form['CompanyEntity[name]'] = 'Npwp One';
        $form['CompanyEntity[profile][company][npwp]'] = '00.01-2';
        $form['CompanyEntity[profile][company][address]'] = 'Street';
        $form['CompanyEntity[profile][company][region][country_code]'] = 'ID';
        $form['CompanyEntity[profile][company][region][state_id]'] = '10';
        $form['CompanyEntity[profile][company][region][city_id]'] = '20';
        $photo = $this->upload();
        $companyPhoto = $form['CompanyEntity[profile][company][photo][file]'];
        self::assertInstanceOf(FileFormField::class, $companyPhoto);
        $companyPhoto->upload($photo->getPathname());
        $this->client->submit($form);
        self::assertResponseRedirects();

        $first = $this->entityManager->getRepository(CompanyEntity::class)->findOneBy(['code' => 'NP01']);
        self::assertInstanceOf(CompanyEntity::class, $first);
        self::assertSame('00012', $first->getNpwp());
        self::assertSame('Street', $first->getProfileData()['company']['address'] ?? null);
        self::assertSame(['country_code' => 'ID', 'state_id' => 10, 'city_id' => 20], $first->getProfileData()['company']['region'] ?? null);
        self::assertArrayNotHasKey('npwp', $first->getProfileData()['company']);
        $photoId = $first->getProfileData()['company']['photo'] ?? null;
        self::assertIsString($photoId);

        $page = $this->client->request('GET', $this->companyUrl('new'));
        $form = $page->filter('button.action-saveAndReturn')->form();
        $form['CompanyEntity[code]'] = 'NP02';
        $form['CompanyEntity[name]'] = 'Npwp Two';
        $form['CompanyEntity[profile][company][npwp]'] = '00012';
        $invalid = $this->client->submit($form);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('This NPWP is already in use.', (string) $this->client->getResponse()->getContent());
        self::assertNull($this->entityManager->getRepository(CompanyEntity::class)->findOneBy(['code' => 'NP02']));

        $index = $this->client->request('GET', $this->companyUrl('index'));
        self::assertSelectorExists('form[name="npwp_search"]');
        self::assertStringNotContainsString('00012', (string) $this->client->getResponse()->getContent());
        $this->client->request('GET', $this->companyUrl('index', query: '00012'));
        $this->assertIndexPageEntityCount(0);
        $this->client->request('GET', $this->companyUrl('index', query: 'Street'));
        $this->assertIndexPageEntityCount(0);

        $search = $index->filter('form[name="npwp_search"]')->form();
        $search['npwp_search[npwp]'] = '00.01-2';
        $this->client->submit($search);
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorExists('[name="CompanyEntity[profile][company][npwp]"]');
        self::assertStringContainsString('Npwp One', (string) $this->client->getResponse()->getContent());

        $index = $this->client->request('GET', $this->companyUrl('index').(str_contains($this->companyUrl('index'), '?') ? '&' : '?').'_locale=id');
        $empty = $index->filter('form[name="npwp_search"]')->form();
        $empty['npwp_search[npwp]'] = '';
        $this->client->submit($empty);
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertStringContainsString('Masukkan NPWP.', (string) $this->client->getResponse()->getContent());

        $this->client->request('POST', $this->companyUrl('npwpSearch'), ['npwp_search' => ['npwp' => '00012']]);
        self::assertContains($this->client->getResponse()->getStatusCode(), [302, 403, 422]);

        self::assertNotNull($first->id);
        $edit = $this->client->request('GET', $this->companyUrl('edit', $first->id));
        $editForm = $edit->filter('button.action-saveAndReturn')->form();
        $editForm['CompanyEntity[profile][company][address]'] = 'Avenue';
        $this->client->submit($editForm);
        self::assertResponseRedirects();
        $updated = $this->entityManager->find(CompanyEntity::class, $first->id);
        self::assertInstanceOf(CompanyEntity::class, $updated);
        self::assertSame('00012', $updated->getNpwp());
        self::assertSame('Avenue', $updated->getProfileData()['company']['address'] ?? null);

        $this->client->loginUser($this->reader);
        $this->client->request('GET', $this->companyUrl('index'));
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', $this->companyUrl('npwpSearch'));
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/profiles/company_entity/new/fields/company.region/regions');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', $this->generateEditFormUrl($this->admin->id ?? 0));
        self::assertResponseStatusCodeSame(403);
    }

    public function testGuestRememberMeAndSelfEditStayClosed(): void
    {
        $this->client->request('GET', $this->generateNewFormUrl());
        self::assertResponseRedirects('/login');
        $this->client->request('GET', '/profiles/user/new/fields/personal.region/regions');
        self::assertResponseRedirects('/login');

        $storage = self::getContainer()->get('security.untracked_token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $storage);
        $storage->setToken(new RememberMeToken($this->admin, 'main'));
        $this->client->request('GET', $this->generateNewFormUrl());
        self::assertContains($this->client->getResponse()->getStatusCode(), [302, 403]);

        $this->client->loginUser($this->admin);
        self::assertNotNull($this->admin->id);
        $this->client->request('GET', $this->generateEditFormUrl($this->admin->id));
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/profiles/user/new/fields/personal.region/regions?country=ID');
        self::assertResponseIsSuccessful();
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        self::assertSame([['value' => 10, 'label' => 'West Java']], $payload['items'] ?? null);
    }

    public function testUserGroupsAndRolesStayUnchanged(): void
    {
        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/admin/user-group/new');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[name*="[profile]"]');
        $this->client->request('GET', '/admin/user-role/new');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[name*="[profile]"]');
        self::assertSelectorExists('[name="UserRole[level]"]');
    }

    private function seedProfiles(): void
    {
        $personal = new ProfileSet('personal', ProfileTarget::User, ['en' => 'Personal', 'id' => 'Pribadi'], active: true);
        $company = new ProfileSet('company', ProfileTarget::CompanyEntity, ['en' => 'Company', 'id' => 'Perusahaan'], active: true);
        foreach ([
            $personal, $company,
            new ProfileField($personal, 'note', 'text', 'text', 'plain', ['en' => 'Note', 'id' => 'Catatan'], ownerAccess: 'edit', active: true),
            new ProfileField($personal, 'photo', 'image', 'file', 'image', ['en' => 'Photo', 'id' => 'Foto'], ownerAccess: 'edit', active: true),
            new ProfileField($personal, 'region', 'region', 'region', 'label', ['en' => 'Region', 'id' => 'Wilayah'], ownerAccess: 'edit', active: true),
            new ProfileField($company, 'address', 'text', 'textarea', 'lines', ['en' => 'Address', 'id' => 'Alamat'], active: true),
            new ProfileField($company, 'npwp', 'text', 'text', 'plain', ['en' => 'NPWP', 'id' => 'NPWP'], active: true),
            new ProfileField($company, 'photo', 'image', 'file', 'image', ['en' => 'Photo', 'id' => 'Foto'], active: true),
            new ProfileField($company, 'region', 'region', 'region', 'label', ['en' => 'Region', 'id' => 'Wilayah'], active: true),
        ] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();
    }

    private function company(string $code, string $name): CompanyEntity
    {
        $company = new CompanyEntity();
        $company->code = $code;
        $company->name = $name;
        $this->entityManager->persist($company);
        $this->entityManager->flush();

        return $company;
    }

    private function upload(): UploadedFile
    {
        $path = $this->temp.'/'.bin2hex(random_bytes(4)).'.png';
        file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));

        return new UploadedFile($path, 'photo.png', 'image/jpeg', test: true);
    }

    private function companyUrl(string $action, ?int $id = null, ?string $query = null): string
    {
        $generator = self::getContainer()->get(\EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface::class);
        self::assertInstanceOf(\EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface::class, $generator);
        $generator->unsetAll()->setController(CompanyEntityCrudController::class)->setAction($action);
        if (null !== $id) {
            $generator->setEntityId($id);
        }
        if (null !== $query) {
            $generator->set('query', $query);
        }

        return $generator->generateUrl();
    }
}
