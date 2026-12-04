<?php

namespace App\Tests\Ticket;

use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\User;
use App\Ticket\TicketQueue;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;

final class TicketQueueTest extends TestCase
{
    public function testTicketGoesToTheBackupQueueWhenRabbitMqIsDown(): void
    {
        $bus = new class implements MessageBusInterface {
            /** @var list<string> */
            public array $usedTransports = [];

            public function dispatch(object $message, array $stamps = []): Envelope
            {
                $envelope = Envelope::wrap($message, $stamps);
                $transports = $envelope->last(TransportNamesStamp::class)?->getTransportNames() ?? throw new TransportException('RabbitMQ en panne');
                array_push($this->usedTransports, ...$transports);

                return $envelope;
            }
        };
        $registration = new Registration(new User('alice@eventflow.test'), new Event());
        (new \ReflectionProperty($registration, 'id'))->setValue($registration, 7);

        (new TicketQueue($bus, new NullLogger()))->add($registration);

        $this->assertSame(['backup'], $bus->usedTransports);
    }
}
