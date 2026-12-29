<?php

namespace App\Tests\Controller\Admin;

use App\Controller\Admin\DashboardController;
use App\Tests\Controller\ControllerFixtures;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Controller\CrudControllerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Test\AbstractCrudTestCase;

/**
 * @template TEntity of object
 * @extends AbstractCrudTestCase<CrudControllerInterface<TEntity>>
 */
abstract class CrudControllerTestCase extends AbstractCrudTestCase
{
    use ControllerFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->initializeDatabase();
    }

    protected function getDashboardFqcn(): string
    {
        return DashboardController::class;
    }

    public function testRegularUserCannotAccessCrudDirectly(): void
    {
        $this->client->loginUser($this->createUser());
        foreach ([$this->generateIndexUrl(), $this->generateNewFormUrl()] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(403);
        }
    }
}
