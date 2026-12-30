<?php

namespace App\Controller\Admin;

use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use function Symfony\Component\Translation\t;

/** Adds a back button on new/edit forms that returns to the index with listing state intact. */
final class CrudFormCloseActionConfigurator
{
    public static function apply(Actions $actions): Actions
    {
        $label = t('action.index', domain: 'EasyAdminBundle');
        $back = static fn (Action $action): Action => $action
            ->setIcon('fa fa-arrow-left')
            ->setLabel(false)
            ->setHtmlAttributes(['aria-label' => $label, 'title' => $label]);

        return $actions
            ->add(Crud::PAGE_EDIT, Action::INDEX)
            ->add(Crud::PAGE_NEW, Action::INDEX)
            ->update(Crud::PAGE_EDIT, Action::INDEX, $back)
            ->update(Crud::PAGE_NEW, Action::INDEX, $back)
            ->reorder(Crud::PAGE_EDIT, [Action::INDEX, Action::SAVE_AND_RETURN, Action::SAVE_AND_CONTINUE])
            ->reorder(Crud::PAGE_NEW, [Action::INDEX, Action::SAVE_AND_RETURN, Action::SAVE_AND_ADD_ANOTHER]);
    }
}
