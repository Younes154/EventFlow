<?php

namespace App\Tests\Payment;

use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\User;
use App\Payment\StripePaymentGateway;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

final class StripePaymentGatewayTest extends TestCase
{
    /** Clé vide : la bibliothèque Stripe échoue sans appeler le réseau, comme une panne. */
    public function testStripeFailureGivesAnUnderstandableError(): void
    {
        $gateway = new StripePaymentGateway('', 'http://localhost:4200', new NullLogger());

        $this->expectException(ServiceUnavailableHttpException::class);
        $this->expectExceptionMessage('réessayez');
        $gateway->getCheckoutUrl(new Registration(new User('alice@eventflow.test'), new Event()));
    }
}
