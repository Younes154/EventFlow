<?php

namespace App\Command;

use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\User;
use App\Repository\RegistrationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Démonstration du ticket 1 : 20 utilisateurs s'inscrivent en même temps à un événement de 3 places.
 * L'événement, les utilisateurs et leurs inscriptions sont temporaires et supprimés à la fin.
 */
#[AsCommand(name: 'app:demo:concurrency', description: 'Lance 20 inscriptions simultanées sur un événement de 3 places')]
final class ConcurrencyDemoCommand
{
    private const USERS = 20;
    private const PLACES = 3;
    private const EVENT = 'Démo de concurrence (temporaire)';
    private const LOCATION = 'Nulle part';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RegistrationRepository $registrations,
        private readonly JWTTokenManagerInterface $jwt,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->writeln(\sprintf('%d demandes en même temps pour %d places...', self::USERS, self::PLACES));

        $this->deleteDemoData();
        try {
            $event = $this->createEvent();
            $statuses = $this->registerAllAtOnce($event, $this->createDemoTokens());
            $registered = $this->registrations->count(['event' => $event]);
        } finally {
            $this->deleteDemoData();
        }

        $io->table(['Réponse de l\'API', 'Nombre'], [
            ['201 : inscrit', $statuses[201] ?? 0],
            ['409 : refusé', $statuses[409] ?? 0],
            ['Autre (erreur)', self::USERS - ($statuses[201] ?? 0) - ($statuses[409] ?? 0)],
        ]);

        if (self::PLACES !== $registered) {
            $io->error("$registered inscrits en base au lieu de ".self::PLACES.'.');

            return Command::FAILURE;
        }
        $io->success("$registered inscrits en base pour ".self::PLACES.' places : la jauge est respectée.');

        return Command::SUCCESS;
    }

    private function createEvent(): Event
    {
        $event = (new Event())
            ->setTitle(self::EVENT)
            ->setLocation(self::LOCATION)
            ->setCapacity(self::PLACES)
            ->setStartsAt(new \DateTimeImmutable('+1 day'));
        $this->em->persist($event);
        $this->em->flush();

        return $event;
    }

    /** @return list<string> */
    private function createDemoTokens(): array
    {
        $users = [];
        for ($i = 1; $i <= self::USERS; ++$i) {
            $this->em->persist($users[] = new User("demo-concurrency-$i@eventflow.test"));
        }
        $this->em->flush();

        return array_map($this->jwt->create(...), $users);
    }

    /**
     * @param list<string> $tokens
     *
     * @return array<int, int> nombre de réponses par code HTTP
     */
    private function registerAllAtOnce(Event $event, array $tokens): array
    {
        $multi = curl_multi_init();
        $requests = [];
        foreach ($tokens as $token) {
            $requests[] = $request = curl_init("http://localhost:8000/api/events/{$event->getId()}/registrations");
            curl_setopt_array($request, [
                \CURLOPT_POST => true,
                \CURLOPT_POSTFIELDS => '',
                \CURLOPT_HTTPHEADER => ["Authorization: Bearer $token"],
                \CURLOPT_RETURNTRANSFER => true,
                \CURLOPT_TIMEOUT => 60,
            ]);
            curl_multi_add_handle($multi, $request);
        }

        do {
            curl_multi_exec($multi, $running);
            curl_multi_select($multi);
        } while ($running > 0);

        return array_count_values(array_map(static fn ($request) => curl_getinfo($request, \CURLINFO_RESPONSE_CODE), $requests));
    }

    /** Ne supprime que les données de la démo, y compris les restes d'une démo interrompue. */
    public function deleteDemoData(): void
    {
        // Les inscriptions des utilisateurs de démo partent avec eux (ON DELETE CASCADE).
        $this->em->createQuery('DELETE '.User::class." u WHERE u.email LIKE 'demo-concurrency-%'")->execute();
        // Un vrai événement peut porter le même titre : celui de la démo a aussi son lieu, et aucun autre inscrit.
        $this->em->createQuery('DELETE '.Event::class.' e WHERE e.title = :title AND e.location = :location'
            .' AND NOT EXISTS (SELECT r.id FROM '.Registration::class.' r WHERE r.event = e)')
            ->execute(['title' => self::EVENT, 'location' => self::LOCATION]);
    }
}
