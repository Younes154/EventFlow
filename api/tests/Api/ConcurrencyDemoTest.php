<?php

namespace App\Tests\Api;

use App\Command\ConcurrencyDemoCommand;
use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\RegistrationStatus;
use App\Entity\User;

final class ConcurrencyDemoTest extends ApiTestCase
{
    public function testCleanupOnlyDeletesDemoData(): void
    {
        // Un vrai événement qui porte le même titre que celui de la démo.
        $real = $this->event('Salle 101');
        $this->em->persist(new Registration($this->createUser('alice@eventflow.test'), $real, RegistrationStatus::Paid));
        // Les restes d'une démo interrompue.
        $this->event('Nulle part');
        $this->createUser('demo-concurrency-1@eventflow.test');

        self::getContainer()->get(ConcurrencyDemoCommand::class)->deleteDemoData();

        $this->em->clear();
        $this->assertSame(['Salle 101'], array_map(static fn (Event $event) => $event->getLocation(), $this->em->getRepository(Event::class)->findAll()));
        $this->assertSame(['alice@eventflow.test'], array_map(static fn (User $user) => $user->getUserIdentifier(), $this->em->getRepository(User::class)->findAll()));
        $this->assertSame(1, $this->em->getRepository(Registration::class)->count());
    }

    private function event(string $location): Event
    {
        $event = (new Event())->setTitle('Démo de concurrence (temporaire)')->setLocation($location)->setStartsAt(new \DateTimeImmutable('+1 week'));
        $this->em->persist($event);
        $this->em->flush();

        return $event;
    }
}
