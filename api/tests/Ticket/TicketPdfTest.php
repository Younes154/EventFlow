<?php

namespace App\Tests\Ticket;

use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\RegistrationStatus;
use App\Entity\User;
use App\Ticket\TicketPdf;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class TicketPdfTest extends KernelTestCase
{
    public function testConfirmedRegistrationHasAPdfTicket(): void
    {
        $this->assertStringStartsWith('%PDF', $this->generate(RegistrationStatus::Confirmed));
    }

    public function testUnpaidRegistrationHasNoTicket(): void
    {
        $this->expectException(\LogicException::class);

        $this->generate(RegistrationStatus::PendingPayment);
    }

    public function testVeryLongTitleAndLocationStayOnOnePage(): void
    {
        $pdf = $this->generate(RegistrationStatus::Confirmed, str_repeat('WWWW ', 51), str_repeat('WWWW ', 51));

        $this->assertSame(1, preg_match_all('#/Type /Page\b#', $pdf));
    }

    private function generate(RegistrationStatus $status, string $title = 'Soirée test', string $location = 'Salle 101'): string
    {
        $event = (new Event())->setTitle($title)->setLocation($location)->setStartsAt(new \DateTimeImmutable('+1 week'));

        return self::getContainer()->get(TicketPdf::class)->generate(new Registration(new User('alice@eventflow.test'), $event, $status));
    }
}
