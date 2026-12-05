<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\ValidatorInterface;
use App\Entity\Event;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Modifie un événement sans que la capacité puisse passer sous le nombre d'inscrits.
 *
 * @implements ProcessorInterface<Event, Event>
 */
final class UpdateEventProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ValidatorInterface $validator,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Event
    {
        $this->em->wrapInTransaction(function () use ($data): void {
            // Même verrou que l'inscription : personne ne peut s'inscrire entre la vérification et l'enregistrement.
            $this->em->lock($data, LockMode::PESSIMISTIC_WRITE);
            // API Platform a déjà validé, mais sans verrou : des inscriptions ont pu arriver depuis.
            $this->validator->validate($data);
        });

        return $data;
    }
}
