<?php

namespace App\Controller\Admin;

use App\Entity\User;
use App\Entity\UserRole;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Dto\BatchActionDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use Symfony\Component\HttpFoundation\Response;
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

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(BooleanFilter::new('superadmin', 'Superadmin'));
    }

    public function configureCrud(Crud $crud): Crud
    {
        return parent::configureCrud($crud)->overrideTemplate('crud/index', 'admin/user_role_index.html.twig');
    }

    public function configureActions(Actions $actions): Actions
    {
        return parent::configureActions($actions)->addBatchAction(
            Action::new('setSuperadmin', 'Set superadmin')->linkToCrudAction('setSuperadmin')
        )->addBatchAction(Action::new('unsetSuperadmin', 'Unset superadmin')->linkToCrudAction('unsetSuperadmin'));
    }

    #[AdminRoute('/unset-superadmin', name: 'unset_superadmin', options: ['methods' => ['POST']])]
    public function unsetSuperadmin(BatchActionDto $batchActionDto, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('ea-batch-action-unsetSuperadmin-'.UserRole::class, $batchActionDto->getCsrfToken())) {
            throw $this->createAccessDeniedException();
        }

        $roles = $entityManager->getRepository(UserRole::class)->findBy(['id' => $batchActionDto->getEntityIds()]);
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }
        foreach ($roles as $role) {
            if ($role->superadmin && in_array($role, $user->getActiveUserRoles(), true)) {
                $this->addFlash('danger', 'You cannot revoke your own superadmin access.');

                return $this->redirectToRoute('admin_user_role_index');
            }
        }
        foreach ($roles as $role) {
            $role->superadmin = false;
        }
        $entityManager->flush();

        return $this->redirectToRoute('admin_user_role_index');
    }

    #[AdminRoute('/set-superadmin', name: 'set_superadmin', options: ['methods' => ['POST']])]
    public function setSuperadmin(BatchActionDto $batchActionDto, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('ea-batch-action-setSuperadmin-'.UserRole::class, $batchActionDto->getCsrfToken())) {
            throw $this->createAccessDeniedException();
        }

        foreach ($entityManager->getRepository(UserRole::class)->findBy(['id' => $batchActionDto->getEntityIds()]) as $role) {
            $role->superadmin = true;
        }
        $entityManager->flush();

        return $this->redirectToRoute('admin_user_role_index');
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
