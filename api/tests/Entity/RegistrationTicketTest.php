<?php

namespace App\Tests\Entity;

use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\RegistrationStatus;
use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class RegistrationTicketTest extends TestCase
{
    public function testFreeRegistrationGetsItsOwnTicket(): void
    {
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $this->register(RegistrationStatus::Confirmed)->getTicketCode());
        $this->assertNotSame(
            $this->register(RegistrationStatus::Confirmed)->getTicketCode(),
            $this->register(RegistrationStatus::Confirmed)->getTicketCode(),
        );
    }

    public function testPaidRegistrationGetsOneTicketOnlyOncePaid(): void
    {
        $registration = $this->register(RegistrationStatus::PendingPayment);
        $this->assertNull($registration->getTicketCode());

        $code = $registration->setStatus(RegistrationStatus::Paid)->getTicketCode();
        $this->assertNotNull($code);
        $this->assertSame($code, $registration->setStatus(RegistrationStatus::Paid)->getTicketCode());
    }

    private function register(RegistrationStatus $status): Registration
    {
        return new Registration(new User('alice@eventflow.test'), new Event(), $status);
    }
}
