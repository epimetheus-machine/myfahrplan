<?php

namespace App\Entity;

use App\Repository\TalkWatchRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Whether a user watched a talk, at the venue and/or as a recording.
 *
 * Unlike marks, this is never shared: it is for the user alone.
 */
#[ORM\Entity(repositoryClass: TalkWatchRepository::class)]
#[ORM\UniqueConstraint(columns: ['user_id', 'talk_id'])]
class TalkWatch
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Talk $talk;

    /** When the user checked in at the venue. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $venueAt = null;

    /** When the user marked the recording as watched. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $recordingAt = null;

    public function __construct(User $user, Talk $talk)
    {
        $this->id = Uuid::v7();
        $this->user = $user;
        $this->talk = $talk;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getTalk(): Talk
    {
        return $this->talk;
    }

    public function getWatchedAt(WatchKind $kind): ?\DateTimeImmutable
    {
        return match ($kind) {
            WatchKind::Venue => $this->venueAt,
            WatchKind::Recording => $this->recordingAt,
        };
    }

    public function isWatched(WatchKind $kind): bool
    {
        return null !== $this->getWatchedAt($kind);
    }

    /**
     * Sets or clears one kind; setting it again keeps the first time.
     */
    public function setWatched(WatchKind $kind, bool $watched, \DateTimeImmutable $now): void
    {
        $value = $watched ? ($this->getWatchedAt($kind) ?? $now) : null;
        match ($kind) {
            WatchKind::Venue => $this->venueAt = $value,
            WatchKind::Recording => $this->recordingAt = $value,
        };
    }

    /**
     * Whether neither kind is set, so the record can go.
     */
    public function isEmpty(): bool
    {
        return null === $this->venueAt && null === $this->recordingAt;
    }
}
