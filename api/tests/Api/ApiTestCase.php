<?php

namespace App\Tests\Api;

use ApiPlatform\Test\ApiTestCase as BaseApiTestCase;
use ApiPlatform\Test\Client;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Component\Messenger\Envelope;

/**
 * Base commune des tests d'API : base SQLite remise à zéro avant chaque test
 * + helper pour obtenir un client authentifié par JWT.
 */
abstract class ApiTestCase extends BaseApiTestCase
{
    protected EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);

        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $schemaTool = new SchemaTool($this->em);
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);

        // Les essais de connexion ratés sont comptés dans un cache qui survit aux tests.
        self::getContainer()->get('cache.rate_limiter')->clear();
    }

    protected function createUser(string $email, string $password = 'password', array $roles = []): User
    {
        $user = (new User($email))->setRoles($roles);
        $hasher = self::getContainer()->get('security.user_password_hasher');
        $user->setPassword($hasher->hashPassword($user, $password));
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    /** @return list<object> messages déposés dans la file « async » par la dernière requête */
    protected function getQueuedMessages(): array
    {
        return array_map(
            static fn (Envelope $envelope): object => $envelope->getMessage(),
            self::getContainer()->get('messenger.transport.async')->getSent(),
        );
    }

    /** Se connecte via la vraie route /api/login et renvoie un client qui envoie le JWT. */
    protected function createAuthenticatedClient(string $email, string $password = 'password'): Client
    {
        $client = static::createClient();
        $response = $client->request('POST', '/api/login', ['json' => ['email' => $email, 'password' => $password]]);
        $token = $response->toArray()['token'];

        $client->setDefaultOptions(['auth_bearer' => $token]);

        return $client;
    }
}
