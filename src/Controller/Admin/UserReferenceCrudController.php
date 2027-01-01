<?php

namespace App\Controller\Admin;

use App\Entity\UserReference;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/**
 * @template TEntity of UserReference
 * @extends AbstractCrudController<TEntity>
 */
abstract class UserReferenceCrudController extends AbstractCrudController
{
    protected const string LABEL = 'Item';
    protected const string PLURAL = 'Items';

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular(static::LABEL)
            ->setEntityLabelInPlural(static::PLURAL)
            ->setDefaultSort(['name' => 'ASC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return CrudFormCloseActionConfigurator::apply($actions);
    }

    public function configureFields(string $pageName): iterable
    {
        yield FormField::addColumn(6);
        yield FormField::addFieldset(static::LABEL);
        yield TextField::new('code', 'Code')->setRequired(true);
        yield TextField::new('name', 'Name')->setRequired(true);
    }
}
