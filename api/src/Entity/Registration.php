<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use App\Payment\Checkout;
use App\Repository\RegistrationRepository;
use App\State\CancelProcessor;
use App\State\CheckoutProcessor;
use App\State\RegisterProcessor;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Place réservée par un utilisateur pour un événement.
 * Annuler une inscription supprime la ligne : la place est libérée et l'utilisateur peut se réinscrire.
 */
#[ORM\Entity(repositoryClass: RegistrationRepository::class)]
// Garantit en base qu'un utilisateur n'est inscrit qu'une fois, même si deux requêtes arrivent en même temps.
#[ORM\UniqueConstraint(name: 'registration_user_event_unique', columns: ['user_id', 'event_id'])]
#[ApiResource(
    operations: [
        // Chacun ne voit et n'annule que ses inscriptions : voir OwnRegistrationsExtension.
        new GetCollection(security: "is_granted('ROLE_USER')", paginationEnabled: false),
        new Get(security: "is_granted('ROLE_USER')", requirements: ['id' => '[0-9]{1,9}']),
        new Delete(security: "is_granted('ROLE_USER')", requirements: ['id' => '[0-9]{1,9}'], processor: CancelProcessor::class),
        // Aucun contenu à envoyer : l'événement vient de l'URL et l'utilisateur du JWT.
        new Post(
            uriTemplate: '/events/{eventId}/registrations',
            uriVariables: ['eventId'],
            requirements: ['eventId' => '[0-9]{1,9}'],
            security: "is_granted('ROLE_USER')",
            input: false,
            read: false,
            deserialize: false,
            processor: RegisterProcessor::class,
        ),
        new Post(
            uriTemplate: '/registrations/{id}/checkout',
            requirements: ['id' => '[0-9]{1,9}'],
            security: "is_granted('ROLE_USER')",
            input: false,
            output: Checkout::class,
            read: true,
            deserialize: false,
            normalizationContext: [],
            processor: CheckoutProcessor::class,
        ),
    ],
    normalizationContext: ['groups' => ['registration:read']],
)]
class Registration
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['registration:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne(inversedBy: 'registrations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Groups(['registration:read'])]
    private Event $event;

    #[ORM\Column(length: 20, enumType: RegistrationStatus::class)]
    #[Groups(['registration:read'])]
    private RegistrationStatus $status;

    #[ORM\Column]
    #[Groups(['registration:read'])]
    private \DateTimeImmutable $createdAt;

    /** Page de paiement Stripe ouverte pour cette inscription. */
    #[ORM\Column(unique: true, nullable: true)]
    private ?string $checkoutSessionId = null;

    /** Identifiant du billet, contenu dans le QR code. Null tant que l'inscription n'est pas confirmée. */
    #[ORM\Column(length: 32, unique: true, nullable: true)]
    private ?string $ticketCode = null;

    /** Date d'envoi du billet par mail. Null tant qu'il n'est pas parti. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $ticketSentAt = null;

    public function __construct(User $user, Event $event, RegistrationStatus $status = RegistrationStatus::Confirmed)
    {
        $this->user = $user;
        $this->event = $event;
        $this->setStatus($status);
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

    public function setStatus(RegistrationStatus $status): static
    {
        $this->status = $status;
        if (RegistrationStatus::PendingPayment !== $status) {
            // 128 bits aléatoires : impossible à deviner. Un billet déjà créé ne change jamais.
            $this->ticketCode ??= bin2hex(random_bytes(16));
        }

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getCheckoutSessionId(): ?string
    {
        return $this->checkoutSessionId;
    }

    public function setCheckoutSessionId(?string $checkoutSessionId): static
    {
        $this->checkoutSessionId = $checkoutSessionId;

        return $this;
    }

    public function getTicketCode(): ?string
    {
        return $this->ticketCode;
    }

    public function isTicketSent(): bool
    {
        return null !== $this->ticketSentAt;
    }

    public function markTicketAsSent(): void
    {
        $this->ticketSentAt = new \DateTimeImmutable();
    }
}
