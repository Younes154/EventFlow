<?php

namespace App\Repository;

use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\RegistrationStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Registration>
 */
class RegistrationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Registration::class);
    }

    /**
     * Relit l'inscription en base et la verrouille. Renvoie null si elle vient d'être supprimée,
     * ce que EntityManager::refresh() ne signale pas.
     */
    public function findLocked(int $id): ?Registration
    {
        return $this->createQueryBuilder('r')
            ->where('r.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)
            ->getOneOrNullResult();
    }

    /** @return list<int> */
    public function findPendingIdsOf(Event $event): array
    {
        return $this->createQueryBuilder('r')
            ->select('r.id')
            ->where('r.event = :event AND r.status = :status')
            ->setParameter('event', $event)
            ->setParameter('status', RegistrationStatus::PendingPayment)
            ->getQuery()
            ->getSingleColumnResult();
    }

    /**
     * Inscriptions confirmées ou payées, réservées avant la date donnée, dont le billet n'est pas parti.
     * Les événements commencés sont ignorés.
     *
     * @return list<int>
     */
    public function findMissingTicketIds(\DateTimeImmutable $createdBefore): array
    {
        return $this->createQueryBuilder('r')
            ->select('r.id')
            ->join('r.event', 'e')
            ->where('r.status != :pending AND r.ticketSentAt IS NULL AND r.createdAt < :createdBefore AND e.startsAt > :now')
            ->setParameter('pending', RegistrationStatus::PendingPayment)
            ->setParameter('createdBefore', $createdBefore)
            ->setParameter('now', new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->orderBy('r.id')
            ->getQuery()
            ->getSingleColumnResult();
    }

    /**
     * Places en attente de paiement réservées avant la date donnée, ou dont l'événement a commencé.
     *
     * @return list<int>
     */
    public function findUnpaidIds(\DateTimeImmutable $createdBefore): array
    {
        return $this->createQueryBuilder('r')
            ->select('r.id')
            ->join('r.event', 'e')
            ->where('r.status = :status AND (r.createdAt < :createdBefore OR e.startsAt <= :now)')
            ->setParameter('status', RegistrationStatus::PendingPayment)
            ->setParameter('createdBefore', $createdBefore)
            // Les dates des événements sont enregistrées en UTC.
            ->setParameter('now', new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->getQuery()
            ->getSingleColumnResult();
    }
}
