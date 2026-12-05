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

    /** @return list<int> */
    public function findUnpaidIds(\DateTimeImmutable $createdBefore): array
    {
        return $this->createQueryBuilder('r')
            ->select('r.id')
            ->where('r.status = :status AND r.createdAt < :createdBefore')
            ->setParameter('status', RegistrationStatus::PendingPayment)
            ->setParameter('createdBefore', $createdBefore)
            ->getQuery()
            ->getSingleColumnResult();
    }
}
