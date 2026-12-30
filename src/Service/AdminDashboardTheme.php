<?php

namespace App\Service;

use EasyCorp\Bundle\EasyAdminBundle\Config\Option\Font;
use EasyCorp\Bundle\EasyAdminBundle\Config\Theme;
use Twig\Attribute\AsTwigFunction;

final class AdminDashboardTheme
{
    public const int DATAGRID_STRIPED = 1;

    #[AsTwigFunction('admin_datagrid_striped')]
    public function isDatagridStriped(?string $crudController): bool
    {
        $option = $crudController.'::DATAGRID_STRIPED';

        return (bool) (defined($option) ? constant($option) : self::DATAGRID_STRIPED);
    }

    public function create(string $accentColor): Theme
    {
        return Theme::new()
            ->primaryColor($accentColor)
            ->font(base: Font::Inter)
            ->grays('slate')
            ->radius('0.5rem')
            ->spacing('md');
    }
}
