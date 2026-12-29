<?php

namespace App\Controller\Admin;

use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use function Symfony\Component\Translation\t;

/** Adds a close control on new/edit forms that returns to the index with listing state intact. */
final class CrudFormCloseActionConfigurator
{
    public static function apply(Actions $actions): Actions
    {
        $close = static fn (Action $action): Action => $action
            ->setIcon('internal:xmark')
            ->setLabel(false)
            ->asTextLink()
            ->setHtmlAttributes(['aria-label' => t('action.index', domain: 'EasyAdminBundle')]);

        return $actions
            ->add(Crud::PAGE_EDIT, Action::INDEX)
            ->add(Crud::PAGE_NEW, Action::INDEX)
            ->update(Crud::PAGE_EDIT, Action::INDEX, $close)
            ->update(Crud::PAGE_NEW, Action::INDEX, $close)
            ->reorder(Crud::PAGE_EDIT, [Action::INDEX, Action::SAVE_AND_RETURN, Action::SAVE_AND_CONTINUE])
            ->reorder(Crud::PAGE_NEW, [Action::INDEX, Action::SAVE_AND_RETURN, Action::SAVE_AND_ADD_ANOTHER]);
    }
}