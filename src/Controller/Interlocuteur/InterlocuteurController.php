<?php

namespace App\Controller\Interlocuteur;

use App\Entity\Ticket;
use App\Repository\TicketRepository;
use App\Service\ActivityLogger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

class InterlocuteurController extends AbstractController
{
    #[Route('/interlocuteur/dashboard', name: 'interlocuteur_dashboard')]
    public function dashboard(TicketRepository $ticketRepository): Response
    {
        $this->denyAccessUnlessGranted('ROLE_INTERLOCUTEUR');

        $ticketsEnAttente = $ticketRepository->findBy(['statut' => 'En attente confirmation']);
        $ticketsRibRecu = $ticketRepository->findBy(['statut' => Ticket::STATUT_RIB_RECU]);
        $ticketsEnAttenteBanque = $ticketRepository->findBy(
            ['statut' => Ticket::STATUT_ATTENTE_REPONSE_BANQUE],
            ['emailBanqueEnvoyeAt' => 'DESC']
        );

        return $this->render('interlocuteur/dashboard.html.twig', [
            'tickets' => $ticketsEnAttente,
            'ticketsRibRecu' => $ticketsRibRecu,
            'ticketsEnAttenteBanque' => $ticketsEnAttenteBanque,
        ]);
    }

    #[Route('/interlocuteur/ticket/{id}/confirm', name: 'ticket_confirm', methods: ['POST'])]
    public function confirmTicket(
        Ticket $ticket,
        Request $request,
        EntityManagerInterface $em,
        ActivityLogger $activityLogger
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_INTERLOCUTEUR');

        if ($ticket->getStatut() !== 'En attente confirmation') {
            $this->addFlash('error', 'Ce ticket ne peut pas être confirmé dans son état actuel.');
            return $this->redirectToRoute('interlocuteur_dashboard');
        }

        $token = $request->request->get('_token');
        if (!$this->isCsrfTokenValid('confirm_ticket_' . $ticket->getId(), $token)) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');
            return $this->redirectToRoute('interlocuteur_dashboard');
        }

        $ticket->setStatut('En attente RIB');
        $em->flush();

        $activityLogger->log(
            'CONFIRMATION',
            sprintf(
                '%s a confirmé le ticket #%d',
                $this->getUser()?->getUserIdentifier() ?? 'Interlocuteur',
                $ticket->getId()
            ),
            'Ticket',
            $ticket->getId(),
            ['ancien_statut' => 'En attente confirmation', 'nouveau_statut' => 'En attente RIB']
        );

        $this->addFlash('success', 'Le ticket a été confirmé. L\'utilisateur peut maintenant envoyer son RIB.');

