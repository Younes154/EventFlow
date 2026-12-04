<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\RegistrationStatus;
use App\Entity\User;
use App\Message\GenerateTicket;
use App\Repository\RegistrationRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Inscrit l'utilisateur connecté à un événement.
 *
 * @implements ProcessorInterface<mixed, Registration>
 */
final class RegisterProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RegistrationRepository $registrations,
        private readonly Security $security,
        private readonly MessageBusInterface $bus,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Registration
    {
        /** @var User $user */
        $user = $this->security->getUser();

        $registration = $this->em->wrapInTransaction(function () use ($user, $uriVariables): Registration {
            // SELECT ... FOR UPDATE : les inscriptions au même événement passent une par une.
            // Sans ce verrou, deux requêtes pourraient compter la même dernière place libre.
            $event = $this->em->find(Event::class, $uriVariables['eventId'], LockMode::PESSIMISTIC_WRITE)
                ?? throw new NotFoundHttpException('Événement introuvable.');

            if ($event->getStartsAt() <= new \DateTimeImmutable()) {
                throw new ConflictHttpException('Cet événement est déjà passé.');
            }
            if ($this->registrations->count(['user' => $user, 'event' => $event]) > 0) {
                throw new ConflictHttpException('Vous êtes déjà inscrit à cet événement.');
            }
            if ($this->registrations->count(['event' => $event]) >= $event->getCapacity()) {
                throw new ConflictHttpException('Cet événement est complet.');
            }

            // Une inscription en attente de paiement occupe déjà une place.
            $status = $event->getPrice() > 0 ? RegistrationStatus::PendingPayment : RegistrationStatus::Confirmed;
            $registration = new Registration($user, $event, $status);
            $this->em->persist($registration);

            return $registration;
        });

        // Après la transaction : le worker ne doit pas chercher une inscription pas encore enregistrée.
        if (RegistrationStatus::Confirmed === $registration->getStatus()) {
            $this->bus->dispatch(new GenerateTicket($registration->getId()));
        }

        return $registration;
    }
}
