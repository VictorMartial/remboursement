<?php

namespace App\Controller\Bank;

use App\Entity\Ticket;
use App\Service\ActivityLogger;
use App\Service\RefundService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

#[Route('/bank')]
class RefundConfirmationController extends AbstractController
{
    public function __construct(
        private RefundService $refundService,
        private EntityManagerInterface $entityManager
    ) {
    }

    /**
     * Page de confirmation pour la banque
     */
    #[Route('/confirm-refund/{id}', name: 'bank_confirm_refund')]
    public function confirmRefund(Ticket $ticket, Request $request, ActivityLogger $activityLogger): Response
    {
        // Vérifier que le ticket est en attente de remboursement
        if (!$ticket->isARembourser()) {
            $this->addFlash('warning', 'Ce ticket n\'est pas en attente de remboursement.');
            return $this->redirectToRoute('bank_dashboard');
        }

        // Formulaire de confirmation
        if ($request->isMethod('POST')) {
            $reference = $request->request->get('reference');
            $this->refundService->confirmerRemboursement($ticket, $reference);

            $activityLogger->log(
                'REFUND_CONFIRMED',
                sprintf(
                    'Le remboursement du ticket #%d a été confirmé avec la référence %s',
                    $ticket->getId(),
                    $reference
                ),
                'Ticket',
                $ticket->getId(),
                ['reference' => $reference, 'montant' => $ticket->getMontantARembourser()]
            );
            
            $this->addFlash('success', '✅ Remboursement confirmé avec succès !');
            return $this->redirectToRoute('bank_dashboard');
        }

        return $this->render('bank/confirm_refund.html.twig', [
            'ticket' => $ticket,
        ]);
    }

    /**
     * Dashboard de la banque
     */
    #[Route('/dashboard', name: 'bank_dashboard')]
    public function dashboard(): Response
    {
        // Récupérer tous les tickets en attente de remboursement
        $tickets = $this->entityManager
            ->getRepository(Ticket::class)
            ->findBy([
                'aRembourser' => true,
                'statutRemboursement' => 'En attente'
            ], ['dateCommande' => 'DESC']);

        return $this->render('bank/dashboard.html.twig', [
            'tickets' => $tickets,
        ]);
    }
}