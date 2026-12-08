<?php

namespace App\Entity;

use App\Repository\TalkMarkRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: TalkMarkRepository::class)]
#[ORM\UniqueConstraint(columns: ['user_id', 'talk_id'])]
class TalkMark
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

    #[ORM\Column(length: 20, enumType: MarkLevel::class)]
    private MarkLevel $level;

    #[ORM\Column(length: 20, enumType: Visibility::class)]
    private Visibility $visibility = Visibility::Private;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct(User $user, Talk $talk, MarkLevel $level, \DateTimeImmutable $createdAt, Visibility $visibility = Visibility::Private)
    {
        $this->id = Uuid::v7();
        $this->user = $user;
        $this->talk = $talk;
        $this->level = $level;
        $this->visibility = $visibility;
        $this->createdAt = $createdAt;
        $this->updatedAt = $createdAt;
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

    public function getLevel(): MarkLevel
    {
        return $this->level;
    }

    public function setLevel(MarkLevel $level, \DateTimeImmutable $now): void
    {
        if ($level !== $this->level) {
            $this->level = $level;
            $this->updatedAt = $now;
        }
    }

    public function getVisibility(): Visibility
    {
        return $this->visibility;
    }

    public function setVisibility(Visibility $visibility, \DateTimeImmutable $now): void
    {
        if ($visibility !== $this->visibility) {
            $this->visibility = $visibility;
            $this->updatedAt = $now;
        }
    }

    public function isShared(): bool
    {
        return Visibility::Groups === $this->visibility;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
