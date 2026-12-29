<?php

namespace App\Controller\Admin;

use App\Entity\User;
use App\Entity\UserRole;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends UserReferenceCrudController<UserRole> */
#[IsGranted('ROLE_SUPERADMIN')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class UserRoleCrudController extends UserReferenceCrudController
{
    protected const string LABEL = 'User Role';
    protected const string PLURAL = 'User Roles';

    public static function getEntityFqcn(): string
    {
        return UserRole::class;
    }

    public function configureFields(string $pageName): iterable
    {
        yield from parent::configureFields($pageName);
        yield IntegerField::new('level', 'Level')->setRequired(true)
            ->setFormTypeOption('attr.min', 1);

        $flag = BooleanField::new('superadmin', 'Superadmin')->renderAsSwitch(false);
        if (Crud::PAGE_EDIT === $pageName) {
            $role = $this->getContext()?->getEntity()->getInstance();
            $user = $this->getUser();
            if (null === $role || !$user instanceof User) {
                throw $this->createAccessDeniedException();
            }
            if ($role->superadmin && in_array($role, $user->getActiveUserRoles(), true)) {
                $flag->setDisabled()->setHelp('You cannot revoke your own superadmin access.');
            }
        }

        yield $flag;
    }
}
