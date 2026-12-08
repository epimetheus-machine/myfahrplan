<?php

namespace App\Entity;

use App\Repository\TalkCommentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: TalkCommentRepository::class)]
#[ORM\Index(columns: ['talk_id', 'created_at'])]
class TalkComment
{
    public const int MAX_LENGTH = 10000;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Talk $talk;

    #[ORM\Column(type: Types::TEXT)]
    private string $body;

    #[ORM\Column(length: 20, enumType: Visibility::class)]
    private Visibility $visibility = Visibility::Private;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** When the body was last changed; null if it never was. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $editedAt = null;

    public function __construct(User $user, Talk $talk, string $body, \DateTimeImmutable $createdAt, Visibility $visibility = Visibility::Private)
    {
        $this->visibility = $visibility;
        $this->id = Uuid::v7();
        $this->user = $user;
        $this->talk = $talk;
        $this->body = trim($body);
        $this->createdAt = $createdAt;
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

    public function getBody(): string
    {
        return $this->body;
    }

    public function setBody(string $body, \DateTimeImmutable $now): void
    {
        $body = trim($body);
        if ($body !== $this->body) {
            $this->body = $body;
            $this->editedAt = $now;
        }
    }

    public function getVisibility(): Visibility
    {
        return $this->visibility;
    }

    /** Changing who sees a comment does not mark it as edited. */
    public function setVisibility(Visibility $visibility): void
    {
        $this->visibility = $visibility;
    }

    public function isShared(): bool
    {
        return Visibility::Groups === $this->visibility;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getEditedAt(): ?\DateTimeImmutable
    {
        return $this->editedAt;
    }

    public function isEdited(): bool
    {
        return null !== $this->editedAt;
    }
}
