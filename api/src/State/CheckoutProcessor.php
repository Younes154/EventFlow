<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Registration;
use App\Entity\RegistrationStatus;
use App\Payment\Checkout;
use App\Payment\PaymentGateway;
use App\Repository\RegistrationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Ouvre la page de paiement d'une inscription en attente.
 *
 * @implements ProcessorInterface<Registration|null, Checkout>
 */
final class CheckoutProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RegistrationRepository $registrations,
        private readonly PaymentGateway $gateway,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Checkout
    {
        return $this->em->wrapInTransaction(function () use ($data): Checkout {
            // Deux clics simultanés sur « Payer » passent l'un après l'autre et obtiennent la même page.
            $registration = $data ? $this->registrations->findLocked($data->getId()) : null;
            if (null === $registration) {
                throw new NotFoundHttpException('Inscription introuvable.');
            }

            if (RegistrationStatus::PendingPayment !== $registration->getStatus()) {
                throw new ConflictHttpException('Cette inscription est déjà confirmée.');
            }

            // Le prix ou la date ont pu changer pendant l'attente du verrou : on relit l'événement.
            $this->em->refresh($registration->getEvent());
            if ($registration->getEvent()->alreadyStarted()) {
                throw new ConflictHttpException('Cet événement a déjà commencé : le paiement est fermé.');
            }

            return new Checkout($this->gateway->getCheckoutUrl($registration));
        });
    }
}
