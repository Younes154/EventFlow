<?php

namespace App\MessageHandler;

use App\Message\GenerateTicket;
use App\Repository\RegistrationRepository;
use App\Ticket\TicketPdf;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Email;

/** Exécuté par le worker : fabrique le billet PDF et l'envoie par mail. */
#[AsMessageHandler]
final class GenerateTicketHandler
{
    public function __construct(
        private readonly RegistrationRepository $registrations,
        private readonly TicketPdf $ticketPdf,
        // Envoi direct : si le serveur mail est en panne, c'est ce message-ci qui échoue et sera retenté.
        private readonly TransportInterface $mailer,
    ) {
    }

    public function __invoke(GenerateTicket $message): void
    {
        $registration = $this->registrations->find($message->registrationId);
        if (null === $registration) {
            return; // Inscription annulée entre-temps : plus de billet à envoyer.
        }

        $title = $registration->getEvent()->getTitle();
        $this->mailer->send((new Email())
            ->from('noreply@eventflow.test')
            ->to($registration->getUser()->getEmail())
            ->subject("Votre billet : $title")
            ->text("Bonjour,\n\nVotre inscription à « $title » est confirmée.\nVotre billet est en pièce jointe : présentez son QR code à l'entrée.\n\nEventFlow")
            ->attach($this->ticketPdf->generate($registration), 'billet.pdf', 'application/pdf'));
    }
}
