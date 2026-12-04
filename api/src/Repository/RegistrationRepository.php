<?php

namespace App\Repository;

use App\Entity\Registration;
use App\Entity\RegistrationStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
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
