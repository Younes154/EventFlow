<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Événements Stripe déjà traités : Stripe peut envoyer plusieurs fois le même. */
#[ORM\Entity]
class ProcessedStripeEvent
{
    #[ORM\Id]
    #[ORM\Column]
    private string $id;

    public function __construct(string $id)
    {
        $this->id = $id;
    }

    public function getId(): string
    {
        return $this->id;
    }
}
