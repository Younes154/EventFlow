<?php

namespace App\Message;

/** Demande au worker de créer et d'envoyer le billet. Ne contient que l'id : le worker relit des données à jour. */
final readonly class GenerateTicket
{
    public function __construct(public int $registrationId)
    {
    }
}
