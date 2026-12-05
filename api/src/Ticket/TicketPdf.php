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
            'title' => $this->fit($registration->getEvent()->getTitle()),
            'location' => $this->fit($registration->getEvent()->getLocation()),
            'qrCode' => (new Builder(writer: new SvgWriter(), data: $code))->build()->getDataUri(),
        ]));
        $pdf->setPaper('A5');
        $pdf->render();

        return $pdf->output();
    }

    /** Raccourcit un texte trop long (le billet tient sur une page) et retire les émojis, absents de la police. */
    private function fit(string $text): string
    {
        $text = trim((string) preg_replace('/[\x{10000}-\x{10FFFF}\x{FE0F}\x{200D}]/u', '', $text));

        return mb_strimwidth($text, 0, 100, '…');
    }
}
