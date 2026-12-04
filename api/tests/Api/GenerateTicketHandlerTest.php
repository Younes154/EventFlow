<?php

namespace App\Tests\Api;

use App\Entity\Event;
use App\Entity\Registration;
use App\Message\GenerateTicket;
use App\MessageHandler\GenerateTicketHandler;

final class GenerateTicketHandlerTest extends ApiTestCase
{
    public function testTicketIsSentAsPdfAttachment(): void
    {
        $event = (new Event())->setTitle('Soirée test')->setLocation('Salle 101')->setStartsAt(new \DateTimeImmutable('+1 week'));
        $this->em->persist($event);
        $this->em->persist($registration = new Registration($this->createUser('alice@eventflow.test'), $event));
        $this->em->flush();

        $this->handle($registration->getId());
        $this->handle($registration->getId()); // Message reçu deux fois : un seul mail.

        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertEmailAddressContains($email, 'To', 'alice@eventflow.test');
        $this->assertEmailAttachmentCount($email, 1);
        $this->assertStringStartsWith('%PDF', $email->getAttachments()[0]->getBody());
    }

    public function testNothingIsSentForACancelledRegistration(): void
    {
        $this->handle(999);

        $this->assertEmailCount(0);
    }

    private function handle(int $registrationId): void
    {
        self::getContainer()->get(GenerateTicketHandler::class)(new GenerateTicket($registrationId));
    }
}
