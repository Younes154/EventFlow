<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Registration;
use App\Entity\RegistrationStatus;
use App\Payment\PaymentGateway;
use App\Repository\RegistrationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Annule une inscription, sauf si elle est payée ou si l'événement a commencé.
 *
 * @implements ProcessorInterface<Registration, void>
 */
final class CancelProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RegistrationRepository $registrations,
        private readonly PaymentGateway $gateway,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $this->em->wrapInTransaction(function () use ($data): void {
            // Relit le statut sous verrou : le paiement vient peut-être d'être confirmé.
            $registration = $this->registrations->findLocked($data->getId())
                ?? throw new NotFoundHttpException('Inscription introuvable.');

            if (RegistrationStatus::Paid === $registration->getStatus()) {
                throw new ConflictHttpException('Une inscription payée ne peut pas être annulée.');
            }

            if ($registration->getEvent()->alreadyStarted()) {
                throw new ConflictHttpException("Cet événement a déjà commencé : l'annulation est fermée.");
            }

            // Ferme d'abord la page Stripe : sinon on pourrait encore payer une place annulée.
            if (RegistrationStatus::PendingPayment === $registration->getStatus() && !$this->gateway->closeCheckout($registration)) {
                throw new ConflictHttpException('Votre paiement est déjà reçu, il est en cours de confirmation.');
            }

            $this->em->remove($registration);
        });
    }
}
