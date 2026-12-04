<?php

namespace App\Ticket;

use App\Entity\Registration;
use Dompdf\Dompdf;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;
use Twig\Environment;

/** Fabrique le billet PDF d'une inscription confirmée. */
final class TicketPdf
{
    public function __construct(private readonly Environment $twig)
    {
    }

    /** @return string contenu du fichier PDF */
    public function generate(Registration $registration): string
    {
        $code = $registration->getTicketCode() ?? throw new \LogicException('Inscription non confirmée : pas de billet.');

        $pdf = new Dompdf();
        $pdf->loadHtml($this->twig->render('ticket.html.twig', [
            'registration' => $registration,
            'qrCode' => (new Builder(writer: new SvgWriter(), data: $code))->build()->getDataUri(),
        ]));
        $pdf->setPaper('A5');
        $pdf->render();

        return $pdf->output();
    }
}
