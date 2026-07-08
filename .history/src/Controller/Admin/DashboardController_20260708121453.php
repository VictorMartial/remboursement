<?php

namespace App\Controller\Admin;

use App\Entity\User;
use App\Repository\ActivityLogRepository;
use App\Repository\TicketRepository;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Config\UserMenu;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Core\User\UserInterface;

class DashboardController extends AbstractDashboardController
{
    private TicketRepository $ticketRepository;
    private ActivityLogRepository $activityLogRepository;

    public function __construct(TicketRepository $ticketRepository, ActivityLogRepository $activityLogRepository)
    {
        $this->ticketRepository = $ticketRepository;
        $this->activityLogRepository = $activityLogRepository;
    }

    #[Route('/admin', name: 'admin')]
    public function index(): Response
    {
        $stats = [
            'total_tickets' => $this->ticketRepository->count([]),
            'total_a_rembourser' => $this->ticketRepository->getTotalAmountToRefund(),
            'en_attente_rib' => $this->ticketRepository->count(['typeRemboursement' => 'AEV_NON_RECU']),
            'crees' => $this->ticketRepository->count(['typeRemboursement' => 'PAIEMENT_MULTIPLE']),
            'valides' => $this->ticketRepository->count(['statutRemboursement' => 'Réussi']),
            'refuses' => $this->ticketRepository->count(['statutRemboursement' => 'Échoué']),
        ];

        $activities = $this->activityLogRepository->findRecent(10);
        $actionStats = $this->activityLogRepository->getStatsByAction();

        return $this->render('admin/dashboard.html.twig', [
            'stats' => $stats,
            'activities' => $activities,
            'action_stats' => $actionStats,
        ]);
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('Gestion Remboursement');
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Dashboard', 'fa fa-home');
        yield MenuItem::linkToCrud('Utilisateurs', 'fas fa-user', User::class);
    }

    public function configureUserMenu(UserInterface $user): UserMenu
    {
        return parent::configureUserMenu($user)
            ->addMenuItems([
                MenuItem::section('Apparence'),
                MenuItem::linkToUrl('Clair', 'fa fa-sun', '#')
                    ->setHtmlAttributes(['data-theme-choice' => 'light', 'onclick' => 'return false;']),
                MenuItem::linkToUrl('Sombre', 'fa fa-moon', '#')
                    ->setHtmlAttributes(['data-theme-choice' => 'dark', 'onclick' => 'return false;']),
                MenuItem::linkToUrl('Système', 'fa fa-desktop', '#')
                    ->setHtmlAttributes(['data-theme-choice' => 'system', 'onclick' => 'return false;']),
            ]);
    }

    public function configureAssets(): Assets
    {
        return Assets::new()
            ->addJsFile('js/admin-theme.js');
    }
}