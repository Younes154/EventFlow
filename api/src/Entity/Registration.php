<?php

namespace App\Entity;

use App\Repository\RegistrationRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Place réservée par un utilisateur pour un événement.
 * Annuler une inscription supprime la ligne : la place est libérée et l'utilisateur peut se réinscrire.
 */
#[ORM\Entity(repositoryClass: RegistrationRepository::class)]
// Garantit en base qu'un utilisateur n'est inscrit qu'une fois, même si deux requêtes arrivent en même temps.
#[ORM\UniqueConstraint(name: 'registration_user_event_unique', columns: ['user_id', 'event_id'])]
class Registration
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Event $event;

    #[ORM\Column(length: 20, enumType: RegistrationStatus::class)]
    private RegistrationStatus $status;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(User $user, Event $event, RegistrationStatus $status = RegistrationStatus::Confirmed)
    {
        $this->user = $user;
        $this->event = $event;
        $this->status = $status;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getEvent(): Event
    {
        return $this->event;
    }

    public function getStatus(): RegistrationStatus
    {
        return $this->status;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