        return $this->redirectToRoute('interlocuteur_dashboard');
    }

    /**
     * Envoi manuel : l'interlocuteur a vérifié le RIB reçu de l'utilisateur
     * et déclenche lui-même l'envoi de l'email à la banque.
     */
    #[Route('/interlocuteur/ticket/{id}/envoyer-banque', name: 'ticket_envoyer_banque', methods: ['POST'])]
    public function envoyerBanque(
        Ticket $ticket,
        Request $request,
        EntityManagerInterface $em,
        ActivityLogger $activityLogger,
        MailerInterface $mailer,
        ParameterBagInterface $parameterBag
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_INTERLOCUTEUR');

        if ($ticket->getStatut() !== Ticket::STATUT_RIB_RECU) {
            $this->addFlash('error', 'Ce ticket n\'est pas en attente d\'envoi à la banque.');
            return $this->redirectToRoute('interlocuteur_dashboard');
        }

        $token = $request->request->get('_token');
        if (!$this->isCsrfTokenValid('envoyer_banque_' . $ticket->getId(), $token)) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');
            return $this->redirectToRoute('interlocuteur_dashboard');
        }

        $sent = $this->sendBankEmail($ticket, $mailer, $parameterBag, $activityLogger);

        if ($sent) {
            $ticket->setStatut(Ticket::STATUT_ATTENTE_REPONSE_BANQUE);
            $ticket->setEmailBanqueEnvoyeAt(new \DateTimeImmutable());
            $em->flush();
            $this->addFlash('success', sprintf('RIB envoyé à la banque pour le ticket #%d.', $ticket->getId()));
        } else {
            $this->addFlash('error', sprintf('Échec de l\'envoi à la banque pour le ticket #%d. Le RIB reste en attente de vérification.', $ticket->getId()));
        }

        return $this->redirectToRoute('interlocuteur_dashboard');
    }

    #[Route('/interlocuteur/ticket/{id}/resend-banque', name: 'ticket_resend_banque_email', methods: ['POST'])]
    public function resendBankEmail(
        Ticket $ticket,
        Request $request,
        EntityManagerInterface $em,
        ActivityLogger $activityLogger,
        MailerInterface $mailer,
        ParameterBagInterface $parameterBag
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_INTERLOCUTEUR');

        if ($ticket->getStatut() !== Ticket::STATUT_ATTENTE_REPONSE_BANQUE) {
            $this->addFlash('error', 'Ce ticket n\'est pas en attente de réponse banque.');
            return $this->redirectToRoute('interlocuteur_dashboard');
        }

        $token = $request->request->get('_token');
        if (!$this->isCsrfTokenValid('resend_banque_' . $ticket->getId(), $token)) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');
            return $this->redirectToRoute('interlocuteur_dashboard');
        }

        $sent = $this->sendBankEmail($ticket, $mailer, $parameterBag, $activityLogger);

        if ($sent) {
            $ticket->setEmailBanqueEnvoyeAt(new \DateTimeImmutable());
            $em->flush();
            $this->addFlash('success', sprintf('Email renvoyé à la banque pour le ticket #%d.', $ticket->getId()));
        } else {
            $this->addFlash('error', sprintf('Échec du renvoi de l\'email pour le ticket #%d.', $ticket->getId()));
        }

        return $this->redirectToRoute('interlocuteur_dashboard');
    }

    #[Route('/interlocuteur/ticket/{id}/valider', name: 'ticket_valider', methods: ['POST'])]
    public function validerTicket(
        Ticket $ticket,
        Request $request,
        EntityManagerInterface $em,
        ActivityLogger $activityLogger,
        MailerInterface $mailer,
        ParameterBagInterface $parameterBag
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_INTERLOCUTEUR');

        if ($ticket->getStatut() !== Ticket::STATUT_ATTENTE_REPONSE_BANQUE) {
            $this->addFlash('error', 'Ce ticket ne peut pas être validé dans son état actuel.');
            return $this->redirectToRoute('interlocuteur_dashboard');
        }

        $token = $request->request->get('_token');
        if (!$this->isCsrfTokenValid('valider_ticket_' . $ticket->getId(), $token)) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');
            return $this->redirectToRoute('interlocuteur_dashboard');
        }

        $ticket->setStatut(Ticket::STATUT_VALIDE);
        $ticket->setStatutRemboursement('Remboursé');
        $ticket->setDateRemboursement(new \DateTimeImmutable());
        $em->flush();

        $activityLogger->log(
            'VALIDATION',
            sprintf(
                '%s a validé le ticket #%d suite à la réponse de la banque',
                $this->getUser()?->getUserIdentifier() ?? 'Interlocuteur',
                $ticket->getId()
            ),
            'Ticket',
            $ticket->getId(),
            ['ancien_statut' => Ticket::STATUT_ATTENTE_REPONSE_BANQUE, 'nouveau_statut' => Ticket::STATUT_VALIDE]
        );

        $this->notifyUser(
            $ticket,
            $mailer,
            $parameterBag,
            'Votre demande de remboursement a été validée',
            sprintf(
                '<h2>Remboursement validé</h2>
                <p>Bonjour,</p>
                <p>Votre ticket #%d a été validé par la banque et le remboursement a été effectué.</p>
                <p>Cordialement,<br>L\'équipe Remboursement</p>',
                $ticket->getId()
            )
        );

        $this->addFlash('success', sprintf('Le ticket #%d a été validé.', $ticket->getId()));

        return $this->redirectToRoute('interlocuteur_dashboard');
    }

    #[Route('/interlocuteur/ticket/{id}/refuser', name: 'ticket_refuser', methods: ['POST'])]
    public function refuserTicket(
        Ticket $ticket,
        Request $request,
        EntityManagerInterface $em,
        ActivityLogger $activityLogger,
        MailerInterface $mailer,
        ParameterBagInterface $parameterBag
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_INTERLOCUTEUR');

        if ($ticket->getStatut() !== Ticket::STATUT_ATTENTE_REPONSE_BANQUE) {
            $this->addFlash('error', 'Ce ticket ne peut pas être refusé dans son état actuel.');
            return $this->redirectToRoute('interlocuteur_dashboard');
        }

        $token = $request->request->get('_token');
        if (!$this->isCsrfTokenValid('refuser_ticket_' . $ticket->getId(), $token)) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');
            return $this->redirectToRoute('interlocuteur_dashboard');
        }

        $motif = trim((string) $request->request->get('motif_refus'));

        $ticket->setStatut(Ticket::STATUT_REFUSE);
        $ticket->setStatutRemboursement('Refusé');
        $ticket->setMotifEchec($motif !== '' ? $motif : 'Refusé par la banque');
        $em->flush();

        $activityLogger->log(
            'REFUS',
            sprintf(
                '%s a refusé le ticket #%d%s',
                $this->getUser()?->getUserIdentifier() ?? 'Interlocuteur',
                $ticket->getId(),
                $motif !== '' ? ' - Motif : ' . $motif : ''
            ),
            'Ticket',
            $ticket->getId(),
            ['ancien_statut' => Ticket::STATUT_ATTENTE_REPONSE_BANQUE, 'nouveau_statut' => Ticket::STATUT_REFUSE, 'motif' => $motif]
        );

        $this->notifyUser(
            $ticket,
            $mailer,
            $parameterBag,
            'Votre demande de remboursement a été refusée',
            sprintf(
                '<h2>Remboursement refusé</h2>
                <p>Bonjour,</p>
                <p>Votre ticket #%d a été refusé par la banque.</p>
                %s
                <p>Cordialement,<br>L\'équipe Remboursement</p>',
                $ticket->getId(),
                $motif !== '' ? '<p><strong>Motif :</strong> ' . htmlspecialchars($motif) . '</p>' : ''
            )
        );

        $this->addFlash('success', sprintf('Le ticket #%d a été refusé.', $ticket->getId()));

        return $this->redirectToRoute('interlocuteur_dashboard');
    }

    /**
     * Envoie (ou renvoie) l'email à la banque avec le RIB, le montant à rembourser
     * et la référence de paiement. Retourne true si l'envoi a réussi.
     */
    private function sendBankEmail(
        Ticket $ticket,
        MailerInterface $mailer,
        ParameterBagInterface $parameterBag,
        ActivityLogger $activityLogger
    ): bool {
        if (!$ticket->getRib()) {
            $activityLogger->log(
                'EMAIL_ECHEC',
                sprintf('Impossible d\'envoyer l\'email banque pour le ticket #%d : aucun RIB enregistré.', $ticket->getId()),
                'Ticket',
                $ticket->getId()
            );
            return false;
        }

        $ribPath = rtrim($this->getParameter('uploads_directory'), '/') . '/' . $ticket->getRib();
        $destinataire = $parameterBag->get('bank_email');

        try {
            $email = (new Email())
                ->from($parameterBag->get('app_email_from'))
                ->to($destinataire)
                ->replyTo($parameterBag->get('app_email_reply_to'))
                ->subject(sprintf('Demande de remboursement #%d - RIB joint', $ticket->getId()))
                ->html(sprintf(
                    '<h2>Nouvelle demande de remboursement</h2>
                    <p><strong>Ticket :</strong> #%d</p>
                    <p><strong>Référence paiement :</strong> %s</p>
                    <p><strong>Montant à rembourser :</strong> %s €</p>
                    <p>Veuillez trouver le RIB en pièce jointe pour procéder au virement.</p>',
                    $ticket->getId(),
                    $ticket->getReferencePaiement() ?? 'N/A',
                    $ticket->getMontantARembourser() ?? 'N/A'
                ))
                ->attachFromPath($ribPath, $ticket->getRib());

            $mailer->send($email);

            $activityLogger->log(
                'EMAIL_ENVOYE',
                sprintf(
                    'Email banque envoyé pour le ticket #%d VERS [%s] (référence : %s, montant : %s €)',
                    $ticket->getId(),
                    $destinataire,
                    $ticket->getReferencePaiement() ?? 'N/A',
                    $ticket->getMontantARembourser() ?? 'N/A'
                ),
                'Ticket',
                $ticket->getId(),
                ['destinataire' => $destinataire]
            );

            return true;
        } catch (\Exception $e) {
            $activityLogger->log(
                'EMAIL_ECHEC',
                sprintf('Échec de l\'envoi de l\'email banque pour le ticket #%d VERS [%s] : %s', $ticket->getId(), $destinataire, $e->getMessage()),
                'Ticket',
                $ticket->getId(),
                ['destinataire' => $destinataire]
            );

            return false;
        }
    }

    /**
     * Notifie l'utilisateur propriétaire du ticket par email (validation ou refus).
     * N'interrompt jamais le flux principal en cas d'échec d'envoi.
     */
    private function notifyUser(
        Ticket $ticket,
        MailerInterface $mailer,
        ParameterBagInterface $parameterBag,
        string $subject,
        string $htmlBody
    ): void {
        $ticketUser = $ticket->getUser();
        if (!$ticketUser || !$ticketUser->getEmail()) {
            return;
        }

        try {
            $email = (new Email())
                ->from($parameterBag->get('app_email_from'))
                ->to($ticketUser->getEmail())
                ->replyTo($parameterBag->get('app_email_reply_to'))
                ->subject($subject)
                ->html($htmlBody);

            $mailer->send($email);
        } catch (\Exception $e) {
            // Échec silencieux : le statut du ticket est déjà mis à jour,
            // seule la notification utilisateur est concernée.
        }
    }
}