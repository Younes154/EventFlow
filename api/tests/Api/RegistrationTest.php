<?php

namespace App\Tests\Api;

use App\Entity\Event;
use App\Entity\Registration;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

final class RegistrationTest extends ApiTestCase
{
    public function testDatabaseRejectsDuplicateRegistration(): void
    {
        $user = $this->createUser('alice@eventflow.test');
        $event = $this->createEvent();
        $this->em->persist(new Registration($user, $event));
        $this->em->flush();

        $this->em->persist(new Registration($user, $event));

        $this->expectException(UniqueConstraintViolationException::class);
        $this->em->flush();
    }

    private function createEvent(int $capacity = 10): Event
    {
        $event = (new Event())
            ->setTitle('Soirée test')
            ->setLocation('Salle 101')
            ->setCapacity($capacity)
            ->setStartsAt(new \DateTimeImmutable('+1 week'));
        $this->em->persist($event);
        $this->em->flush();

        return $event;
    }
}
