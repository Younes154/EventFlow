<?php

namespace App\Payment;

use App\Entity\Registration;

/** Isole le prestataire de paiement : les tests utilisent un faux, sans appeler Stripe. */
interface PaymentGateway
{
    /** Adresse de la page où l'utilisateur paie son inscription. */
    public function getCheckoutUrl(Registration $registration): string;

    /** Ferme la page de paiement. Renvoie false s'il est trop tard : l'utilisateur a déjà payé. */
    public function closeCheckout(Registration $registration): bool;
}
