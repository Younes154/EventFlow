<?php

namespace App\Tests;

use App\Entity\Registration;
use App\Payment\PaymentGateway;

final class FakePaymentGateway implements PaymentGateway
{
    public function getCheckoutUrl(Registration $registration): string
    {
        return 'https://paiement.test/'.$registration->getId();
    }

    public function closeCheckout(Registration $registration): bool
    {
        return 'cs_already_paid' !== $registration->getCheckoutSessionId();
    }
}
