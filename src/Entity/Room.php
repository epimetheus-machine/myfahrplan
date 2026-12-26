<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['conference_id', 'name'])]
class Room
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Conference $conference;

    #[ORM\Column(length: 255)]
    private string $name;

    /** The room's guid from the schedule, if it has one. */
    #[ORM\Column(length: 36, nullable: true)]
    private ?string $guid = null;

    /** Order of the room in the schedule. */
    #[ORM\Column]
    private int $position = 0;

    /**
     * Set by an admin: one of the conference's main stages, which the
     * schedule can be narrowed to. Kept across imports, which match rooms
     * by name.
     */
    #[ORM\Column(options: ['default' => false])]
    private bool $mainStage = false;

    /** When an import first found the room. */
    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(Conference $conference, string $name, \DateTimeImmutable $createdAt)
    {
        $this->id = Uuid::v7();
        $this->conference = $conference;
        $this->name = $name;
        $this->createdAt = $createdAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getConference(): Conference
    {
        return $this->conference;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getGuid(): ?string
    {
        return $this->guid;
    }

    /**
     * The room's location on the conference's c3nav map, which knows rooms by
     * their guid; null without a map or guid.
     */
    public function getMapUrl(): ?string
    {
        $c3navUrl = $this->conference->getC3navUrl();

        return null !== $c3navUrl && null !== $this->guid ? \sprintf('%s/l/%s/', $c3navUrl, $this->guid) : null;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function isMainStage(): bool
    {
        return $this->mainStage;
    }

    public function setMainStage(bool $mainStage): void
    {
        $this->mainStage = $mainStage;
    }

    public function update(?string $guid, int $position): void
    {
        $this->guid = $guid ?? $this->guid;
        $this->position = $position;
    }
}
