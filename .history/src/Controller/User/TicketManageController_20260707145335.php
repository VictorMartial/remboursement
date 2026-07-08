<?php

namespace App\Controller\User;

use App\Entity\Ticket;
use App\Service\ActivityLogger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\SluggerInterface;

class TicketManageController extends AbstractController
{
    // ===================== ÉTAPE 1 : type de remboursement =====================
    #[Route('/ticket/new', name: 'ticket_new_step1', methods: ['GET', 'POST'])]
    public function newStep1(Request $request): Response
    {
        if ($request->isMethod('POST')) {
            $type = $request->request->get('type_remboursement');

            if (!in_array($type, ['AEV_NON_RECU', 'PAIEMENT_MULTIPLE'], true)) {
                $this->addFlash('error', 'Veuillez choisir un type de remboursement valide.');
                return $this->redirectToRoute('ticket_new_step1');
            }

            $request->getSession()->set('ticket_type_remboursement', $type);

            return $this->redirectToRoute('ticket_new_step2');
        }

        return $this->render('user/ticket/step1_type.html.twig');
    }

    // ===================== ÉTAPE 2 : détails du paiement =====================
    #[Route('/ticket/new/details', name: 'ticket_new_step2', methods: ['GET', 'POST'])]
    public function newStep2(Request $request, EntityManagerInterface $em, ActivityLogger $activityLogger): Response
    {
        $type = $request->getSession()->get('ticket_type_remboursement');

        if (!$type) {
            return $this->redirectToRoute('ticket_new_step1');
        }

        if ($request->isMethod('POST')) {
            $ticket = new Ticket();
            $ticket->setUser($this->getUser());
            $ticket->setTypeRemboursement($type);

            $dateCommande = $request->request->get('date_commande');
            if ($dateCommande) {
                $ticket->setDateCommande(new \DateTimeImmutable($dateCommande));
            }

            $ticket->setIdCommande($request->request->get('id_commande'));
            $ticket->setReferenceCommande($request->request->get('reference_commande'));
            $ticket->setMethodePaiement($request->request->get('methode_paiement'));
            $ticket->setIdentifiantCompte($request->request->get('identifiant_compte'));
            $ticket->setMontantCommande($request->request->get('montant_commande'));
            $ticket->setQuantite((int) $request->request->get('quantite', 1));
            $ticket->setMontantUnitaire($request->request->get('montant_unitaire'));
            $ticket->setMontantARembourser($request->request->get('montant_remboursement'));
            $ticket->setReferencePaiement($request->request->get('reference_paiement'));
            $ticket->setStatutPaiement($request->request->get('statut_commande'));
            $ticket->setDescription($request->request->get('description'));

            // Le ticket attend d'abord la confirmation de l'interlocuteur
            // avant que l'utilisateur puisse envoyer son RIB (étape 3)
            $ticket->setStatut('En attente confirmation');
            $ticket->setARembourser(true);

            $em->persist($ticket);
            $em->flush();

            $actionLabel = $type === 'AEV_NON_RECU' ? 'AEV NON RECU' : 'PAIEMENT MULTIPLE';

            // ---- AUDIT : ticket créé ----
            $activityLogger->log(
                $actionLabel,
                sprintf(
                    '%s a créé le ticket #%d (%s) - en attente de confirmation - montant à rembourser : %s €',
                    $this->getUser()?->getUserIdentifier() ?? 'Utilisateur',
                    $ticket->getId(),
                    $type === 'AEV_NON_RECU' ? 'AEV non reçu' : 'Paiement multiple',
                    $ticket->getMontantARembourser()
                ),
                'Ticket',
                $ticket->getId(),
                [
                    'type_remboursement' => $type,
                    'montant_commande' => $ticket->getMontantCommande(),
                    'montant_a_rembourser' => $ticket->getMontantARembourser(),
                    'statut_paiement' => $ticket->getStatutPaiement(),
                ]
            );

            $request->getSession()->remove('ticket_type_remboursement');

            return $this->redirectToRoute('ticket_awaiting_confirmation', ['id' => $ticket->getId()]);
        }

        return $this->render('user/ticket/step2_details.html.twig', [
            'type' => $type,
        ]);
    }

