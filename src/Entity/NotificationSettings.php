<?php

namespace App\Entity;

use App\Repository\NotificationSettingsRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Which notifications a user wants by e-mail and ntfy. Kept apart from User,
 * which is serialized into the session, because of the ntfy access token.
 *
 * Notifications are always shown in the app; other channels are opt-in.
 */
#[ORM\Entity(repositoryClass: NotificationSettingsRepository::class)]
class NotificationSettings
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'CASCADE')]
    private User $user;

    /** @var array<string, list<string>> notification type => NotificationType values, by channel */
    #[ORM\Column(type: Types::JSON)]
    private array $types = [];

    /** The ntfy topic URL, e.g. https://ntfy.sh/my-secret-topic. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $ntfyUrl = null;

    /** Access token for protected ntfy topics. Needed in plain text to send. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $ntfyToken = null;

    public function __construct(User $user)
    {
        $this->id = Uuid::v7();
        $this->user = $user;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    /**
     * @return list<NotificationType>
     */
    public function getTypes(NotificationChannel $channel): array
    {
        return array_values(array_filter(array_map(
            static fn (string $type): ?NotificationType => NotificationType::tryFrom($type),
            $this->types[$channel->value] ?? [],
        )));
    }

    /**
     * @param list<NotificationType> $types
     */
    public function setTypes(NotificationChannel $channel, array $types): void
    {
        $values = array_map(static fn (NotificationType $type): string => $type->value, $types);
        // Stored in a fixed order, so that equal settings compare equal.
        $this->types[$channel->value] = array_values(array_filter(
            array_map(static fn (NotificationType $type): string => $type->value, NotificationType::cases()),
            static fn (string $type): bool => \in_array($type, $values, true),
        ));
    }

    /**
     * Whether notifications of this type go to the channel. E-mail also needs
     * a confirmed address, ntfy a topic.
     */
    public function wants(NotificationChannel $channel, NotificationType $type): bool
    {
        if (NotificationChannel::Email === $channel && !$this->user->isEmailVerified()) {
            return false;
        }
        if (NotificationChannel::Ntfy === $channel && null === $this->ntfyUrl) {
            return false;
        }

        return \in_array($type, $this->getTypes($channel), true);
    }

    public function getNtfyUrl(): ?string
    {
        return $this->ntfyUrl;
    }

    public function getNtfyToken(): ?string
    {
        return $this->ntfyToken;
    }

    /**
     * Removing the URL also removes the token.
     */
    public function setNtfy(?string $url, ?string $token): void
    {
        $this->ntfyUrl = $url;
        $this->ntfyToken = null === $url ? null : $token;
    }
}
