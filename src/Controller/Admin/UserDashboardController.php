<?php

namespace App\Controller\Admin;

use App\Entity\User;
use App\Repository\TicketRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/user')]
#[IsGranted('ROLE_USER')]
class UserDashboardController extends AbstractController
{
    #[Route('/dashboard', name: 'user_dashboard', methods: ['GET'])]
    public function dashboard(): Response
    {
        /** @var User|null $user */
        $user = $this->getUser();

        return $this->render('user/dashboard.html.twig', [
            'user' => $user,
        ]);
    }

    #[Route('/ticket/new', name: 'user_ticket_new', methods: ['GET'])]
    public function newTicket(): Response
    {
        return $this->render('user/new_ticket.html.twig');
    }

    #[Route('/tickets', name: 'user_tickets', methods: ['GET'])]
    public function tickets(TicketRepository $ticketRepository): Response
    {
        /** @var User|null $user */
        $user = $this->getUser();

        $tickets = $ticketRepository->findBy(
            ['user' => $user],
            ['dateCommande' => 'DESC']
        );

        return $this->render('user/tickets.html.twig', [
            'user' => $user,
            'tickets' => $tickets,
        ]);
    }
}