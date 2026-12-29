<?php

namespace App\Tests\Service;

use App\Entity\CompanyEntity;
use App\Entity\ProfileField;
use App\Entity\ProfileSet;
use App\Entity\ProfileTarget;
use App\Entity\User;
use App\Region\LocalRegionCatalog;
use App\Region\RegionCatalogUpdate;
use App\Region\RegionIndex;
use App\Service\ProfilePhotos;
use App\Service\ProfileValues;
use App\Tests\Controller\ControllerTestCase;
use Doctrine\DBAL\Driver\AbstractException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Security\Core\Authentication\Token\RememberMeToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\LocaleAwareInterface;

final class ProfileValuesTest extends ControllerTestCase
{
    private ProfileValues $values;
    private User $admin;
    private User $user;
    private CompanyEntity $company;
    private string $temp;
    private ProfileField $photo;
    private ProfileField $choice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->temp = sys_get_temp_dir().'/sim-photos-'.bin2hex(random_bytes(10));
        mkdir($this->temp, 0700);
        $container = self::getContainer();
        $validator = $container->get(ValidatorInterface::class);
        self::assertInstanceOf(ValidatorInterface::class, $validator);
        $container->set(LocalRegionCatalog::class, new LocalRegionCatalog($this->temp.'/catalog.sqlite'));
        $container->set(ProfilePhotos::class, new ProfilePhotos($validator, $this->temp.'/private'));
        $values = $container->get('test.profile_values');
        self::assertInstanceOf(ProfileValues::class, $values);
        $this->values = $values;
        $this->admin = $this->createUser(true);
        $this->user = $this->createUser();
        $this->client->loginUser($this->admin);
        $this->company = $this->company('A');
        $label = ['en' => 'Field'];
        $user = new ProfileSet('personal', ProfileTarget::User, $label, active: true);
        $company = new ProfileSet('company', ProfileTarget::CompanyEntity, $label, active: true);
        $this->photo = new ProfileField($user, 'photo', 'image', 'file', 'image', $label, ownerAccess: 'edit', active: true);
        $this->choice = new ProfileField($user, 'status', 'choice', 'select', 'label', $label, active: true,
            settings: ['multiple' => false, 'options' => [['code' => 'a', 'label' => $label, 'active' => true]]]);
        foreach ([
            $user, $company, $this->photo, $this->choice,
            new ProfileField($user, 'count', 'integer', 'number', 'plain', $label, ownerAccess: 'read', active: true),
            new ProfileField($user, 'flag', 'boolean', 'radio', 'label', $label, ownerAccess: 'edit', required: true, active: true),
            new ProfileField($user, 'tags', 'choice', 'multiselect', 'label', $label, active: true,
                settings: ['multiple' => true, 'options' => $this->choice->settings['options']]),
            new ProfileField($company, 'npwp', 'text', 'text', 'plain', $label, active: true),
            new ProfileField($company, 'address', 'text', 'text', 'plain', $label, active: true),
            new ProfileField($company, 'photo', 'image', 'file', 'image', $label, active: true),
            new ProfileField($company, 'region', 'region', 'region', 'label', $label, active: true),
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

    private function company(string $code): CompanyEntity
    {
        $company = new CompanyEntity();
        $company->code = $company->name = $code;
        $this->entityManager->persist($company);

        return $company;
    }

    /** @param class-string<\Throwable> $exception */
    private function rejects(callable $operation, string $exception = \InvalidArgumentException::class): void
    {
        try {
            $operation();
        } catch (\Throwable $error) {
            self::assertInstanceOf($exception, $error);

            return;
        }
        self::fail('Expected rejection.');
    }

    public function testPartialWriteAndReload(): void
    {
        $v = $this->values;
        $user = $this->user;
        self::assertNull($v->get($user, 'personal.count'));
        self::assertSame([], $v->get($user, 'personal.tags'));
        $v->patch($user, ['personal.count' => 0, 'personal.status' => 'a', 'personal.tags' => ['a']]);
        $this->rejects(fn () => $v->patch($user, ['personal.count' => 9, 'personal.flag' => 0]));
        $this->rejects(fn () => $v->set($user, 'company.address', null), AccessDeniedException::class);
        $this->rejects(fn () => $v->get($this->company, 'personal.photo'), AccessDeniedException::class);
        $this->rejects(fn () => $v->get($user, 'personal.unknown'), AccessDeniedException::class);
        $this->choice->active = false;
        $this->entityManager->flush();
        $this->rejects(fn () => $v->set($user, 'personal.status', null), AccessDeniedException::class);
        $v->set($user, 'personal.flag', false);
        $this->choice->active = true;
        $this->choice->changeSettings(['multiple' => false, 'options' => [['code' => 'a', 'label' => ['en' => 'A'], 'active' => false]]]);
        $this->entityManager->flush();
        $this->entityManager->clear();
        $saved = $this->entityManager->find(User::class, $user->id);
        self::assertNotNull($saved);
        self::assertSame(0, $v->get($saved, 'personal.count'));
        self::assertFalse($v->get($saved, 'personal.flag'));
        self::assertSame('a', $v->get($saved, 'personal.status'));
        self::assertSame(['a'], $v->get($saved, 'personal.tags'));
        $v->set($saved, 'personal.status', 'a');
        $v->patch($saved, ['personal.status' => null, 'personal.tags' => []]);
        $this->rejects(fn () => $v->set($saved, 'personal.status', 'a'));
        self::assertArrayNotHasKey('status', $saved->getProfileData()['personal']);
        self::assertArrayNotHasKey('tags', $saved->getProfileData()['personal']);
    }

    public function testOwnerEvenForSuperadmin(): void
    {
        $v = $this->values;
        foreach ([$this->admin, $this->user] as $owner) {
            $this->client->loginUser($owner);
            self::assertSame(['personal.count', 'personal.flag', 'personal.photo'], array_keys($v->definitions($owner)));
            $this->rejects(fn () => $v->get($owner, 'personal.status'), AccessDeniedException::class);
            $this->rejects(fn () => $v->set($owner, 'personal.flag', true), AccessDeniedException::class);
            $this->rejects(fn () => $v->set($owner, 'personal.flag', true, bin2hex(random_bytes(8))), AccessDeniedException::class);
            $this->rejects(fn () => $v->patch($owner, ['personal.flag' => true, 'personal.count' => 5], $this->password), AccessDeniedException::class);
            self::assertNull($v->get($owner, 'personal.flag'));
            $v->set($owner, 'personal.flag', false, $this->password);
            self::assertFalse($v->get($owner, 'personal.flag'));
        }
        $this->rejects(fn () => $v->definitions($this->company), AccessDeniedException::class);
        $this->rejects(fn () => $v->get($this->admin, 'personal.flag'), AccessDeniedException::class);
        $storage = self::getContainer()->get('security.untracked_token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $storage);
        foreach ([new RememberMeToken($this->admin, 'main'), null] as $token) {
            $storage->setToken($token);
            $this->rejects(fn () => $v->get($this->company, 'company.npwp'), AccessDeniedException::class);
            $this->rejects(fn () => $v->set($this->admin, 'personal.flag', true, $this->password), AccessDeniedException::class);
        }
    }

    public function testCompanyAndNormalization(): void
    {
        $v = $this->values;
        $company = $this->company;
        $other = $this->company('B');
        $this->entityManager->flush();
        foreach ([123, false, '-- .', '0A', str_repeat('0', 256)] as $bad) {
            $this->rejects(fn () => $v->set($company, 'company.npwp', $bad));
        }
        $this->rejects(fn () => $v->patch($company, ['company.npwp' => '00', 'company.address' => 1]));
        self::assertNull($company->getNpwp());
        $v->set($company, 'company.npwp', '00.0- 1');
        $this->entityManager->flush();
        $v->set($company, 'company.npwp', '0001');
        $v->set($company, 'company.address', '001');
        $this->entityManager->flush();
        $this->entityManager->clear();
        $saved = $this->entityManager->find(CompanyEntity::class, $company->id);
        self::assertNotNull($saved);
        self::assertSame('0001', $v->get($saved, 'company.npwp'));
        self::assertSame(['company' => ['address' => '001']], $saved->getProfileData());
        $other = $this->entityManager->find(CompanyEntity::class, $other->id);
        self::assertNotNull($other);
        $this->rejects(fn () => $v->set($other, 'company.npwp', '00-01'));
        $v->set($saved, 'company.npwp', ' ');
        $this->entityManager->flush();
        self::assertNull($v->get($saved, 'company.npwp'));
        $v->set($saved, 'company.npwp', '001');
        $v->set($saved, 'company.npwp', null);
        self::assertNull($saved->getNpwp());
    }

    /** @return iterable<array{string, string}> */
    public static function locales(): iterable
    {
        yield ['en', 'This NPWP is already in use.'];
        yield ['id', 'NPWP ini sudah digunakan.'];
    }

    #[DataProvider('locales')]
    public function testConflictAtFlush(string $locale, string $message): void
    {
        $translator = self::getContainer()->get('translator');
        self::assertInstanceOf(LocaleAwareInterface::class, $translator);
        $translator->setLocale($locale);
        $em = $this->entityManager;
        $other = $this->company('B');
        $em->flush();
        $db = $em->getConnection();
        $this->values->set($this->company, 'company.npwp', '00-1');
        $db->update('company_entities', ['npwp' => '001'], ['id' => $other->id]);
        try {
            $em->flush();
            self::fail('Expected conflict.');
        } catch (UniqueConstraintViolationException $error) {
            self::assertFalse($db->isTransactionActive());
            self::assertNull($db->fetchOne('SELECT npwp FROM company_entities WHERE id = ?', [$this->company->id]));
            $this->expectException(\InvalidArgumentException::class);
            $this->expectExceptionMessage('company.npwp · '.$message);
            $this->values->rethrowConflict($error);
        }
    }

    public function testOnlyActiveRegions(): void
    {
        $region = ['country_code' => 'AA', 'state_id' => 2, 'city_id' => null];
        $this->rejects(fn () => $this->values->set($this->company, 'company.region', $region));
        RegionIndex::build(new \PDO('sqlite:'.$this->temp.'/catalog.sqlite'), [[
            'id' => 1, 'iso2' => 'AA', 'name' => 'Country',
            'states' => [['id' => 2, 'name' => 'State', 'cities' => []]],
        ]], []);
        $this->values->set($this->company, 'company.region', $region);
        $this->rejects(fn () => $this->values->set($this->company, 'company.region', ['city_id' => 1] + $region));
        $this->entityManager->flush();
        $this->entityManager->refresh($this->company);
        self::assertSame($region, $this->values->get($this->company, 'company.region'));
    }

    public function testHistoricalRegionsSurviveOtherEdits(): void
    {
        $catalog = $this->temp.'/catalog.sqlite';
        RegionIndex::build(new \PDO('sqlite:'.$catalog), [[
            'id' => 1, 'iso2' => 'AA', 'name' => 'Country',
            'states' => [['id' => 2, 'name' => 'State', 'cities' => [['id' => 3, 'name' => 'Town']]]],
        ]], [[
            'id' => 3, 'name' => 'Town', 'country_id' => 1, 'country_code' => 'AA', 'country_name' => 'Country',
            'state_id' => 2, 'state_code' => null, 'state_name' => 'State',
        ]]);
        $personal = $this->entityManager->getRepository(ProfileSet::class)->findOneBy(['code' => 'personal']);
        self::assertInstanceOf(ProfileSet::class, $personal);
        $this->entityManager->persist(new ProfileField($personal, 'region', 'region', 'region', 'label', ['en' => 'Field'], ownerAccess: 'edit', active: true));
        $this->entityManager->flush();
        $region = ['country_code' => 'AA', 'state_id' => 2, 'city_id' => 3];
        $this->values->set($this->company, 'company.region', $region);
        $this->values->set($this->user, 'personal.region', $region);
        $this->entityManager->flush();

        $candidate = $this->temp.'/next.sqlite';
        RegionIndex::build(new \PDO('sqlite:'.$candidate), [[
            'id' => 1, 'iso2' => 'AA', 'name' => 'Country',
            'states' => [['id' => 2, 'name' => 'State', 'cities' => []]],
        ]], []);
        (new RegionCatalogUpdate($this->entityManager->getConnection()))->activate($catalog, $candidate);

        $this->entityManager->refresh($this->company);
        $this->entityManager->refresh($this->user);
        self::assertSame($region, $this->values->get($this->company, 'company.region'));
        self::assertSame($region, $this->values->get($this->user, 'personal.region'));
        $this->values->set($this->company, 'company.address', 'Keep');
        $this->values->set($this->company, 'company.region', $region);
        $other = $this->company('B');
        $this->entityManager->flush();
        $this->rejects(fn () => $this->values->set($other, 'company.region', $region));
        $this->entityManager->flush();
        $this->entityManager->refresh($this->company);
        self::assertSame($region, $this->values->get($this->company, 'company.region'));
        self::assertSame('Keep', $this->values->get($this->company, 'company.address'));
        $reader = new LocalRegionCatalog($catalog);
        self::assertFalse($reader->isActive('AA', 2, 3));
        self::assertSame('Town', $reader->label('AA', 2, 3, 'en'));
    }

    private function upload(string $name = 'test.png', ?string $bytes = null): UploadedFile
    {
        $path = $this->temp.'/'.bin2hex(random_bytes(5));
        file_put_contents($path, $bytes ?? base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));

        return new UploadedFile($path, $name, 'image/jpeg', test: true);
    }

    public function testInvalidPhotos(): void
    {
        $file = $this->upload();
        $png = $file->getContent();
        foreach ([
            bin2hex(random_bytes(24)), $file->getPathname(), 'https://example.org/a.png', base64_encode($png),
            [$file, 'delete' => true], $this->upload('photo.jpg'), $this->upload('photo.svg', '<svg/>'),
            $this->upload('photo.png', '<svg/>'), $this->upload('photo.png', '%PDF-1.4'),
            $this->upload('photo.png', str_pad($png, 1_000_001)),
            $this->upload('photo.png', substr_replace($png, pack('N', 2049), 16, 4)),
            $this->upload('photo.png', substr_replace($png, pack('N', 2049), 20, 4)),
        ] as $invalid) {
            $this->rejects(fn () => $this->values->set($this->user, 'personal.photo', $invalid));
        }
        $this->rejects(fn () => $this->values->patch($this->user, ['personal.photo' => $file, 'personal.flag' => null]));
        $this->rejects(fn () => $this->values->set($this->admin, 'personal.photo', $file), AccessDeniedException::class);
        $this->entityManager->flush();
        self::assertNull($this->values->get($this->user, 'personal.photo'));
        self::assertDirectoryDoesNotExist($this->temp.'/private');
    }

    private function photoPath(User|CompanyEntity $record, string $key): string
    {
        $id = $this->values->get($record, $key);
        self::assertIsString($id);
        self::assertMatchesRegularExpression('/^[a-f0-9]{48}$/D', $id);

        return $this->temp.'/private/'.$id;
    }

    public function testPrivatePhotosAndOuterTransaction(): void
    {
        $v = $this->values;
        $em = $this->entityManager;
        $db = $em->getConnection();
        $key = 'personal.photo';
        $user = $this->user;
        $this->client->loginUser($user);
        $v->set($user, $key, $this->upload(), $this->password);
        $old = $this->photoPath($user, $key);
        self::assertFileDoesNotExist($old);
        $em->flush();
        $em->refresh($user);
        self::assertSame($old, $this->photoPath($user, $key));
        self::assertSame(0600, fileperms($old) & 0777);
        self::assertStringNotContainsString(basename($old), serialize($user));
        $this->client->loginUser($this->admin);
        $this->rejects(fn () => $v->set($this->company, 'company.photo', basename($old)));
        $db->beginTransaction();
        $v->set($user, $key, $this->upload());
        $em->flush();
        $new = $this->photoPath($user, $key);
        self::assertFileExists($old);
        self::assertFileExists($new);
        $db->rollBack();
        $em->refresh($user);
        self::assertSame($old, $this->photoPath($user, $key));
        self::assertFileDoesNotExist($new);
        self::assertFileExists($old);

        $db->beginTransaction();
        $v->set($user, $key, $this->upload());
        $em->flush();
        $new = $this->photoPath($user, $key);
        self::assertFileExists($old);
        $db->commit();
        self::assertFileDoesNotExist($old);
        self::assertFileExists($new);
        $this->photo->active = false;
        $em->flush();
        $this->rejects(fn () => $v->get($user, $key), AccessDeniedException::class);
        self::assertFileExists($new);
        $db->beginTransaction();
        $em->remove($user);
        $em->flush();
        self::assertFileExists($new);
        $db->commit();
        self::assertFileDoesNotExist($new);
    }

    public function testNewCompanyAndExplicitRemoval(): void
    {
        $company = $this->company('B');
        $this->values->set($company, 'company.photo', $this->upload());
        $this->entityManager->flush();
        $path = $this->photoPath($company, 'company.photo');
        self::assertFileExists($path);
        $this->values->set($company, 'company.address', 'test');
        $this->entityManager->flush();
        self::assertFileExists($path);
        $this->values->set($company, 'company.photo', null);
        self::assertFileExists($path);
        $this->entityManager->flush();
        self::assertFileDoesNotExist($path);
        self::assertNull($this->values->get($company, 'company.photo'));
    }

    public function testFailedStorageRollsBack(): void
    {
        touch($this->temp.'/private');
        $this->values->set($this->company, 'company.photo', $this->upload());
        $this->rejects(fn () => $this->entityManager->flush(), \RuntimeException::class);
        $db = $this->entityManager->getConnection();
        self::assertFalse($db->isTransactionActive());
        self::assertNull($db->fetchOne('SELECT profile_data FROM company_entities'));
    }

    public function testFailedFlushCleansWrittenFile(): void
    {
        $em = $this->entityManager;
        $this->values->set($this->user, 'personal.photo', $this->upload());
        $em->flush();
        $old = $this->photoPath($this->user, 'personal.photo');
        $this->values->set($this->user, 'personal.photo', $this->upload());
        $path = $this->photoPath($this->user, 'personal.photo');
        $em->getConnection()->executeStatement("CREATE TRIGGER reject_update BEFORE UPDATE ON company_entities BEGIN SELECT RAISE(ABORT, 'failed'); END");
        $this->values->set($this->company, 'company.address', 'test');
        $this->rejects(fn () => $em->flush(), \Doctrine\DBAL\Exception::class);
        self::assertFileExists($old);
        self::assertFileDoesNotExist($path);
    }

    public function testRemovingRecordWithUnflushedReplacement(): void
    {
        $v = $this->values;
        $v->set($this->company, 'company.photo', $this->upload());
        $this->entityManager->flush();
        $v->set($this->company, 'company.photo', $this->upload());
        $this->entityManager->remove($this->company);
        $this->entityManager->flush();
        self::assertCount(0, glob($this->temp.'/private/*') ?: []);
    }

    public function testOnlyNpwpIndexIsTranslated(): void
    {
        $other = new UniqueConstraintViolationException(new class("Duplicate entry for key 'other'", '23000', 1062) extends AbstractException {}, null);
        $this->rejects(fn () => $this->values->rethrowConflict($other), UniqueConstraintViolationException::class);
        $duplicate = new class("Duplicate entry for key 'UNIQ_487B71889E37A971'", '23000', 1062) extends AbstractException {};
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('company.npwp');
        $this->values->rethrowConflict(new UniqueConstraintViolationException($duplicate, null));
    }

    public function testRollbackOnlyAtCommit(): void
    {
        $db = $this->entityManager->getConnection();
        $db->beginTransaction();
        $this->values->set($this->company, 'company.photo', $this->upload());
        $this->entityManager->flush();
        $path = $this->photoPath($this->company, 'company.photo');
        self::assertFileExists($path);
        $db->setRollbackOnly();
        $this->rejects(fn () => $db->commit(), \Doctrine\DBAL\Exception::class);
        $db->rollBack();
        self::assertFileDoesNotExist($path);
        self::assertNull($db->fetchOne('SELECT profile_data FROM company_entities'));
    }
}
