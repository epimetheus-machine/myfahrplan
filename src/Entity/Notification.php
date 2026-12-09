<?php

namespace App\Entity;

use App\Repository\NotificationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Something a user should know about. Stored notifications are the in-app
 * channel; the payload holds everything needed to show them, so they stay
 * readable when the things they refer to change.
 */
#[ORM\Entity(repositoryClass: NotificationRepository::class)]
#[ORM\Index(columns: ['user_id', 'created_at'])]
#[ORM\Index(columns: ['user_id', 'subject'])]
class Notification
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(length: 30, enumType: NotificationType::class)]
    private NotificationType $type;

    /**
     * What the notification is about, e.g. "talk:<id>": used to combine or
     * deduplicate notifications.
     */
    #[ORM\Column(length: 120, nullable: true)]
    private ?string $subject;

    /** @var array<string, mixed> */
    #[ORM\Column(type: Types::JSON)]
    private array $payload;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $readAt = null;

    /** When it was handed to the other channels (e-mail, ntfy); null while pending. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $deliveredAt = null;

    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(User $user, NotificationType $type, array $payload, ?string $subject, \DateTimeImmutable $createdAt)
    {
        $this->id = Uuid::v7();
        $this->user = $user;
        $this->type = $type;
        $this->payload = $payload;
        $this->subject = $subject;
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

    public function getType(): NotificationType
    {
        return $this->type;
    }

    public function getSubject(): ?string
    {
        return $this->subject;
    }

    /**
     * @return array<string, mixed>
     */
    public function getPayload(): array
    {
        return $this->payload;
    }

    /**
     * Replaces the payload of an unread notification, which then counts as new.
     *
     * @param array<string, mixed> $payload
     */
    public function replacePayload(array $payload, \DateTimeImmutable $now): void
    {
        $this->payload = $payload;
        $this->createdAt = $now;
        // The changed notification is delivered again.
        $this->deliveredAt = null;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getReadAt(): ?\DateTimeImmutable
    {
        return $this->readAt;
    }

    public function isRead(): bool
    {
        return null !== $this->readAt;
    }

    public function getDeliveredAt(): ?\DateTimeImmutable
    {
        return $this->deliveredAt;
    }

    public function markDelivered(\DateTimeImmutable $now): void
    {
        $this->deliveredAt = $now;
    }
}
