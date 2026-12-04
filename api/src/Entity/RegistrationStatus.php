<?php

namespace App\Entity;

enum RegistrationStatus: string
{
    /** Ticket 2 : la place est réservée en attendant le paiement. */
    case PendingPayment = 'pending_payment';

    case Confirmed = 'confirmed';
}
