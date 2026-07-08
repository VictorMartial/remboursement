<?php

namespace App\Repository;

use App\Entity\Ticket;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class TicketRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Ticket::class);
    }

    /**
     * Compte les tickets d'un utilisateur selon leur statut.
     */
    public function countByUserAndStatus(User $user, string $status): int
    {
        return (int) $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->where('t.user = :user')
            ->andWhere('t.statut = :status')
            ->setParameter('user', $user)
            ->setParameter('status', $status)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Somme des montants à rembourser pour les tickets concernés.
     */
    public function getTotalAmountToRefund(): float
    {
        $totalRemboursement = 0.0;

        foreach ($this->createQueryBuilder('t')
            ->select('t.montantARembourser')
            ->where('t.aRembourser = :aRembourser')
            ->setParameter('aRembourser', true)
            ->getQuery()
            ->getScalarResult() as $row
        ) {
            $totalRemboursement += (float) ($row['montantARembourser'] ?? 0);
        }

        return $totalRemboursement;
    }

    /**
     * Statistiques du tableau de bord administrateur.
     */
    public function getDashboardStats(): array
    {
        return [
            'total' => $this->count([]),
            'en_attente_rib' => $this->count(['statut' => Ticket::STATUT_RIB]),
            'crees' => $this->count(['statut' => Ticket::STATUT_CREE]),
            'valides' => $this->count(['statut' => Ticket::STATUT_VALIDE]),
            'refuses' => $this->count(['statut' => Ticket::STATUT_REFUSE]),
            'aev_non_recu' => $this->count(['typeRemboursement' => Ticket::TYPE_AEV]),
            'paiement_multiple' => $this->count(['typeRemboursement' => Ticket::TYPE_MULTIPLE]),
            'total_remboursement' => $this->getTotalAmountToRefund(),
        ];
    }
}