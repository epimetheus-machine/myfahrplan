<?php

namespace App\Entity;

use App\Repository\ConferencePersonRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A speaker (or other person) as imported from one conference's schedule.
 *
 * Person IDs are only meaningful within one schedule, so a person who speaks
 * at several conferences has one ConferencePerson per conference.
 */
#[ORM\Entity(repositoryClass: ConferencePersonRepository::class)]
#[ORM\UniqueConstraint(columns: ['conference_id', 'source_key'])]
#[ORM\Index(columns: ['guid'])]
#[ORM\Index(columns: ['source_id'])]
class ConferencePerson
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Conference $conference;

    /** Identifies the person within the schedule: "guid:…", "id:…" or "name:…". */
    #[ORM\Column(length: 255)]
    private string $sourceKey;

    #[ORM\Column(length: 36, nullable: true)]
    private ?string $guid = null;

    #[ORM\Column(length: 50, nullable: true)]
    private ?string $sourceId = null;

    #[ORM\Column(length: 255)]
    private string $name;

    /** The person across conferences; null until linked after the import. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?SpeakerIdentity $speakerIdentity = null;

    public function __construct(Conference $conference, string $sourceKey, string $name)
    {
        $this->id = Uuid::v7();
        $this->conference = $conference;
        $this->sourceKey = $sourceKey;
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

    public function getSourceKey(): string
    {
        return $this->sourceKey;
    }

    public function getGuid(): ?string
    {
        return $this->guid;
    }

    public function getSourceId(): ?string
    {
        return $this->sourceId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getSpeakerIdentity(): ?SpeakerIdentity
    {
        return $this->speakerIdentity;
    }

    public function setSpeakerIdentity(?SpeakerIdentity $speakerIdentity): void
    {
        $this->speakerIdentity = $speakerIdentity;
    }

    public function update(string $name, ?string $guid, ?string $sourceId): void
    {
        $this->name = $name;
        $this->guid = $guid ?? $this->guid;
        $this->sourceId = $sourceId ?? $this->sourceId;
    }
}
