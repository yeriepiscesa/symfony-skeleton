<?php

namespace App\Tests\Controller\Admin;

use App\Entity\UserReference;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;

/**
 * @template TEntity of UserReference
 * @extends CrudControllerTestCase<TEntity>
 */
abstract class UserReferenceCrudControllerTestCase extends CrudControllerTestCase
{
    public function testCreateEditAndDeleteReference(): void
    {
        $this->client->loginUser($this->createUser(superadmin: true));
        $entity = $this->getControllerFqcn()::getEntityFqcn();
        $form = (new \ReflectionClass($entity))->getShortName();
        $page = $this->client->request('GET', $this->generateNewFormUrl());
        self::assertResponseIsSuccessful();
        $this->client->submit($page->filter('button.action-saveAndReturn')->form(), [
            $form.'[code]' => 'TEST',
            $form.'[name]' => 'Test Reference',
        ]);
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('tbody', 'Test Reference');
        $reference = $this->entityManager->getRepository($entity)->findOneBy(['code' => 'TEST']);
        self::assertNotNull($reference);
        $id = $reference->id;
        self::assertNotNull($id);

        $page = $this->client->request('GET', $this->generateEditFormUrl($id));
        $this->client->submit($page->filter('button.action-saveAndReturn')->form(), [
            $form.'[name]' => 'Updated Reference',
        ]);
        self::assertResponseRedirects();
        $index = $this->client->followRedirect();
        self::assertSelectorTextContains('tbody', 'Updated Reference');

        $token = $index->filter('#action-confirmation-form [name=token]')->attr('value');
        self::assertNotNull($token);
        $this->client->request('POST', $this->getCrudUrl(Action::DELETE, $id), ['token' => $token]);
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('#flash-messages', 'deleted');
        self::assertNull($this->entityManager->find($entity, $id));
    }
}
