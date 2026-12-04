<?php

namespace App\Entity;

enum RegistrationStatus: string
{
    /** La place est réservée en attendant le paiement. */
    case PendingPayment = 'pending_payment';

    /** Événement gratuit. */
    case Confirmed = 'confirmed';

    /** Paiement confirmé par le webhook Stripe. */
    case Paid = 'paid';
}
