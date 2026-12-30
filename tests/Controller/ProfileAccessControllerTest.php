<?php

namespace App\Tests\Controller;

use App\Entity\CompanyEntity;
use App\Entity\ProfileField;
use App\Entity\ProfileSet;
use App\Entity\ProfileTarget;
use App\Entity\User;
use App\Region\LocalRegionCatalog;
use App\Region\RegionIndex;
use App\Service\ProfileFormFactory;
use App\Service\ProfilePhotos;
use App\Service\ProfileValues;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Security\Core\Authentication\Token\RememberMeToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\LocaleAwareInterface;

final class ProfileAccessControllerTest extends ControllerTestCase
{
    private string $temp;
    private User $admin;
    private User $owner;
    private User $other;
    private CompanyEntity $company;
    private ProfileField $photo;
    private ProfileField $region;
    private ProfileField $hidden;

    protected function setUp(): void
    {
        parent::setUp();
        $this->temp = sys_get_temp_dir().'/sim-pb08-'.bin2hex(random_bytes(8));
        mkdir($this->temp, 0700);
        RegionIndex::build(new \PDO('sqlite:'.$this->temp.'/catalog.sqlite'), [[
            'id' => 1, 'iso2' => 'ID', 'name' => 'Indonesia',
            'states' => [['id' => 10, 'iso2' => 'JB', 'name' => 'West Java', 'cities' => [['id' => 20, 'name' => 'Bandung']]]],
        ], [
            'id' => 2, 'iso2' => 'SG', 'name' => 'Singapore', 'states' => [], 'cities' => [['id' => 30, 'name' => 'Singapore']],
        ]], [
            ['id' => 20, 'name' => 'Bandung', 'country_id' => 1, 'country_code' => 'ID', 'country_name' => 'Indonesia', 'state_id' => 10, 'state_code' => 'JB', 'state_name' => 'West Java'],
            ['id' => 30, 'name' => 'Singapore', 'country_id' => 2, 'country_code' => 'SG', 'country_name' => 'Singapore', 'state_id' => null, 'state_code' => null, 'state_name' => null],
        ]);
        $container = self::getContainer();
        $validator = $container->get(ValidatorInterface::class);
        self::assertInstanceOf(ValidatorInterface::class, $validator);
        $container->set(LocalRegionCatalog::class, new LocalRegionCatalog($this->temp.'/catalog.sqlite'));
        $container->set(ProfilePhotos::class, new ProfilePhotos($validator, $this->temp.'/private'));

        $this->admin = $this->createUser(true);
        $this->owner = $this->user('owner');
        $this->other = $this->user('other');
        $this->company = new CompanyEntity();
        $this->company->code = $this->company->name = 'A';
        $this->entityManager->persist($this->company);

        $label = ['en' => 'Photo', 'id' => 'Foto'];
        $personal = new ProfileSet('personal', ProfileTarget::User, ['en' => 'Personal'], active: true);
        $company = new ProfileSet('company', ProfileTarget::CompanyEntity, ['en' => 'Company'], active: true);
        $this->photo = new ProfileField($personal, 'photo', 'image', 'file', 'image', $label, ownerAccess: 'edit', active: true);
        $this->region = new ProfileField($personal, 'region', 'region', 'region', 'label', ['en' => 'Region', 'id' => 'Wilayah'], ownerAccess: 'read', active: true);
        $this->hidden = new ProfileField($personal, 'secret', 'region', 'region', 'label', ['en' => 'Secret'], ownerAccess: 'hidden', active: true);
        foreach ([
            $personal, $company, $this->photo, $this->region, $this->hidden,
            new ProfileField($company, 'photo', 'image', 'file', 'image', $label, active: true),
            new ProfileField($company, 'region', 'region', 'region', 'label', ['en' => 'Region', 'id' => 'Wilayah'], active: true),
        ] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();
    }

    protected function tearDown(): void
    {
        if (isset($this->temp)) {
            (new Filesystem())->remove($this->temp);
        }
        parent::tearDown();
    }

    public function testGuestAndRememberMeCannotReadRoutes(): void
    {
        $photo = '/profiles/user/'.$this->owner->id.'/fields/personal.photo/photo';
        $search = '/profiles/user/'.$this->owner->id.'/fields/personal.region/regions';
        $this->client->request('GET', $photo);
        self::assertResponseRedirects('/login');
        $this->client->request('GET', $search);
        self::assertResponseRedirects('/login');
        $this->client->request('GET', '/profiles/user/new/fields/personal.region/regions');
        self::assertResponseRedirects('/login');

        $storage = self::getContainer()->get('security.untracked_token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $storage);
        $storage->setToken(new RememberMeToken($this->owner, 'main'));
        $this->client->request('GET', $photo);
        self::assertContains($this->client->getResponse()->getStatusCode(), [302, 403]);
        $this->client->request('GET', $search);
        self::assertContains($this->client->getResponse()->getStatusCode(), [302, 403]);
    }

    public function testSearchHonorsLocaleHierarchyAndAccess(): void
    {
        $this->client->loginUser($this->owner);
        $base = '/profiles/user/'.$this->owner->id.'/fields/personal.region/regions';
        $this->client->request('GET', $base.'?_locale=id');
        self::assertResponseIsSuccessful();
        $countries = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($countries);
        self::assertIsArray($countries['items'] ?? null);
        self::assertContains(['value' => 'ID', 'label' => 'Indonesia'], $countries['items']);

        $this->client->request('GET', $base.'?country=ID&_locale=en');
        self::assertResponseIsSuccessful();
        $states = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($states);
        self::assertSame([['value' => 10, 'label' => 'West Java']], $states['items'] ?? null);

        $this->client->request('GET', $base.'?country=ID&state=10&q=ban&_locale=id');
        self::assertResponseIsSuccessful();
        $cities = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($cities);
        self::assertSame([['value' => 20, 'label' => 'Bandung']], $cities['items'] ?? null);

        $this->client->request('GET', $base.'?country=SG&state=&q=&_locale=en');
        self::assertResponseIsSuccessful();
        $direct = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($direct);
        self::assertSame([['value' => 30, 'label' => 'Singapore']], $direct['items'] ?? null);

        $this->client->request('GET', '/profiles/user/'.$this->other->id.'/fields/personal.region/regions');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/profiles/user/'.$this->owner->id.'/fields/personal.secret/regions');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/profiles/company_entity/'.$this->company->id.'/fields/company.region/regions');
        self::assertResponseStatusCodeSame(403);

        $region = $this->entityManager->find(ProfileField::class, $this->region->id);
        self::assertInstanceOf(ProfileField::class, $region);
        $region->active = false;
        $this->entityManager->flush();
        $this->client->request('GET', $base);
        self::assertResponseStatusCodeSame(403);
    }

    public function testPhotoIsolationAndHeaders(): void
    {
        $values = self::getContainer()->get('test.profile_values');
        self::assertInstanceOf(ProfileValues::class, $values);
        $this->client->loginUser($this->owner);
        $values->set($this->owner, 'personal.photo', $this->upload(), $this->password);
        $this->entityManager->flush();
        $id = $values->get($this->owner, 'personal.photo');
        self::assertIsString($id);

        $url = '/profiles/user/'.$this->owner->id.'/fields/personal.photo/photo';
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/png');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertStringContainsString('private', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertStringNotContainsString($id, $url.(string) $this->client->getResponse()->headers->get('Content-Disposition'));
        self::assertNotSame('', $this->client->getResponse()->getContent());

        $this->client->loginUser($this->other);
        $this->client->request('GET', $url);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/profiles/user/'.$this->other->id.'/fields/personal.photo/photo');
        self::assertResponseStatusCodeSame(404);

        $this->client->loginUser($this->admin);
        $company = $this->entityManager->find(CompanyEntity::class, $this->company->id);
        self::assertInstanceOf(CompanyEntity::class, $company);
        $values->set($company, 'company.photo', $this->upload());
        $this->entityManager->flush();
        $this->client->request('GET', '/profiles/company_entity/'.$company->id.'/fields/company.photo/photo');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/profiles/user/'.$this->owner->id.'/fields/personal.photo/photo');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/admin/user/'.$this->owner->id.'/fields/personal.photo/photo');
        self::assertResponseStatusCodeSame(404);
    }

