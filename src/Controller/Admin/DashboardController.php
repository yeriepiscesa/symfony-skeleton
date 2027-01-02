<?php

namespace App\Controller\Admin;

use App\Service\AdminDashboardTheme;
use App\Service\ApplicationSettings;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Config\UserMenu;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\User\UserInterface;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
final class DashboardController extends AbstractDashboardController
{
    /** Accent color for buttons, links, and the active menu item. */
    public const ACCENT_COLOR = '#2563eb';

    public function __construct(
        private readonly ApplicationSettings $settings,
        private readonly AdminDashboardTheme $dashboardTheme,
        #[Autowire(param: 'app.admin_stylesheet')] private readonly string $adminStylesheet,
    ) {
    }

    public function index(): Response
    {
        return $this->render('admin/dashboard.html.twig', ['applicationName' => $this->settings->values()['application_name']]);
    }

    public function configureDashboard(): Dashboard
    {
        $brand = $this->renderView('_brand.html.twig', ['settings' => $this->settings->values()]);

        $dashboard = Dashboard::new()->setTitle(trim($brand))->setLocales(ApplicationSettings::LANGUAGES)->setTheme($this->dashboardTheme->create(self::ACCENT_COLOR));
        if ($path = $this->settings->faviconAssetPath()) {
            $dashboard->setFaviconPath($path);
        }

        return $dashboard;
    }

    public function configureAssets(): Assets
    {
        $assets = parent::configureAssets()->addCssFile($this->adminStylesheet);
        $sidebarWidth = $this->settings->values()['sidebar_width'];
        if (preg_match(ApplicationSettings::SIDEBAR_WIDTH_PATTERN, $sidebarWidth)) {
            $assets->addHtmlContentToHead(sprintf('<style>body.ea { --sidebar-max-width: %dpx; }</style>', (int) $sidebarWidth));
        }

        return $assets;
    }

    public function configureCrud(): Crud
    {
        $settings = $this->settings->values();
        [$decimal, $thousands] = ApplicationSettings::NUMBERS[$settings['number_format']];

        return parent::configureCrud()
            ->setTimezone($settings['timezone'])
            ->setDateFormat($settings['date_format'])
            ->setDateTimeFormat($settings['date_format'].' HH:mm')
            ->setDecimalSeparator($decimal)
            ->setThousandsSeparator($thousands);
    }

    public function configureMenuItems(): iterable
    {
        yield from parent::configureMenuItems();
        
        yield MenuItem::section('Administration');
        yield MenuItem::subMenu('User Management', 'internal:user')
            ->setPermission('ROLE_SUPERADMIN')
            ->setSubItems([
                MenuItem::linkTo(UserCrudController::class, 'Users'),
                MenuItem::linkTo(UserGroupCrudController::class, 'User Groups'),
                MenuItem::linkTo(UserRoleCrudController::class, 'User Roles'),
            ]);
        yield MenuItem::subMenu('Application', 'internal:gear')
            ->setPermission('ROLE_SUPERADMIN')
            ->setSubItems([
                MenuItem::linkTo(CompanyEntityCrudController::class, 'Entity'),
                MenuItem::linkToRoute('Settings', null, 'admin_settings'),
            ]);
    }

    public function configureUserMenu(UserInterface $user): UserMenu
    {
        return parent::configureUserMenu($user)->addMenuItems([
            MenuItem::linkToRoute('My profile', 'internal:user', 'admin_profile'),
        ]);
    }
}
