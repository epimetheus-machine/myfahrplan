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

    public function __construct(Conference $conference, string $name)
    {
        $this->id = Uuid::v7();
        $this->conference = $conference;
        $this->name = $name;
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

    public function getPosition(): int
    {
        return $this->position;
    }

    public function update(?string $guid, int $position): void
    {
        $this->guid = $guid ?? $this->guid;
        $this->position = $position;
    }
}
