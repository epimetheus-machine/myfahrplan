<?php

namespace App\Entity;

use App\Repository\ScheduleSeenRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * When a user last reviewed the new talks of a conference: talks added
 * after it are new to them. Set on the first visit to the schedule, so the
 * talks there before are not.
 */
#[ORM\Entity(repositoryClass: ScheduleSeenRepository::class)]
#[ORM\UniqueConstraint(columns: ['user_id', 'conference_id'])]
class ScheduleSeen
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Conference $conference;

    #[ORM\Column]
    private \DateTimeImmutable $seenAt;

    public function __construct(User $user, Conference $conference, \DateTimeImmutable $seenAt)
    {
        $this->id = Uuid::v7();
        $this->user = $user;
        $this->conference = $conference;
        $this->seenAt = $seenAt;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getConference(): Conference
    {
        return $this->conference;
    }

    public function getSeenAt(): \DateTimeImmutable
    {
        return $this->seenAt;
    }

    public function setSeenAt(\DateTimeImmutable $seenAt): void
    {
        $this->seenAt = $seenAt;
    }
}
