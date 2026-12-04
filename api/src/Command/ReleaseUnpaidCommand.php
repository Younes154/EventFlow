<?php

namespace App\Command;

use App\Entity\Registration;
use App\Entity\RegistrationStatus;
use App\Payment\PaymentGateway;
use App\Repository\RegistrationRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;

/**
 * Libère les places réservées depuis plus de 30 minutes sans paiement. Lancée chaque minute par le worker.
 * 30 minutes : assez pour payer ou réessayer après une panne, sans bloquer longtemps un événement presque complet.
 */
#[AsCommand(name: 'app:release-unpaid', description: 'Libère les places en attente de paiement depuis plus de 30 minutes')]
#[AsPeriodicTask(frequency: 60)]
final class ReleaseUnpaidCommand
{
    public function __construct(
        private readonly RegistrationRepository $registrations,
        private readonly PaymentGateway $gateway,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function __invoke(OutputInterface $output): int
    {
        $released = 0;
        foreach ($this->registrations->findUnpaidIds(new \DateTimeImmutable('-30 minutes')) as $id) {
            $released += (int) $this->em->wrapInTransaction(fn (): bool => $this->release($id));
        }
        $output->writeln("$released place(s) libérée(s)");

        return Command::SUCCESS;
    }

    private function release(int $id): bool
    {
        // Relit l'inscription sous verrou : elle vient peut-être d'être payée ou annulée.
        $registration = $this->em->find(Registration::class, $id, LockMode::PESSIMISTIC_WRITE);
        if (RegistrationStatus::PendingPayment !== $registration?->getStatus()) {
            return false;
        }

        try {
            if (!$this->gateway->closeCheckout($registration)) {
                return false; // Payée à l'instant : le webhook va la confirmer.
            }
        } catch (ServiceUnavailableHttpException) {
            return false; // Stripe est en panne : nouvel essai dans une minute.
        }
        $this->em->remove($registration);

        return true;
    }
}
