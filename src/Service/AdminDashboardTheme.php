<?php

namespace App\Service;

use EasyCorp\Bundle\EasyAdminBundle\Config\Option\Font;
use EasyCorp\Bundle\EasyAdminBundle\Config\Theme;

final class AdminDashboardTheme
{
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
