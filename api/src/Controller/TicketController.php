<?php

namespace App\Controller;

use App\Entity\Registration;
use App\Entity\User;
use App\Ticket\TicketPdf;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Télécharge le billet PDF. Il est refabriqué à chaque demande : même code, donc même QR code que dans le mail. */
final class TicketController
{
    #[Route('/api/registrations/{id}/ticket', name: 'ticket_download', requirements: ['id' => '[0-9]{1,9}'], methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function __invoke(Registration $registration, #[CurrentUser] User $user, TicketPdf $ticketPdf): Response
    {
        if ($registration->getUser()->getId() !== $user->getId()) {
            // 404 et non 403 : on ne révèle pas que cette inscription existe.
            throw new NotFoundHttpException('Billet introuvable.');
        }
        if (null === $registration->getTicketCode()) {
            throw new ConflictHttpException('Votre inscription n\'est pas encore confirmée.');
        }

        return new Response($ticketPdf->generate($registration), headers: [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="billet.pdf"',
        ]);
    }
}
