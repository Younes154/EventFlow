<?php

namespace App\Tests\Api;

use App\Entity\Event;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Test d'exemple : à imiter pour vos propres fonctionnalités
 * (ex. ticket 1 : « l'inscription est refusée quand la jauge est atteinte »).
 */
final class EventTest extends ApiTestCase
{
    public function testListingEventsRequiresAuthentication(): void
    {
        static::createClient()->request('GET', '/api/events');

        $this->assertResponseStatusCodeSame(401);
    }

    public function testLoginWithWrongPasswordIsRejected(): void
    {
        $this->createUser('alice@eventflow.test');

        static::createClient()->request('POST', '/api/login', [
            'json' => ['email' => 'alice@eventflow.test', 'password' => 'wrong'],
        ]);

        $this->assertResponseStatusCodeSame(401);
    }

    public function testLoginIsBlockedAfterFiveWrongPasswords(): void
    {
        $this->createUser('alice@eventflow.test');
        $login = static fn (string $email, string $password) => static::createClient()->request('POST', '/api/login', [
            'json' => ['email' => $email, 'password' => $password],
        ]);

        for ($attempt = 0; $attempt < 5; ++$attempt) {
            $login('alice@eventflow.test', 'wrong');
            $this->assertResponseStatusCodeSame(401);
        }

        // Le bon mot de passe est refusé aussi : sinon l'attaquant saurait qu'il a trouvé.
        // Changer la casse de l'adresse ne remet pas le compteur à zéro.
        $login('alice@eventflow.test', 'password');
        $this->assertResponseStatusCodeSame(429);
        $login('ALICE@eventflow.test', 'wrong');
        $this->assertResponseStatusCodeSame(429);
    }

    public function testAuthenticatedUserCanListEvents(): void
    {
        $this->createUser('alice@eventflow.test');
        $this->em->persist((new Event())
            ->setTitle('Soirée test')
            ->setLocation('Salle 101')
            ->setCapacity(10)
            ->setStartsAt(new \DateTimeImmutable('+1 week')));
        $this->em->flush();

        $client = $this->createAuthenticatedClient('alice@eventflow.test');
        $client->request('GET', '/api/events');

        $this->assertResponseIsSuccessful();
        $this->assertJsonContains([
            'totalItems' => 1,
            'member' => [['title' => 'Soirée test', 'capacity' => 10]],
        ]);
    }

    /** L'écran lit toute la liste : avec des pages de 30, les anciens événements cacheraient les nouveaux. */
    public function testListIsNotCutIntoPages(): void
    {
        $this->createUser('alice@eventflow.test');
        for ($i = 0; $i < 31; ++$i) {
            $this->em->persist((new Event())->setTitle('Soirée '.$i)->setLocation('Salle 101')->setStartsAt(new \DateTimeImmutable('+1 week')));
        }
        $this->em->flush();

        $response = $this->createAuthenticatedClient('alice@eventflow.test')->request('GET', '/api/events');

        $this->assertCount(31, $response->toArray()['member']);
    }

    public function testStartDateKeepsItsRealTime(): void
    {
        $this->createUser('admin@eventflow.test', roles: ['ROLE_ADMIN']);
        $client = $this->createAuthenticatedClient('admin@eventflow.test');

        $id = $client->request('POST', '/api/events', [
            'json' => ['title' => 'Concert', 'location' => 'Amphi', 'capacity' => 5, 'startsAt' => '2030-01-01T20:00:00+01:00'],
            'headers' => ['Content-Type' => 'application/ld+json'],
        ])->toArray()['@id'];
        $client->request('GET', $id);

        $this->assertJsonContains(['startsAt' => '2030-01-01T19:00:00+00:00']);
    }

    #[TestWith([0, 201])]
    #[TestWith([50, 201])]
    #[TestWith([49, 422])]
    #[TestWith([-100, 422])]
    #[TestWith([100_000_000, 422])]
    public function testPriceIsFreeOrAtLeastFiftyCents(int $price, int $expectedStatus): void
    {
        $this->createUser('admin@eventflow.test', roles: ['ROLE_ADMIN']);

        $this->createAuthenticatedClient('admin@eventflow.test')->request('POST', '/api/events', [
            'json' => ['title' => 'Concert', 'location' => 'Amphi', 'capacity' => 5, 'startsAt' => '2030-01-01T20:00:00+01:00', 'price' => $price],
            'headers' => ['Content-Type' => 'application/ld+json'],
        ]);

        $this->assertResponseStatusCodeSame($expectedStatus);
    }

    #[TestWith(['startsAt', '+020000-01-01T00:00:00+00:00'])]
    #[TestWith(['startsAt', '1900-01-01T00:00:00+00:00'])]
    #[TestWith(['title', '   '])]
    #[TestWith(['title', "Con\0cert"])]
    #[TestWith(['location', "Am\0phi"])]
    #[TestWith(['description', "Soir\0ée"])]
    #[TestWith(['capacity', 2_147_483_648])]
    public function testAbsurdValuesAreRefused(string $field, string|int $value): void
    {
        $this->createUser('admin@eventflow.test', roles: ['ROLE_ADMIN']);

        $this->createAuthenticatedClient('admin@eventflow.test')->request('POST', '/api/events', [
            'json' => [$field => $value] + ['title' => 'Concert', 'location' => 'Amphi', 'capacity' => 5, 'startsAt' => '2030-01-01T20:00:00+01:00'],
            'headers' => ['Content-Type' => 'application/ld+json'],
        ]);

        $this->assertResponseStatusCodeSame(422);
    }

    #[TestWith([2000, 201])]
    #[TestWith([2001, 422])]
    public function testDescriptionLengthIsLimited(int $length, int $expectedStatus): void
    {
        $this->createUser('admin@eventflow.test', roles: ['ROLE_ADMIN']);

        $this->createAuthenticatedClient('admin@eventflow.test')->request('POST', '/api/events', [
            'json' => ['title' => 'Concert', 'location' => 'Amphi', 'capacity' => 5, 'startsAt' => '2030-01-01T20:00:00+01:00', 'description' => str_repeat('é', $length)],
            'headers' => ['Content-Type' => 'application/ld+json'],
        ]);

        $this->assertResponseStatusCodeSame($expectedStatus);
    }

    #[TestWith(['GET'])]
    #[TestWith(['PATCH'])]
    #[TestWith(['DELETE'])]
    public function testHugeEventIdIsNotFound(string $method): void
    {
        $this->createUser('admin@eventflow.test', roles: ['ROLE_ADMIN']);

        $this->createAuthenticatedClient('admin@eventflow.test')->request($method, '/api/events/9999999999', [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'body' => '{}',
        ]);

        $this->assertResponseStatusCodeSame(404);
    }

    public function testSimpleUserCannotCreateEvent(): void
    {
        $this->createUser('alice@eventflow.test');

        $this->createAuthenticatedClient('alice@eventflow.test')->request('POST', '/api/events', [
            'json' => ['title' => 'Pirate', 'location' => 'Nulle part', 'capacity' => 5, 'startsAt' => '2030-01-01T10:00:00+00:00'],
            'headers' => ['Content-Type' => 'application/ld+json'],
        ]);

        $this->assertResponseStatusCodeSame(403);
    }
}
