<?php

namespace App\MessageHandler;

use App\Message\GenerateTicket;
use App\Repository\RegistrationRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class GenerateTicketHandler
{
    public function __construct(
        private readonly RegistrationRepository $registrations,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(GenerateTicket $message): void
    {
        $registration = $this->registrations->find($message->registrationId);
        if (null === $registration) {
            return; // Inscription annulée entre-temps : plus de billet à envoyer.
        }

        $this->logger->info('Billet à générer.', ['registration' => $registration->getId()]);
    }
}