    // ===================== ÉTAPE INTERMÉDIAIRE : en attente de confirmation =====================
    #[Route('/ticket/{id}/attente', name: 'ticket_awaiting_confirmation', methods: ['GET'])]
    public function awaitingConfirmation(Ticket $ticket): Response
    {
        if ($ticket->getUser() !== $this->getUser()) {
            throw $this->createAccessDeniedException();
        }

        // Si l'interlocuteur a déjà confirmé, on redirige directement vers l'upload du RIB
        if ($ticket->getStatut() === 'En attente RIB') {
            return $this->redirectToRoute('ticket_rib_upload', ['id' => $ticket->getId()]);
        }

        return $this->render('user/ticket/step_awaiting_confirmation.html.twig', [
            'ticket' => $ticket,
        ]);
    }

    #[Route('/ticket/{id}/delete', name: 'user_ticket_delete', methods: ['POST'])]
    public function deleteTicket(Ticket $ticket, Request $request, EntityManagerInterface $em): Response
    {
        if ($ticket->getUser() !== $this->getUser()) {
            throw $this->createAccessDeniedException();
        }

        $token = $request->request->get('_token');
        if (!$this->isCsrfTokenValid('delete_ticket_' . $ticket->getId(), $token)) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');
            return $this->redirectToRoute('user_tickets');
        }

        $em->remove($ticket);
        $em->flush();

        $this->addFlash('success', 'Le ticket a bien été supprimé.');

        return $this->redirectToRoute('user_tickets');
    }

    // ===================== ÉTAPE 3 : upload du RIB =====================
    // Ne déclenche plus l'envoi automatique à la banque : l'interlocuteur vérifie
    // le RIB puis l'envoie lui-même depuis son tableau de bord (statut "RIB reçu").
    #[Route('/ticket/{id}/rib', name: 'ticket_rib_upload', methods: ['GET', 'POST'])]
    public function ribUpload(
        Ticket $ticket,
        Request $request,
        EntityManagerInterface $em,
        SluggerInterface $slugger,
        ActivityLogger $activityLogger
    ): Response {
        if ($ticket->getUser() !== $this->getUser()) {
            throw $this->createAccessDeniedException();
        }

        // Garde-fou : le ticket doit avoir été confirmé par l'interlocuteur
        if ($ticket->getStatut() !== 'En attente RIB') {
            $this->addFlash('info', 'Votre demande est en attente de confirmation par l\'interlocuteur. Vous pourrez envoyer votre RIB dès qu\'elle sera validée.');
            return $this->redirectToRoute('ticket_awaiting_confirmation', ['id' => $ticket->getId()]);
        }

        if ($request->isMethod('POST')) {
            /** @var UploadedFile|null $ribFile */
            $ribFile = $request->files->get('rib_file');

            if (!$ribFile) {
                $this->addFlash('error', 'Veuillez joindre votre RIB.');
                return $this->redirectToRoute('ticket_rib_upload', ['id' => $ticket->getId()]);
            }

            $originalFilename = pathinfo($ribFile->getClientOriginalName(), PATHINFO_FILENAME);
            $safeFilename = $slugger->slug($originalFilename);
            $newFilename = $safeFilename . '-' . uniqid() . '.' . $ribFile->guessExtension();

            $ribFile->move($this->getParameter('uploads_directory'), $newFilename);

            $ticket->setRib($newFilename);
            $ticket->setStatut(Ticket::STATUT_RIB_RECU); // ---- en attente d'envoi à la banque par l'interlocuteur ----

            $em->flush();

            $actionLabel = $ticket->getTypeRemboursement() === 'AEV_NON_RECU' ? 'AEV NON RECU' : 'PAIEMENT MULTIPLE';

            // ---- AUDIT : RIB uploadé, en attente de vérification/envoi par l'interlocuteur ----
            $activityLogger->log(
                $actionLabel,
                sprintf(
                    '%s a ajouté un RIB au ticket #%d (en attente d\'envoi à la banque par l\'interlocuteur)',
                    $this->getUser()?->getUserIdentifier() ?? 'Utilisateur',
                    $ticket->getId()
                ),
                'Ticket',
                $ticket->getId(),
                ['fichier' => $newFilename]
            );

            $this->addFlash('success', 'Votre RIB a bien été transmis. L\'interlocuteur va le vérifier avant l\'envoi à la banque.');

            return $this->redirectToRoute('user_dashboard');
        }

        return $this->render('user/ticket/step3_rib.html.twig', [
            'ticket' => $ticket,
        ]);
    }
}