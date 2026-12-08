<?php

namespace App\Entity;

use App\Repository\TalkTagRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A user's own label on a talk, always private.
 */
#[ORM\Entity(repositoryClass: TalkTagRepository::class)]
#[ORM\UniqueConstraint(columns: ['user_id', 'talk_id', 'label'])]
class TalkTag
{
    public const int MAX_LENGTH = 50;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Talk $talk;

    #[ORM\Column(length: self::MAX_LENGTH)]
    private string $label;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(User $user, Talk $talk, string $label, \DateTimeImmutable $createdAt)
    {
        $this->id = Uuid::v7();
        $this->user = $user;
        $this->talk = $talk;
        $this->label = self::normalize($label);
        $this->createdAt = $createdAt;
    }

    /**
     * Tags are trimmed, with inner white space collapsed; case is kept.
     */
    public static function normalize(string $label): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $label)), 0, self::MAX_LENGTH);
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

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLabel(): string
    {
        return $this->label;
    }
}
