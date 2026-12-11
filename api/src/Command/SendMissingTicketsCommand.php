<?php

namespace App\Command;

use App\Message\GenerateTicket;
use App\MessageHandler\GenerateTicketHandler;
use App\Repository\RegistrationRepository;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;

/**
 * Filet de sécurité : envoie les billets qui ne sont jamais partis (message perdu pendant une longue panne
 * de la base, ou supprimé après trop de reprises). Lancée toutes les 5 minutes par le scheduler.
 */
#[AsCommand(name: 'app:send-missing-tickets', description: 'Envoie les billets confirmés ou payés qui ne sont jamais partis')]
#[AsPeriodicTask(frequency: 300)]
final class SendMissingTicketsCommand
{
    public function __construct(
        private readonly RegistrationRepository $registrations,
        private readonly GenerateTicketHandler $handler,
        private readonly ManagerRegistry $doctrine,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(OutputInterface $output): int
    {
        $sent = $failed = 0;
        // 5 minutes : laisse au worker le temps de faire son travail.
        foreach ($this->registrations->findMissingTicketIds(new \DateTimeImmutable('-5 minutes')) as $id) {
            try {
                // Envoyé ici et non remis en file : pendant une panne du mail, les messages s'empileraient.
                // Le handler verrouille l'inscription : le billet ne peut pas partir deux fois.
                ($this->handler)(new GenerateTicket($id));
                ++$sent;
            } catch (\Throwable $e) {
                ++$failed;
                $this->logger->error('Billet non envoyé, nouvel essai dans 5 minutes.', ['registration' => $id, 'exception' => $e]);
                $this->doctrine->resetManager(); // L'échec a fermé l'EntityManager.
            }
        }
        $output->writeln("$sent billet(s) rattrapé(s), $failed échec(s)");

        return Command::SUCCESS;
    }
}
