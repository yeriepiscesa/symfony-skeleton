<?php

namespace App\Service;

use EasyCorp\Bundle\EasyAdminBundle\Config\Theme;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\Font;

final class AdminDashboardTheme
{
    public function create(): Theme
    {
        return Theme::new()
            ->font(base: FONT::Rubik)
            ->grays('stone')
            ->radius('none')
            ->spacing('sm');
    }
}