<?php

namespace App\Entity;

use App\Repository\SpeakerMatchSuggestionRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A person who might be the same as an existing speaker identity, because the
 * names match. Never applied automatically: the admin accepts or rejects it.
 */
#[ORM\Entity(repositoryClass: SpeakerMatchSuggestionRepository::class)]
#[ORM\UniqueConstraint(columns: ['conference_person_id', 'speaker_identity_id'])]
class SpeakerMatchSuggestion
{
    public const string REASON_NAME = 'name';

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ConferencePerson $conferencePerson;

    /** The identity the person might belong to. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private SpeakerIdentity $speakerIdentity;

    #[ORM\Column(length: 20)]
    private string $reason;

    #[ORM\Column(length: 20, enumType: SuggestionStatus::class)]
    private SuggestionStatus $status = SuggestionStatus::Pending;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $decidedAt = null;

    public function __construct(ConferencePerson $conferencePerson, SpeakerIdentity $speakerIdentity, string $reason, \DateTimeImmutable $createdAt)
    {
        $this->id = Uuid::v7();
        $this->conferencePerson = $conferencePerson;
        $this->speakerIdentity = $speakerIdentity;
        $this->reason = $reason;
        $this->createdAt = $createdAt;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getConferencePerson(): ConferencePerson
    {
        return $this->conferencePerson;
    }

    public function getSpeakerIdentity(): SpeakerIdentity
    {
        return $this->speakerIdentity;
    }

    public function getReason(): string
    {
        return $this->reason;
    }

    public function getStatus(): SuggestionStatus
    {
        return $this->status;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function decide(SuggestionStatus $status, \DateTimeImmutable $now): void
    {
        $this->status = $status;
        $this->decidedAt = $now;
    }

    public function getDecidedAt(): ?\DateTimeImmutable
    {
        return $this->decidedAt;
    }
}
