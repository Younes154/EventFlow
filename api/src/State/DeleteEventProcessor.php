<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Event;
use App\Entity\RegistrationStatus;
use App\Repository\RegistrationRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Supprime un événement, sauf s'il a des places payées ou en cours de paiement : la suppression les effacerait.
 *
 * @implements ProcessorInterface<Event, void>
 */
final class DeleteEventProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RegistrationRepository $registrations,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $this->em->wrapInTransaction(function () use ($data): void {
            // Même verrou que l'inscription : personne ne peut s'inscrire pendant la vérification.
            $this->em->lock($data, LockMode::PESSIMISTIC_WRITE);

            $paying = ['event' => $data, 'status' => [RegistrationStatus::Paid, RegistrationStatus::PendingPayment]];
            if ($this->registrations->count($paying) > 0) {
                throw new ConflictHttpException('Cet événement a des places payées ou en cours de paiement.');
            }

            $this->em->remove($data);
        });
    }
}
