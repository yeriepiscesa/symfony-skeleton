<?php

namespace App\Tests\Controller\Admin;

use App\Controller\Admin\CompanyEntityCrudController;
use App\Entity\CompanyEntity;

/** @extends UserReferenceCrudControllerTestCase<CompanyEntity> */
final class CompanyEntityCrudControllerTest extends UserReferenceCrudControllerTestCase
{
    protected function getControllerFqcn(): string
    {
        return CompanyEntityCrudController::class;
    }

    public function testNewFormKeepsEasyAdminStyling(): void
    {
        $this->client->loginUser($this->createUser(superadmin: true));
        $this->client->request('GET', $this->generateNewFormUrl());
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#CompanyEntity_code.form-control');
        self::assertSelectorExists('#CompanyEntity_name.form-control');
        self::assertSelectorExists('.form-group #CompanyEntity_code');
    }

    public function testOnlyCodeAndNameAreSearchable(): void
    {
        $this->client->loginUser($this->createUser(superadmin: true));
        $company = new CompanyEntity();
        $company->code = 'BR01';
        $company->name = 'Branch';
        $company->replaceProfileData(['company' => ['privatefield' => true]]);
        $company->setNpwp('000'.random_int(10000, 99999));
        $this->entityManager->persist($company);
        $this->entityManager->flush();

        foreach (['BR01' => 1, 'Branch' => 1, 'privatefield' => 0, '000' => 0] as $query => $count) {
            $this->client->request('GET', $this->generateIndexUrl($query));
            self::assertResponseIsSuccessful();
            $this->assertIndexPageEntityCount($count);
        }
    }
}
