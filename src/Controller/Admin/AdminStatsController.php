<?php

namespace App\Controller\Admin;

use App\Repository\TicketRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin')]
#[IsGranted('ROLE_ADMIN')]
class AdminStatsController extends AbstractController
{
    #[Route('/stats', name: 'admin_stats')]
    public function index(TicketRepository $repo): Response
    {
        return $this->render('admin/stats.html.twig', [
            'stats' => $repo->getDashboardStats()
        ]);
    }
}