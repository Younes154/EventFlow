<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Registration;
use App\Entity\RegistrationStatus;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Annule une inscription, sauf si elle est payée.
 *
 * @implements ProcessorInterface<Registration, void>
 */
final class CancelProcessor implements ProcessorInterface
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $this->em->wrapInTransaction(function () use ($data): void {
            // Relit le statut sous verrou : le paiement vient peut-être d'être confirmé.
            $this->em->refresh($data, LockMode::PESSIMISTIC_WRITE);

            if (RegistrationStatus::Paid === $data->getStatus()) {
                throw new ConflictHttpException('Une inscription payée ne peut pas être annulée.');
            }

            $this->em->remove($data);
        });
    }
}
