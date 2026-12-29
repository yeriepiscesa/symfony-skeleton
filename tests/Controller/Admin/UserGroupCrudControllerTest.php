<?php

namespace App\Tests\Controller\Admin;

use App\Controller\Admin\UserGroupCrudController;
use App\Entity\UserGroup;

/** @extends UserReferenceCrudControllerTestCase<UserGroup> */
final class UserGroupCrudControllerTest extends UserReferenceCrudControllerTestCase
{
    protected function getControllerFqcn(): string
    {
        return UserGroupCrudController::class;
    }
}
