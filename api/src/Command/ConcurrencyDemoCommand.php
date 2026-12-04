<?php

namespace App\Command;

use App\Entity\Event;
use App\Entity\User;
use App\Repository\RegistrationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Démonstration du ticket 1 : 20 utilisateurs s'inscrivent en même temps à un événement de 3 places.
 * Les utilisateurs de démo et leurs inscriptions sont supprimés à la fin.
 */
#[AsCommand(name: 'app:demo:concurrency', description: "Lance 20 inscriptions simultanées sur l'atelier de 3 places")]
final class ConcurrencyDemoCommand
{
    private const USERS = 20;
    private const EVENT = 'Atelier réparation vélo';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RegistrationRepository $registrations,
        private readonly JWTTokenManagerInterface $jwt,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $event = $this->em->getRepository(Event::class)->findOneBy(['title' => self::EVENT]);
        if (null === $event) {
            $io->error('Événement « '.self::EVENT.' » introuvable : lancez app:seed sur une base vide.');

            return Command::FAILURE;
        }

        $this->deleteDemoUsers();
        $before = $this->registrations->count(['event' => $event]);
        $free = max(0, $event->getCapacity() - $before);
        $io->writeln(\sprintf('%s : %d place(s) libre(s), %d demandes en même temps...', self::EVENT, $free, self::USERS));

        try {
            $statuses = $this->registerAllAtOnce($event, $this->createDemoTokens());
            $registered = $this->registrations->count(['event' => $event]) - $before;
        } finally {
            $this->deleteDemoUsers();
        }

        $io->table(['Réponse de l\'API', 'Nombre'], [
            ['201 : inscrit', $statuses[201] ?? 0],
            ['409 : refusé', $statuses[409] ?? 0],
            ['Autre (erreur)', self::USERS - ($statuses[201] ?? 0) - ($statuses[409] ?? 0)],
        ]);

        $expected = min($free, self::USERS);
        if ($registered !== $expected) {
            $io->error("$registered inscrits en base au lieu de $expected.");

            return Command::FAILURE;
        }
        $io->success("$registered inscrits en base pour $free place(s) : la jauge est respectée.");

        return Command::SUCCESS;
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

    /** Leurs inscriptions partent avec eux (ON DELETE CASCADE). */
    private function deleteDemoUsers(): void
    {
        $this->em->createQuery('DELETE '.User::class." u WHERE u.email LIKE 'demo-concurrency-%'")->execute();
    }
}
