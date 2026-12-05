<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\ValidatorInterface;
use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\RegistrationStatus;
use App\Payment\PaymentGateway;
use App\Repository\RegistrationRepository;
use App\Ticket\TicketQueue;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Modifie un événement sans que la capacité puisse passer sous le nombre d'inscrits.
 * Si le prix change, les paiements en attente passent au nouveau prix.
 *
 * @implements ProcessorInterface<Event, Event>
 */
final class UpdateEventProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ValidatorInterface $validator,
        private readonly RegistrationRepository $registrations,
        private readonly PaymentGateway $gateway,
        private readonly TicketQueue $ticketQueue,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Event
    {
        $previous = $context['previous_data'] ?? null;
        $priceChanged = $previous instanceof Event && $previous->getPrice() !== $data->getPrice();

        $confirmed = $this->em->wrapInTransaction(function () use ($data, $priceChanged): array {
            // Même verrou que l'inscription : personne ne peut s'inscrire entre la vérification et l'enregistrement.
            $this->em->lock($data, LockMode::PESSIMISTIC_WRITE);
            // API Platform a déjà validé, mais sans verrou : des inscriptions ont pu arriver depuis.
            $this->validator->validate($data);

            return $priceChanged ? $this->applyNewPrice($data) : [];
        });

        // Après l'enregistrement, pour que le worker trouve des inscriptions confirmées.
        foreach ($confirmed as $registration) {
            $this->ticketQueue->add($registration);
        }

        return $data;
    }

    /**
     * Ferme les pages de paiement à l'ancien prix. Si Stripe est en panne, le prix n'est pas modifié.
     *
     * @return list<Registration> inscriptions confirmées parce que l'événement devient gratuit
     */
    private function applyNewPrice(Event $event): array
    {
        $confirmed = [];
        foreach ($this->registrations->findPendingIdsOf($event) as $id) {
            $registration = $this->registrations->findLocked($id);
            // Disparue ou payée entre-temps, ou paiement déjà reçu par Stripe : le webhook s'en charge.
            if (RegistrationStatus::PendingPayment !== $registration?->getStatus() || !$this->gateway->closeCheckout($registration)) {
                continue;
            }

            // La prochaine page de paiement sera créée avec le nouveau prix.
            $registration->setCheckoutSessionId(null);
            if (0 === $event->getPrice()) {
                $confirmed[] = $registration->setStatus(RegistrationStatus::Confirmed);
            }
        }

        return $confirmed;
    }
}
