<?php

namespace App\Tests\Api;

use ApiPlatform\Metadata\Patch;
use ApiPlatform\Validator\Exception\ValidationException;
use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\RegistrationStatus;
use App\Message\GenerateTicket;
use App\State\UpdateEventProcessor;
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

    public function testUserCanRegister(): void
    {
        $this->createUser('alice@eventflow.test');
        $event = $this->createEvent();

        $this->register('alice@eventflow.test', $event);

        $this->assertResponseStatusCodeSame(201);
        $this->assertJsonContains(['event' => '/api/events/'.$event->getId(), 'status' => 'confirmed']);
        $this->assertEquals([new GenerateTicket($this->em->getRepository(Registration::class)->findOneBy([])->getId())], $this->getQueuedMessages());
    }

    public function testRegistrationIsRefusedWhenEventIsFull(): void
    {
        $event = $this->createEvent(capacity: 1);
        $this->em->persist(new Registration($this->createUser('alice@eventflow.test'), $event));
        $this->createUser('bob@eventflow.test');

        $this->register('bob@eventflow.test', $event);

        $this->assertResponseStatusCodeSame(409);
        $this->assertJsonContains(['detail' => 'Cet événement est complet.']);
    }

    public function testRegisteringTwiceIsRefused(): void
    {
        $this->createUser('alice@eventflow.test');
        $event = $this->createEvent();
        $this->register('alice@eventflow.test', $event);

        $this->register('alice@eventflow.test', $event);

        $this->assertResponseStatusCodeSame(409);
        $this->assertJsonContains(['detail' => 'Vous êtes déjà inscrit à cet événement.']);
    }

    public function testRegisteringToPastEventIsRefused(): void
    {
        $this->createUser('alice@eventflow.test');
        $event = $this->createEvent(startsAt: '-1 hour');

        $this->register('alice@eventflow.test', $event);

        $this->assertResponseStatusCodeSame(409);
        $this->assertJsonContains(['detail' => 'Cet événement est déjà passé.']);
    }

    public function testEventsExposeRemainingPlaces(): void
    {
        $event = $this->createEvent(capacity: 3);
        $this->em->persist(new Registration($this->createUser('alice@eventflow.test'), $event));
        $this->em->flush();
        $client = $this->createAuthenticatedClient('alice@eventflow.test');

        $client->request('GET', '/api/events');
        $this->assertJsonContains(['member' => [['remainingPlaces' => 2]]]);

        $client->request('GET', '/api/events/'.$event->getId());
        $this->assertJsonContains(['remainingPlaces' => 2]);
    }

    public function testUserOnlySeesOwnRegistrations(): void
    {
        $event = $this->createEvent();
        $this->em->persist(new Registration($this->createUser('alice@eventflow.test'), $event));
        $this->em->persist($bobs = new Registration($this->createUser('bob@eventflow.test'), $event));
        $this->em->flush();
        $client = $this->createAuthenticatedClient('alice@eventflow.test');

        $this->assertSame(1, $client->request('GET', '/api/registrations')->toArray()['totalItems']);

        $client->request('GET', '/api/registrations/'.$bobs->getId());
        $this->assertResponseStatusCodeSame(404);

        $client->request('DELETE', '/api/registrations/'.$bobs->getId());
        $this->assertResponseStatusCodeSame(404);
    }

    public function testCancellingFreesThePlace(): void
    {
        $event = $this->createEvent(capacity: 1);
        $this->em->persist($registration = new Registration($this->createUser('alice@eventflow.test'), $event));
        $this->createUser('bob@eventflow.test');

        $this->createAuthenticatedClient('alice@eventflow.test')->request('DELETE', '/api/registrations/'.$registration->getId());
        $this->assertResponseStatusCodeSame(204);

        $this->register('bob@eventflow.test', $event);
        $this->assertResponseStatusCodeSame(201);
    }

    public function testCapacityCannotGoBelowRegistrations(): void
    {
        $event = $this->createEvent(capacity: 2);
        $this->em->persist(new Registration($this->createUser('alice@eventflow.test'), $event));
        $this->em->persist(new Registration($this->createUser('bob@eventflow.test'), $event));
        $this->createUser('admin@eventflow.test', roles: ['ROLE_ADMIN']);

        $this->createAuthenticatedClient('admin@eventflow.test')->request('PATCH', '/api/events/'.$event->getId(), [
            'json' => ['capacity' => 1],
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
        ]);

        $this->assertResponseStatusCodeSame(422);
    }

    /** Le cas de deux requêtes simultanées : les inscriptions arrivent après la première validation. */
    public function testCapacityIsCheckedAgainWhenSaving(): void
    {
        $event = $this->createEvent(capacity: 2);
        $this->em->persist(new Registration($this->createUser('alice@eventflow.test'), $event));
        $this->em->persist(new Registration($this->createUser('bob@eventflow.test'), $event));
        $this->em->flush();
        $this->em->clear();
        $event = $this->em->find(Event::class, $event->getId())->setCapacity(1);

        $this->expectException(ValidationException::class);
        self::getContainer()->get(UpdateEventProcessor::class)->process($event, new Patch());
    }

    public function testPriceChangeClosesThePaymentPage(): void
    {
        $event = $this->createEvent(price: 1000);
        $waiting = $this->createPendingRegistration('alice@eventflow.test', $event, 'cs_old_price');
        $paying = $this->createPendingRegistration('bob@eventflow.test', $event, 'cs_already_paid');

        $this->updateEvent($event, ['price' => 2000]);

        $this->assertResponseIsSuccessful();
        $waiting = $this->reload($waiting);
        $paying = $this->reload($paying);
        $this->assertNull($waiting->getCheckoutSessionId());
        $this->assertSame(RegistrationStatus::PendingPayment, $waiting->getStatus());
        // Déjà payée à l'ancien prix : le webhook la confirmera.
        $this->assertSame('cs_already_paid', $paying->getCheckoutSessionId());
    }

    public function testOtherChangesKeepThePaymentPage(): void
    {
        $event = $this->createEvent(price: 1000);
        $waiting = $this->createPendingRegistration('alice@eventflow.test', $event, 'cs_current');

        $this->updateEvent($event, ['title' => 'Nouveau titre', 'price' => 1000]);

        $this->assertResponseIsSuccessful();
        $this->assertSame('cs_current', $this->reload($waiting)->getCheckoutSessionId());
    }

    public function testEventMadeFreeConfirmsWaitingRegistrations(): void
    {
        $event = $this->createEvent(price: 1000);
        $waiting = $this->createPendingRegistration('alice@eventflow.test', $event, 'cs_old_price');
        $paying = $this->createPendingRegistration('bob@eventflow.test', $event, 'cs_already_paid');

        $this->updateEvent($event, ['price' => 0]);

        $this->assertResponseIsSuccessful();
        $this->assertEquals([new GenerateTicket($waiting->getId())], $this->getQueuedMessages());
        $waiting = $this->reload($waiting);
        $paying = $this->reload($paying);
        $this->assertSame(RegistrationStatus::Confirmed, $waiting->getStatus());
        $this->assertNotNull($waiting->getTicketCode());
        $this->assertSame(RegistrationStatus::PendingPayment, $paying->getStatus());
    }

    public function testPriceIsKeptWhenStripeIsDown(): void
    {
        $event = $this->createEvent(price: 1000);
        $this->createPendingRegistration('alice@eventflow.test', $event, 'cs_stripe_down');

        $this->updateEvent($event, ['price' => 2000]);

        $this->assertResponseStatusCodeSame(503);
        $this->em->clear();
        $this->assertSame(1000, $this->em->find(Event::class, $event->getId())->getPrice());
    }

    public function testPaidRegistrationWaitsForPaymentAndTakesAPlace(): void
    {
        $this->createUser('alice@eventflow.test');
        $this->createUser('bob@eventflow.test');
        $event = $this->createEvent(capacity: 1, price: 1000);

        $this->register('alice@eventflow.test', $event);
        $this->assertJsonContains(['status' => 'pending_payment']);
        $this->assertSame([], $this->getQueuedMessages());

        $this->register('bob@eventflow.test', $event);
        $this->assertResponseStatusCodeSame(409);
    }

    public function testCheckoutIsOnlyForOwnPendingRegistration(): void
    {
        $alice = $this->createUser('alice@eventflow.test');
        $this->createUser('bob@eventflow.test');
        $this->em->persist($pending = new Registration($alice, $this->createEvent(price: 1000), RegistrationStatus::PendingPayment));
        $this->em->persist($confirmed = new Registration($alice, $this->createEvent()));
        $this->em->flush();

        $client = $this->createAuthenticatedClient('alice@eventflow.test');
        $client->request('POST', '/api/registrations/'.$pending->getId().'/checkout');
        $this->assertJsonContains(['url' => 'https://paiement.test/'.$pending->getId()]);
        $client->request('POST', '/api/registrations/'.$confirmed->getId().'/checkout');
        $this->assertResponseStatusCodeSame(409);

        $this->createAuthenticatedClient('bob@eventflow.test')->request('POST', '/api/registrations/'.$pending->getId().'/checkout');
        $this->assertResponseStatusCodeSame(404);
    }

    public function testNoPaymentNorCancellationOnceTheEventHasStarted(): void
    {
        $alice = $this->createUser('alice@eventflow.test');
        $this->em->persist($pending = new Registration($alice, $this->createEvent(startsAt: '-1 hour', price: 1000), RegistrationStatus::PendingPayment));
        $this->em->persist($confirmed = new Registration($alice, $this->createEvent(startsAt: '-1 hour')));
        $this->em->flush();

        $client = $this->createAuthenticatedClient('alice@eventflow.test');
        $client->request('POST', '/api/registrations/'.$pending->getId().'/checkout');
        $this->assertResponseStatusCodeSame(409);
        $client->request('DELETE', '/api/registrations/'.$pending->getId());
        $this->assertResponseStatusCodeSame(409);
        $client->request('DELETE', '/api/registrations/'.$confirmed->getId());
        $this->assertResponseStatusCodeSame(409);
        $this->assertCount(2, $client->request('GET', '/api/registrations')->toArray()['member']);
    }

    public function testTicketCanOnlyBeDownloadedByItsOwner(): void
    {
        $alice = $this->createUser('alice@eventflow.test');
        $this->createUser('bob@eventflow.test');
        $this->em->persist($confirmed = new Registration($alice, $this->createEvent()));
        $this->em->persist($pending = new Registration($alice, $this->createEvent(price: 1000), RegistrationStatus::PendingPayment));
        $this->em->flush();

        static::createClient()->request('GET', '/api/registrations/'.$confirmed->getId().'/ticket');
        $this->assertResponseStatusCodeSame(401);

        $this->createAuthenticatedClient('bob@eventflow.test')->request('GET', '/api/registrations/'.$confirmed->getId().'/ticket');
        $this->assertResponseStatusCodeSame(404); // Comme s'il n'existait pas.

        $client = $this->createAuthenticatedClient('alice@eventflow.test');
        $this->assertStringStartsWith('%PDF', $client->request('GET', '/api/registrations/'.$confirmed->getId().'/ticket')->getContent());
        $client->request('GET', '/api/registrations/'.$pending->getId().'/ticket');
        $this->assertResponseStatusCodeSame(409);
    }

    private function createPendingRegistration(string $email, Event $event, string $checkoutSessionId): Registration
    {
        $registration = new Registration($this->createUser($email), $event, RegistrationStatus::PendingPayment);
        $this->em->persist($registration->setCheckoutSessionId($checkoutSessionId));
        $this->em->flush();

        return $registration;
    }

    private function reload(Registration $registration): Registration
    {
        $this->em->clear();

        return $this->em->find(Registration::class, $registration->getId());
    }

    /** @param array<string, mixed> $changes */
    private function updateEvent(Event $event, array $changes): void
    {
        $this->createUser('admin@eventflow.test', roles: ['ROLE_ADMIN']);
        $this->createAuthenticatedClient('admin@eventflow.test')->request('PATCH', '/api/events/'.$event->getId(), [
            'headers' => ['content-type' => 'application/merge-patch+json'],
            'json' => $changes,
        ]);
    }

    private function register(string $email, Event $event): void
    {
        $this->createAuthenticatedClient($email)->request('POST', '/api/events/'.$event->getId().'/registrations');
    }

    private function createEvent(int $capacity = 10, string $startsAt = '+1 week', int $price = 0): Event
    {
        $event = (new Event())
            ->setTitle('Soirée test')
            ->setLocation('Salle 101')
            ->setCapacity($capacity)
            ->setPrice($price)
            ->setStartsAt(new \DateTimeImmutable($startsAt));
        $this->em->persist($event);
        $this->em->flush();

        return $event;
    }
}
