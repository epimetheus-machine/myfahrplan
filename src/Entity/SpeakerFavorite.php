<?php

namespace App\Entity;

use App\Repository\SpeakerFavoriteRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A user follows a speaker across conferences. Favorites are always private.
 */
#[ORM\Entity(repositoryClass: SpeakerFavoriteRepository::class)]
#[ORM\UniqueConstraint(columns: ['user_id', 'speaker_identity_id'])]
class SpeakerFavorite
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private SpeakerIdentity $speakerIdentity;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(User $user, SpeakerIdentity $speakerIdentity, \DateTimeImmutable $createdAt)
    {
        $this->id = Uuid::v7();
        $this->user = $user;
        $this->speakerIdentity = $speakerIdentity;
        $this->createdAt = $createdAt;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getSpeakerIdentity(): SpeakerIdentity
    {
        return $this->speakerIdentity;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function moveTo(SpeakerIdentity $speakerIdentity): void
    {
        $this->speakerIdentity = $speakerIdentity;
    }
}
