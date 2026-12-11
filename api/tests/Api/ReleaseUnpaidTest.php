<?php

namespace App\Tests\Api;

use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\RegistrationStatus;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class ReleaseUnpaidTest extends ApiTestCase
{
    public function testOnlyOldUnpaidRegistrationsAreReleased(): void
    {
        $event = (new Event())->setTitle('Concert')->setLocation('Amphi')->setPrice(1000)->setStartsAt(new \DateTimeImmutable('+1 week'));
        $this->em->persist($event);
        $this->register('abandon', $event, RegistrationStatus::PendingPayment, '-31 minutes');
        $this->register('recent', $event, RegistrationStatus::PendingPayment, '-29 minutes');
        $this->register('paye', $event, RegistrationStatus::Paid, '-31 minutes');
        $this->register('paye-sans-webhook', $event, RegistrationStatus::PendingPayment, '-31 minutes', 'cs_already_paid');
        $started = (new Event())->setTitle('Match')->setLocation('Stade')->setPrice(1000)->setStartsAt(new \DateTimeImmutable('-1 minute'));
        $this->em->persist($started);
        $this->register('trop-tard', $started, RegistrationStatus::PendingPayment, '-5 minutes');

        (new CommandTester((new Application(self::$kernel))->find('app:release-unpaid')))->execute([]);

        $left = array_map(
            static fn (Registration $registration): string => $registration->getUser()->getEmail(),
            $this->em->getRepository(Registration::class)->findBy([], ['id' => 'ASC']),
        );
        $this->assertSame(['recent', 'paye', 'paye-sans-webhook'], $left);
    }

    private function register(string $email, Event $event, RegistrationStatus $status, string $createdAt, ?string $session = null): void
    {
        $registration = new Registration($this->createUser($email), $event, $status);
        if (null !== $session) {
            $registration->setCheckoutSessionId($session);
        }
        $this->em->persist($registration);
        $this->em->flush();
        $this->em->createQuery('UPDATE '.Registration::class.' r SET r.createdAt = :createdAt WHERE r = :registration')
            ->execute(['createdAt' => new \DateTimeImmutable($createdAt), 'registration' => $registration]);
    }
}
