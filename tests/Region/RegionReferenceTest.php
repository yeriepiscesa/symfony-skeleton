<?php

namespace App\Tests\Region;

use App\Entity\CompanyEntity;
use App\Entity\ProfileField;
use App\Entity\ProfileSet;
use App\Entity\ProfileTarget;
use App\Entity\User;
use App\Region\RegionCatalogUpdate;
use App\Region\RegionIndex;
use App\Tests\Controller\ControllerTestCase;
use PDO;

final class RegionReferenceTest extends ControllerTestCase
{
    public function testPreviewCountsStoredAndInactiveReferencesWithoutValues(): void
    {
        $directory = sys_get_temp_dir().'/sim-region-refs-'.bin2hex(random_bytes(6));
        mkdir($directory, 0700);
        $active = $directory.'/active.sqlite';
        $candidate = $directory.'/candidate.sqlite';
        RegionIndex::build(new PDO('sqlite:'.$active), [[
            'id' => 1, 'iso2' => 'AA', 'name' => 'Country',
            'states' => [['id' => 2, 'name' => 'State', 'cities' => [['id' => 3, 'name' => 'Town']]]],
        ]], [[
            'id' => 3, 'name' => 'Town', 'country_id' => 1, 'country_code' => 'AA', 'country_name' => 'Country',
            'state_id' => 2, 'state_code' => null, 'state_name' => 'State',
        ]]);
        RegionIndex::build(new PDO('sqlite:'.$candidate), [[
            'id' => 1, 'iso2' => 'AA', 'name' => 'Country',
            'states' => [['id' => 2, 'name' => 'State', 'cities' => []]],
        ]], []);

        $label = ['en' => 'Field'];
        $userSet = new ProfileSet('personal', ProfileTarget::User, $label, active: true);
        $companySet = new ProfileSet('company', ProfileTarget::CompanyEntity, $label, active: false);
        $userField = new ProfileField($userSet, 'region', 'region', 'region', 'label', $label, ownerAccess: 'edit', active: true);
        $companyField = new ProfileField($companySet, 'region', 'region', 'region', 'label', $label, active: false);
        $user = $this->createUser();
        $company = new CompanyEntity();
        $company->code = $company->name = 'C';
        $user->replaceProfileData(['personal' => ['region' => ['country_code' => 'AA', 'state_id' => 2, 'city_id' => 3]]]);
        $company->replaceProfileData(['company' => ['region' => ['country_code' => 'AA', 'state_id' => 2, 'city_id' => 3]]]);
        foreach ([$userSet, $companySet, $userField, $companyField, $user, $company] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();

        $preview = (new RegionCatalogUpdate($this->entityManager->getConnection()))->preview($active, $candidate);
        self::assertSame(1, $preview['deleted']);
        self::assertSame(2, $preview['stored']);
        self::assertSame(2, $preview['affected']);
        self::assertSame(1, $preview['inactive']);
        self::assertFalse($preview['blocked']);
        self::assertArrayNotHasKey('values', $preview);
        self::assertStringNotContainsString('Town', json_encode($preview, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('AA', json_encode($preview, JSON_THROW_ON_ERROR));

        $company->replaceProfileData(['company' => ['region' => ['country_code' => 'AA']]]);
        $this->entityManager->flush();
        $ambiguous = (new RegionCatalogUpdate($this->entityManager->getConnection()))->preview($active, $candidate);
        self::assertTrue($ambiguous['blocked']);
        self::assertContains('Stored region references are ambiguous.', $ambiguous['reasons']);
    }

    public function testReviewedMappingRewritesReplacedStoredIds(): void
    {
        $directory = sys_get_temp_dir().'/sim-region-map-'.bin2hex(random_bytes(6));
        mkdir($directory, 0700);
        $active = $directory.'/active.sqlite';
        $candidate = $directory.'/candidate.sqlite';
        RegionIndex::build(new PDO('sqlite:'.$active), [[
            'id' => 1, 'iso2' => 'AA', 'name' => 'Country',
            'states' => [
                ['id' => 2, 'iso2' => 'X', 'name' => 'State', 'cities' => [['id' => 3, 'name' => 'Town']]],
                ['id' => 4, 'iso2' => 'Y', 'name' => 'Other', 'cities' => []],
            ],
        ]], [[
            'id' => 3, 'name' => 'Town', 'country_id' => 1, 'country_code' => 'AA', 'country_name' => 'Country',
            'state_id' => 2, 'state_code' => 'X', 'state_name' => 'State',
        ]]);
        RegionIndex::build(new PDO('sqlite:'.$candidate), [[
            'id' => 1, 'iso2' => 'AA', 'name' => 'Country',
            'states' => [
                ['id' => 2, 'iso2' => 'X', 'name' => 'State', 'cities' => [['id' => 30, 'name' => 'Town']]],
                ['id' => 4, 'iso2' => 'Y', 'name' => 'Other', 'cities' => [['id' => 3, 'name' => 'Other']]],
            ],
        ]], [
            ['id' => 30, 'name' => 'Town', 'country_id' => 1, 'country_code' => 'AA', 'country_name' => 'Country', 'state_id' => 2, 'state_code' => 'X', 'state_name' => 'State'],
            ['id' => 3, 'name' => 'Other', 'country_id' => 1, 'country_code' => 'AA', 'country_name' => 'Country', 'state_id' => 4, 'state_code' => 'Y', 'state_name' => 'Other'],
        ]);

        $label = ['en' => 'Field'];
        $set = new ProfileSet('company', ProfileTarget::CompanyEntity, $label, active: true);
        $field = new ProfileField($set, 'region', 'region', 'region', 'label', $label, active: true);
        $company = new CompanyEntity();
        $company->code = $company->name = 'M';
        $company->replaceProfileData(['company' => ['region' => ['country_code' => 'AA', 'state_id' => 2, 'city_id' => 3]]]);
        foreach ([$set, $field, $company] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();

        $updates = new RegionCatalogUpdate($this->entityManager->getConnection());
        self::assertTrue($updates->preview($active, $candidate)['blocked']);
        $mapping = ['reviewed' => true, 'cities' => [3 => 30], 'states' => [], 'countries' => []];
        $updates->activate($active, $candidate, null, $mapping);
        $this->entityManager->refresh($company);
        self::assertSame(['country_code' => 'AA', 'state_id' => 2, 'city_id' => 30], $company->getProfileData()['company']['region']);
    }
}
