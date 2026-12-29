<?php

namespace App\Controller;

use App\Service\AdminDashboardTheme;
use App\Service\ApplicationSettings;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class LoginController extends AbstractController
{
    #[Route('/login', name: 'app_login', methods: ['GET', 'POST'])]
    public function __invoke(AuthenticationUtils $auth, ApplicationSettings $settings, AdminDashboardTheme $dashboardTheme): Response
    {
        if ($this->isGranted('IS_AUTHENTICATED_FULLY')) {
            return $this->redirectToRoute('admin');
        }

        return $this->render('security/login.html.twig', [
            'error' => $auth->getLastAuthenticationError(),
            'last_username' => $auth->getLastUsername(),
            'translation_domain' => 'messages',
            'username_label' => 'Username or email',
            'settings' => $settings->values(),
            'dashboard_theme' => $dashboardTheme->create()->getAsDto(),
            'target_path' => $this->generateUrl('admin'),
            'csrf_token_intention' => 'authenticate',
            'remember_me_enabled' => true,
        ]);
    }
}
