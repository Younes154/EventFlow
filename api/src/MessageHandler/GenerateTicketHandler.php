<?php

namespace App\MessageHandler;

use App\Entity\Registration;
use App\Message\GenerateTicket;
use App\Repository\RegistrationRepository;
use App\Ticket\TicketPdf;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Email;

/** Exécuté par le worker : fabrique le billet PDF et l'envoie par mail. */
#[AsMessageHandler]
final class GenerateTicketHandler
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RegistrationRepository $registrations,
        private readonly TicketPdf $ticketPdf,
        // Envoi direct : si le serveur mail est en panne, c'est ce message-ci qui échoue et sera retenté.
        private readonly TransportInterface $mailer,
    ) {
    }

    public function __invoke(GenerateTicket $message): void
    {
        // Sous verrou : un message traité deux fois, même en parallèle, n'envoie qu'un seul mail.
        $this->em->wrapInTransaction(function () use ($message): void {
            $registration = $this->registrations->findLocked($message->registrationId);
            if (null === $registration || $registration->isTicketSent()) {
                return; // Inscription annulée entre-temps, ou billet déjà envoyé.
            }

            $this->send($registration);
            $registration->markTicketAsSent();
        });
    }

    private function send(Registration $registration): void
    {
        $title = $registration->getEvent()->getTitle();
        $this->mailer->send((new Email())
            ->from('noreply@eventflow.test')
            ->to($registration->getUser()->getEmail())
            ->subject("Votre billet : $title")
            ->text("Bonjour,\n\nVotre inscription à « $title » est confirmée.\nVotre billet est en pièce jointe : présentez son QR code à l'entrée.\n\nEventFlow")
            ->attach($this->ticketPdf->generate($registration), 'billet.pdf', 'application/pdf'));
    }
}
