<?php

namespace App\Tests\Entity;

use App\Entity\CompanyEntity;
use App\Entity\ProfileField;
use App\Entity\ProfileSet;
use App\Entity\ProfileTarget;
use App\Entity\User;
use App\Tests\Controller\ControllerTestCase;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\DataProvider;
use ProfileBuilder\DefinitionReader;

final class ProfileStorageTest extends ControllerTestCase
{
    public function testRegisteredTargets(): void
    {
        self::assertSame(ProfileTarget::User, ProfileTarget::forRecord(new User()));
        self::assertSame(ProfileTarget::CompanyEntity, ProfileTarget::forRecord(new CompanyEntity()));
        self::assertSame(['user' => ['hidden', 'read', 'edit'], 'company_entity' => ['hidden']], ProfileTarget::OWNER_ACCESS);

        $reader = self::getContainer()->get('test.profile_definition_reader');
        self::assertInstanceOf(DefinitionReader::class, $reader);
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('owner_access');
        $reader->read(<<<'JSON'
            {"schema_version":1,"code":"company","target":"company_entity","label":{"en":"Company"},
             "active":true,"position":1,"fields":[{"code":"address","type":"text","widget":"text",
             "formatter":"plain","label":{"en":"Address"},"help":{},"settings":{},"owner_access":"read",
             "active":true,"position":1,"required":false}]}
            JSON);
    }

    public function testDefinitionsRoundTripAndFieldCodesAreScoped(): void
    {
        $em = $this->entityManager;
        foreach (ProfileTarget::cases() as $target) {
            $set = new ProfileSet($target->value, $target, ['en' => 'Details']);
            $field = new ProfileField($set, 'title', 'text', 'text', 'plain', ['en' => 'Title', 'id' => 'Judul'],
                settings: ['max_length' => 80]);
            $em->persist($set);
            $em->persist($field);
        }
        $em->flush();
        $em->clear();
        $fields = $em->getRepository(ProfileField::class)->findAll();
        self::assertCount(2, $fields);
        $first = $fields[0];
        self::assertNotSame($first->profileSet->target, $fields[1]->profileSet->target);
        self::assertFalse($first->profileSet->active);
        self::assertSame('Judul', $first->label['id']);
        self::assertSame(['max_length' => 80], $first->settings);
        self::assertSame('hidden', $first->ownerAccess);

        $em->persist(new ProfileField($first->profileSet, 'title', 'text', 'text', 'plain', ['en' => 'Duplicate']));
        $this->expectException(UniqueConstraintViolationException::class);
        $em->flush();
    }

    public function testSetCodeIsGlobal(): void
    {
        foreach (ProfileTarget::cases() as $target) {
            $this->entityManager->persist(new ProfileSet('details', $target, ['en' => 'Details']));
        }
        $this->expectException(UniqueConstraintViolationException::class);
        $this->entityManager->flush();
    }

    public function testCompanyFieldsCannotGrantOwnerAccess(): void
    {
        $company = new ProfileSet('company', ProfileTarget::CompanyEntity, ['en' => 'Company']);
        $field = new ProfileField($company, 'address', 'text', 'text', 'plain', ['en' => 'Address']);
        $this->expectException(\InvalidArgumentException::class);
        $field->ownerAccess = 'edit';
    }

    public function testUserAccessCanChangeButCardinalityCannot(): void
    {
        $set = new ProfileSet('personal', ProfileTarget::User, ['en' => 'Personal']);
        $field = new ProfileField($set, 'tags', 'choice', 'multiselect', 'label', ['en' => 'Tags'],
            ownerAccess: 'read', settings: ['multiple' => true]);
        $field->ownerAccess = 'edit';
        self::assertSame('edit', $field->ownerAccess);
        $this->expectException(\InvalidArgumentException::class);
        $field->changeSettings(['multiple' => false]);
    }

    public function testFieldCannotUseADottedCode(): void
    {
        $set = new ProfileSet('company', ProfileTarget::CompanyEntity, ['en' => 'Company']);
        $this->expectException(\InvalidArgumentException::class);
        new ProfileField($set, 'company.address', 'text', 'text', 'plain', ['en' => 'Address']);
    }

    public function testProfilesAreSeparateFromSessionAndNpwp(): void
    {
        $em = $this->entityManager;
        $user = $this->createUser(superadmin: true);
        $company = new CompanyEntity();
        $company->code = 'HQ';
        $company->name = 'Head office';
        $em->persist($company);
        $em->flush();
        $em->clear();
        $user = $em->find(User::class, $user->id);
        $company = $em->find(CompanyEntity::class, $company->id);
        self::assertNotNull($user);
        self::assertNotNull($company);
        self::assertSame([], $user->getProfileData());
        self::assertSame([], $company->getProfileData());
        self::assertNull($company->getNpwp());

        $user->replaceProfileData(['personal' => ['flag' => false]]);
        $company->replaceProfileData(['company' => ['count' => 0]]);
        $company->setNpwp('00.0- 1');
        $em->flush();
        $em->clear();
        $saved = $em->find(CompanyEntity::class, $company->id);
        $account = $em->find(User::class, $user->id);
        self::assertNotNull($saved);
        self::assertNotNull($account);
        self::assertSame(['company' => ['count' => 0]], $saved->getProfileData());
        self::assertSame('0001', $saved->getNpwp());
        self::assertSame(['personal' => ['flag' => false]], $account->getProfileData());
        self::assertTrue($account->isSuperadmin());
        $session = serialize($account);
        self::assertStringNotContainsString('profileData', $session);
        self::assertStringNotContainsString('personal', $session);
        self::assertStringNotContainsString('memberships', $session);
        $restored = unserialize($session);
        self::assertInstanceOf(User::class, $restored);
        self::assertSame($account->getUserIdentifier(), $restored->getUserIdentifier());

        $this->expectException(\InvalidArgumentException::class);
        $saved->replaceProfileData(['company' => ['npwp' => $saved->getNpwp()]]);
    }

    /** @return iterable<array{string}> */
    public static function invalidNumbers(): iterable
    {
        yield ['--. '];
        yield ['12x'];
        yield [str_repeat('0', 256)];
    }

    #[DataProvider('invalidNumbers')]
    public function testInvalidNpwpIsRejected(string $input): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new CompanyEntity())->setNpwp($input);
    }
}
