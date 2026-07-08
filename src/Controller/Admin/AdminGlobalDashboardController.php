<?php

namespace App\Controller\Admin;

use App\Repository\ActivityLogRepository;
use App\Repository\TicketRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin')]
#[IsGranted('ROLE_ADMIN')]
class AdminGlobalDashboardController extends AbstractController
{
    #[Route('/global-dashboard', name: 'admin_global_dashboard', methods: ['GET'])]
    public function index(TicketRepository $ticketRepo, ActivityLogRepository $logRepo): Response
    {
        $totalTickets = $ticketRepo->count([]);
        $ticketsEnAttenteRib = $ticketRepo->count(['statut' => 'En attente RIB']);
        $ticketsCrees = $ticketRepo->count(['statut' => 'Créée']);
        $ticketsAev = $ticketRepo->count(['typeRemboursement' => 'AEV_NON_RECU']);
        $ticketsMultiple = $ticketRepo->count(['typeRemboursement' => 'PAIEMENT_MULTIPLE']);

        // Calcul du total à rembourser à partir des montants enregistrés
        $totalARembourser = $ticketRepo->getTotalAmountToRefund();

        $stats = [
            'total_tickets' => $totalTickets,
            'en_attente_rib' => $ticketsEnAttenteRib,
            'crees' => $ticketsCrees,
            'aev_non_recu' => $ticketsAev,
            'paiement_multiple' => $ticketsMultiple,
            'total_a_rembourser' => $totalARembourser,
        ];

        $recentActivity = $logRepo->findRecent(50);

        return $this->render('admin/global_dashboard.html.twig', [
            'stats' => $stats,
            'activities' => $recentActivity,
        ]);
    }

    #[Route('/global-dashboard/audit', name: 'admin_audit_log', methods: ['GET'])]
    public function auditLog(Request $request, ActivityLogRepository $logRepo): Response
    {
        $action = $request->query->get('action');
        $userId = $request->query->get('user_id') ? (int) $request->query->get('user_id') : null;

        $activities = $logRepo->findFiltered($action ?: null, $userId, 200);

        return $this->render('admin/audit_log.html.twig', [
            'activities' => $activities,
            'currentAction' => $action,
        ]);
    }
}