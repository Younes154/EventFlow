<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\Repository\EventRepository;
use App\State\DeleteEventProcessor;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Seule entité métier du starter.
 * Inscriptions, paiements, billets : tout le reste est à construire (voir docs/tickets).
 */
#[ORM\Entity(repositoryClass: EventRepository::class)]
#[ApiResource(
    operations: [
        new GetCollection(security: "is_granted('ROLE_USER')"),
        new Get(security: "is_granted('ROLE_USER')"),
        new Post(security: "is_granted('ROLE_ADMIN')"),
        new Patch(security: "is_granted('ROLE_ADMIN')"),
        new Delete(security: "is_granted('ROLE_ADMIN')", processor: DeleteEventProcessor::class),
    ],
    order: ['startsAt' => 'ASC'],
)]
class Event
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private string $title = '';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column]
    #[Assert\NotNull]
    private ?\DateTimeImmutable $startsAt = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private string $location = '';

    /** Nombre maximum de participants (la « jauge »). */
    #[ORM\Column]
    #[Assert\Positive]
    private int $capacity = 50;

    /** Prix en centimes, 0 pour un événement gratuit. Stripe accepte de 0,50 € à 999 999,99 €. */
    #[ORM\Column(options: ['default' => 0])]
    #[Assert\AtLeastOneOf(
        constraints: [new Assert\EqualTo(0), new Assert\GreaterThanOrEqual(50)],
        message: 'Le prix doit être de 0 (gratuit) ou d\'au moins 50 centimes.',
        includeInternalMessages: false,
    )]
    #[Assert\LessThanOrEqual(99_999_999)]
    private int $price = 0;

    /**
     * EXTRA_LAZY : count() lance un COUNT en SQL au lieu de charger toutes les inscriptions.
     *
     * @var Collection<int, Registration>
     */
    #[ORM\OneToMany(targetEntity: Registration::class, mappedBy: 'event', fetch: 'EXTRA_LAZY')]
    private Collection $registrations;

    public function __construct()
    {
        $this->registrations = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getStartsAt(): ?\DateTimeImmutable
    {
        return $this->startsAt;
    }

    public function setStartsAt(\DateTimeImmutable $startsAt): static
    {
        // La base ne garde pas le fuseau horaire : on enregistre toujours en UTC.
        $this->startsAt = $startsAt->setTimezone(new \DateTimeZone('UTC'));

        return $this;
    }

    public function getLocation(): string
    {
        return $this->location;
    }

    public function setLocation(string $location): static
    {
        $this->location = $location;

        return $this;
    }

    public function getCapacity(): int
    {
        return $this->capacity;
    }

    public function setCapacity(int $capacity): static
    {
        $this->capacity = $capacity;

        return $this;
    }

    public function getPrice(): int
    {
        return $this->price;
    }

    public function setPrice(int $price): static
    {
        $this->price = $price;

        return $this;
    }

    #[Assert\Callback]
    public function validateCapacity(ExecutionContextInterface $context): void
    {
        if ($this->capacity < $this->registrations->count()) {
            $context->buildViolation("La capacité ne peut pas être inférieure au nombre d'inscrits.")
                ->atPath('capacity')
                ->addViolation();
        }
    }

    /** Calculé à chaque lecture : toujours juste, au prix d'une requête COUNT par événement affiché. */
    public function getRemainingPlaces(): int
    {
        return max(0, $this->capacity - $this->registrations->count());
    }
}
