<?php

namespace App\Ticket;

use App\Entity\Registration;
use App\Message\GenerateTicket;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;

/** Demande l'envoi d'un billet au worker, même si RabbitMQ est en panne. */
final class TicketQueue
{
    public function __construct(
        private readonly MessageBusInterface $bus,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function add(Registration $registration): void
    {
        $message = new GenerateTicket($registration->getId());

        try {
            $this->bus->dispatch($message);
        } catch (TransportException $e) {
            // L'inscription est déjà enregistrée : on garde le message en base, le worker l'y prendra.
            $this->logger->error('RabbitMQ est indisponible, billet mis dans la file de secours.', ['exception' => $e]);
            $this->bus->dispatch($message, [new TransportNamesStamp('backup')]);
        }
    }
}
