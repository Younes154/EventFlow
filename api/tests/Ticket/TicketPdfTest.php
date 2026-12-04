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

    private function generate(RegistrationStatus $status): string
    {
        $event = (new Event())->setTitle('Soirée test')->setLocation('Salle 101')->setStartsAt(new \DateTimeImmutable('+1 week'));

        return self::getContainer()->get(TicketPdf::class)->generate(new Registration(new User('alice@eventflow.test'), $event, $status));
    }
}
