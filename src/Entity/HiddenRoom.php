<?php

namespace App\Entity;

use App\Repository\HiddenRoomRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A room the user doesn't want to see in the schedule. Only the hidden ones
 * are stored, so rooms that an import adds later are shown.
 */
#[ORM\Entity(repositoryClass: HiddenRoomRepository::class)]
#[ORM\UniqueConstraint(columns: ['user_id', 'room_id'])]
class HiddenRoom
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Room $room;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(User $user, Room $room, \DateTimeImmutable $createdAt)
    {
        $this->id = Uuid::v7();
        $this->user = $user;
        $this->room = $room;
        $this->createdAt = $createdAt;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getRoom(): Room
    {
        return $this->room;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
