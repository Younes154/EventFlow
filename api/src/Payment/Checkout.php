<?php

namespace App\Payment;

/** Réponse de l'API : où envoyer le navigateur pour payer. */
final readonly class Checkout
{
    public function __construct(public string $url)
    {
    }
}
