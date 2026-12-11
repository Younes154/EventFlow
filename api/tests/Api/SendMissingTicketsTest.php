<?php

namespace App\Tests\Api;

use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\RegistrationStatus;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class SendMissingTicketsTest extends ApiTestCase
{
    public function testOnlyTicketsThatNeverLeftAreSent(): void
    {
        $event = $this->event('+1 week');
        $this->register('gratuit@eventflow.test', $event, RegistrationStatus::Confirmed, '-6 minutes');
        $this->register('paye@eventflow.test', $event, RegistrationStatus::Paid, '-6 minutes');
        $this->register('non-paye@eventflow.test', $event, RegistrationStatus::PendingPayment, '-6 minutes');
        $this->register('recent@eventflow.test', $event, RegistrationStatus::Confirmed, '-4 minutes'); // Au worker de le faire.
        $this->register('deja-envoye@eventflow.test', $event, RegistrationStatus::Confirmed, '-6 minutes')->markTicketAsSent();
        $this->register('termine@eventflow.test', $this->event('-1 minute'), RegistrationStatus::Confirmed, '-6 minutes');
        $this->em->flush();

        $this->sendMissingTickets();

        $this->assertEmailCount(2);
        $this->assertEmailAddressContains($this->getMailerMessage(0), 'To', 'gratuit@eventflow.test');
        $this->assertEmailAddressContains($this->getMailerMessage(1), 'To', 'paye@eventflow.test');
    }

    public function testAFailedTicketDoesNotBlockTheOthers(): void
    {
        $event = $this->event('+1 week');
        $this->register('adresse-invalide', $event, RegistrationStatus::Confirmed, '-6 minutes');
        $validId = $this->register('alice@eventflow.test', $event, RegistrationStatus::Confirmed, '-6 minutes')->getId();

        $this->sendMissingTickets();

        $this->assertEmailCount(1);
        $this->em->clear();
        $this->assertTrue($this->em->find(Registration::class, $validId)->isTicketSent());
    }

    private function sendMissingTickets(): void
    {
        (new CommandTester((new Application(self::$kernel))->find('app:send-missing-tickets')))->execute([]);
    }

    private function event(string $startsAt): Event
    {
        $event = (new Event())->setTitle('Soirée test')->setLocation('Salle 101')->setStartsAt(new \DateTimeImmutable($startsAt));
        $this->em->persist($event);

        return $event;
    }

    private function register(string $email, Event $event, RegistrationStatus $status, string $createdAt): Registration
    {
        $registration = new Registration($this->createUser($email), $event, $status);
        $this->em->persist($registration);
        $this->em->flush();
        $this->em->createQuery('UPDATE '.Registration::class.' r SET r.createdAt = :createdAt WHERE r = :registration')
            ->execute(['createdAt' => new \DateTimeImmutable($createdAt), 'registration' => $registration]);

        return $registration;
    }
}
