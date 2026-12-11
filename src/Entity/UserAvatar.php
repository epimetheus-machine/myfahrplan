<?php

namespace App\Entity;

use App\Repository\UserAvatarRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * The avatar image of a user: a small WebP, re-encoded on upload.
 *
 * Kept apart from User so that loading a user never loads the image.
 */
#[ORM\Entity(repositoryClass: UserAvatarRepository::class)]
class UserAvatar
{
    #[ORM\Id]
    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    /** @var string|resource */
    #[ORM\Column(type: Types::BLOB)]
    private mixed $image;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct(User $user, string $image, \DateTimeImmutable $now)
    {
        $this->user = $user;
        $this->image = $image;
        $this->updatedAt = $now;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getImage(): string
    {
        $image = $this->image;
        if (!\is_string($image)) {
            // Doctrine reads BLOB columns as streams.
            rewind($image);
            $image = (string) stream_get_contents($image);
            $this->image = $image;
        }

        return $image;
    }

    public function setImage(string $image, \DateTimeImmutable $now): void
    {
        $this->image = $image;
        $this->updatedAt = $now;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
