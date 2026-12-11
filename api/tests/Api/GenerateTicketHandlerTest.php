<?php

namespace App\Tests\Api;

use App\Entity\Event;
use App\Entity\Registration;
use App\Message\GenerateTicket;
use App\MessageHandler\GenerateTicketHandler;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\EventListener\StopWorkerOnMessageLimitListener;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Messenger\Worker;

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

    /** Comme avec `messenger:failed:retry`, qui enchaîne les messages sans réinitialiser les services. */
    public function testAFailedTicketDoesNotBreakTheNextOne(): void
    {
        $event = (new Event())->setTitle('Soirée test')->setLocation('Salle 101')->setStartsAt(new \DateTimeImmutable('+1 week'));
        $this->em->persist($event);
        $this->em->persist($broken = new Registration($this->createUser('adresse-invalide'), $event));
        $this->em->persist($valid = new Registration($this->createUser('alice@eventflow.test'), $event));
        $this->em->flush();
        $validId = $valid->getId();

        $queue = new InMemoryTransport();
        $queue->send(new Envelope(new GenerateTicket($broken->getId())));
        $queue->send(new Envelope(new GenerateTicket($validId)));
        $dispatcher = new EventDispatcher();
        $dispatcher->addSubscriber(new StopWorkerOnMessageLimitListener(2));
        (new Worker(['failed' => $queue], self::getContainer()->get(MessageBusInterface::class), $dispatcher))->run();

        $this->assertEmailCount(1);
        $this->em->clear();
        $this->assertTrue($this->em->find(Registration::class, $validId)->isTicketSent());
        $this->assertCount(1, $queue->getAcknowledged());
    }

    private function handle(int $registrationId): void
    {
        self::getContainer()->get(GenerateTicketHandler::class)(new GenerateTicket($registrationId));
    }
}