    public function testFormCsrfWidgetsAndTranslatedErrors(): void
    {
        $factory = self::getContainer()->get('test.profile_form_factory');
        self::assertInstanceOf(ProfileFormFactory::class, $factory);
        $translator = self::getContainer()->get('translator');
        self::assertInstanceOf(LocaleAwareInterface::class, $translator);
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(\Twig\Environment::class, $twig);

        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/admin');
        $stack = self::getContainer()->get('request_stack');
        self::assertInstanceOf(\Symfony\Component\HttpFoundation\RequestStack::class, $stack);
        $stack->push($this->client->getRequest());
        $company = $this->entityManager->find(CompanyEntity::class, $this->company->id);
        self::assertInstanceOf(CompanyEntity::class, $company);
        foreach (['en' => ['Photo', 'Country', 'Yes'], 'id' => ['Foto', 'Negara', 'Ya']] as $locale => [$photo, $country, $yes]) {
            $translator->setLocale($locale);
            $form = $factory->create($company, $locale);
            self::assertTrue($form->getConfig()->getOption('csrf_protection'));
            $html = $twig->render('profile/form.html.twig', ['form' => $form->createView()]);
            self::assertStringContainsString('name="profile[_token]"', $html);
            self::assertStringContainsString('Data by Countries States Cities Database', $html);
            self::assertStringContainsString('https://github.com/dr5hn/countries-states-cities-database', $html);
            self::assertStringContainsString('https://opendatacommons.org/licenses/odbl/1-0/', $html);
            self::assertStringContainsString('ODbL 1.0', $html);
            self::assertStringContainsString($photo, $html);
            self::assertStringContainsString($country, $html);
            self::assertStringContainsString('type="file"', $html);
            unset($yes);
        }

        $csrf = self::getContainer()->get('security.csrf.token_manager');
        self::assertInstanceOf(\Symfony\Component\Security\Csrf\CsrfTokenManagerInterface::class, $csrf);
        foreach (['en' => 'The selected choice is invalid.', 'id' => 'Pilihan yang dipilih tidak valid.'] as $locale => $message) {
            $translator->setLocale($locale);
            $form = $factory->create($company, $locale);
            $form->submit([
                'company' => [
                    'region' => ['country_code' => 'ID', 'state_id' => '10', 'city_id' => '99'],
                    'photo' => ['remove' => false],
                ],
                '_token' => $csrf->getToken('profile')->getValue(),
            ]);
            self::assertFalse($form->isValid());
            $messages = [];
            foreach ($form->getErrors(true) as $error) {
                $messages[] = $error->getMessage();
            }
            self::assertContains($message, $messages);
        }
    }

    private function user(string $name): User
    {
        $user = new User();
        $user->username = $name;
        $user->email = $name.'@example.org';
        $user->firstName = $name;
        $user->setPassword($this->hasher->hashPassword($user, $this->password));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    private function upload(): UploadedFile
    {
        $path = $this->temp.'/'.bin2hex(random_bytes(4)).'.png';
        file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));

        return new UploadedFile($path, 'photo.png', 'image/jpeg', test: true);
    }
}
