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

    /** The room's location on the conference's c3nav map, if found there by name. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $c3navSlug = null;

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

    public function getC3navSlug(): ?string
    {
        return $this->c3navSlug;
    }

    public function setC3navSlug(?string $c3navSlug): void
    {
        $this->c3navSlug = $c3navSlug;
    }

    /**
     * The room's location on the conference's c3nav map: the one found by name,
     * else by the room's guid, which maps know only some rooms by. Null without
     * a map, or without both.
     */
    public function getMapUrl(): ?string
    {
        $c3navUrl = $this->conference->getC3navUrl();
        $location = $this->c3navSlug ?? $this->guid;

        return null !== $c3navUrl && null !== $location ? \sprintf('%s/l/%s/', $c3navUrl, $location) : null;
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
