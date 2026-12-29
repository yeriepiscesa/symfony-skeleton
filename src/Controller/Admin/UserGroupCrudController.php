<?php

namespace App\Controller\Admin;

use App\Entity\UserGroup;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends UserReferenceCrudController<UserGroup> */
#[IsGranted('ROLE_SUPERADMIN')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class UserGroupCrudController extends UserReferenceCrudController
{
    protected const string LABEL = 'User Group';
    protected const string PLURAL = 'User Groups';

    public static function getEntityFqcn(): string
    {
        return UserGroup::class;
    }
}
