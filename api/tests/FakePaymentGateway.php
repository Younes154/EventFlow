<?php

namespace App\Tests;

use App\Entity\Registration;
use App\Payment\PaymentGateway;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

final class FakePaymentGateway implements PaymentGateway
{
    public function getCheckoutUrl(Registration $registration): string
    {
        return 'https://paiement.test/'.$registration->getId();
    }

    public function closeCheckout(Registration $registration): bool
    {
        if ('cs_stripe_down' === $registration->getCheckoutSessionId()) {
            throw new ServiceUnavailableHttpException(message: 'Paiement indisponible, réessayez plus tard.');
        }

        return 'cs_already_paid' !== $registration->getCheckoutSessionId();
    }
}
