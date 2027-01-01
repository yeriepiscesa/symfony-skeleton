<?php

namespace App\Controller\Admin;

use App\Entity\User;
use App\Entity\UserRoleAssignment;
use App\Form\MembershipType;
use App\Form\NewPasswordType;
use App\Service\ProfileCrud;
use App\Service\ProfileFormFactory;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\ArrayField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\CollectionField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends AbstractCrudController<User> */
#[IsGranted('ROLE_SUPERADMIN')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class UserCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly ProfileFormFactory $profileFormFactory,
        private readonly ProfileCrud $profileCrudService,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('User')->setEntityLabelInPlural('Users')
            ->setSearchFields(['username', 'firstName', 'lastName', 'email'])
            ->addFormTheme('admin/user_form_theme.html.twig')
            ->addFormTheme('form/new_password_theme.html.twig')
            ->addFormTheme('form/profile_theme.html.twig');
    }

    public function configureActions(Actions $actions): Actions
    {
        $actions = CrudFormCloseActionConfigurator::apply($actions);

        return $actions->disable(Action::BATCH_DELETE)
            ->update(Crud::PAGE_INDEX, Action::DELETE, fn (Action $action) => $action->displayIf($this->canDelete(...)))
            ->update(Crud::PAGE_DETAIL, Action::DELETE, fn (Action $action) => $action->displayIf($this->canDelete(...)))
            ->update(Crud::PAGE_INDEX, Action::EDIT, fn (Action $action) =>
                $action->displayIf(fn (User $user) => $user !== $this->getUser()));
    }

    public function edit(AdminContext $context): KeyValueStore|Response
    {
        if ($context->getEntity()->getInstance() === $this->getUser()) {
            throw $this->createAccessDeniedException();
        }

        return parent::edit($context);
    }

    public function configureFields(string $pageName): iterable
    {
        yield FormField::addColumn(6);
        yield FormField::addFieldset('User Data');
        yield TextField::new('username', 'Username')->setRequired(true);
        yield TextField::new('firstName', 'First name')->setRequired(true)->setColumns('col-md-6');
        yield TextField::new('lastName', 'Last name')->setRequired(false)->setColumns('col-md-6');
        yield EmailField::new('email', 'Email')->setRequired(true);
        yield BooleanField::new('active', 'Active')->renderAsSwitch(false);
        yield ArrayField::new('activeUserRoles', 'Active roles')->onlyOnIndex();
        yield DateTimeField::new('lastLoginAt', 'Last login')->onlyOnIndex();

        $new = Crud::PAGE_NEW === $pageName;
        yield Field::new('newPassword', 'New password')->onlyOnForms()
            ->setFormType(NewPasswordType::class)->setRequired($new)
            ->setFormTypeOption('constraints', NewPasswordType::constraints($new))
            ->setFormTypeOption('help', $new ? 'Use at least 12 characters.' : 'Leave blank to keep the current password.');

        yield FormField::addColumn(12);
        yield FormField::addFieldset('Memberships');
        yield CollectionField::new('memberships', 'Memberships')
            ->setEntryType(MembershipType::class)
            ->setColumns(12)
            ->setFormTypeOption('label_attr.class', 'visually-hidden')
            // EasyAdmin's flat collection handler inserts prototypes directly into the table body.
            ->setFormTypeOption('row_attr.class', 'field-array')
            ->setFormTypeOption('prototype_data', new UserRoleAssignment())
            ->setFormTypeOption('delete_empty', false)
            ->setHelp('Choose up to one active primary per entity. Lower priority numbers come first within each entity.');
    }

    /**
     * @param EntityDto<User> $entityDto
     * @param AdminContext<User> $context
     */
    public function createNewFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        $builder = parent::createNewFormBuilder($entityDto, $formOptions, $context);
        $record = $context->getEntity()->getInstance();
        if ($record instanceof User) {
            $this->profileFormFactory->attach($builder, $record, $context->getRequest()->getLocale());
        }

        return $builder;
    }

    /**
     * @param EntityDto<User> $entityDto
     * @param AdminContext<User> $context
     */
    public function createEditFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        $builder = parent::createEditFormBuilder($entityDto, $formOptions, $context);
        $record = $context->getEntity()->getInstance();
        if ($record instanceof User) {
            $this->profileFormFactory->attach($builder, $record, $context->getRequest()->getLocale());
        }

        return $builder;
    }

    public function persistEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->profileCrudService->persist($entityManager, $entityInstance);
    }

    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->profileCrudService->update($entityManager, $entityInstance);
    }

    public function deleteEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if (!$this->canDelete($entityInstance)) {
            throw $this->createAccessDeniedException();
        }

        parent::deleteEntity($entityManager, $entityInstance);
    }

    private function canDelete(User $user): bool
    {
        return 'superadmin' !== strtolower((string) $user->username) && $user !== $this->getUser();
    }
}
