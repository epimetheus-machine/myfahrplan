<?php

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'app_user')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    public const string ROLE_USER = 'ROLE_USER';
    public const string ROLE_ADMIN = 'ROLE_ADMIN';

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 180, unique: true)]
    private string $email;

    #[ORM\Column(length: 100)]
    private string $displayName;

    /** The hashed password. */
    #[ORM\Column]
    private string $password = '';

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $roles = [];

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastLoginAt = null;

    /** Who sees new marks and comments by default. */
    #[ORM\Column(length: 20, enumType: Visibility::class, options: ['default' => 'private'])]
    private Visibility $defaultVisibility = Visibility::Private;

    /** When the user confirmed that the e-mail address is theirs; null while unconfirmed. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $emailVerifiedAt = null;

    /** SHA-256 of the secret token in the calendar feed URL; null while the feed is off. */
    #[ORM\Column(length: 64, unique: true, nullable: true)]
    private ?string $calendarTokenHash = null;

    /** Changes with the avatar image, for its URL; null without one (see UserAvatar). */
    #[ORM\Column(length: 16, nullable: true)]
    private ?string $avatarVersion = null;

    public function __construct(string $email, string $displayName, \DateTimeImmutable $createdAt)
    {
        $this->id = Uuid::v7();
        $this->setEmail($email);
        $this->setDisplayName($displayName);
        $this->createdAt = $createdAt;
    }

    /**
     * Normalizes an email address the way it is stored, for lookups.
     */
    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): void
    {
        $this->email = self::normalizeEmail($email);
    }

    public function isEmailVerified(): bool
    {
        return null !== $this->emailVerifiedAt;
    }

    public function getEmailVerifiedAt(): ?\DateTimeImmutable
    {
        return $this->emailVerifiedAt;
    }

    public function markEmailVerified(\DateTimeImmutable $now): void
    {
        $this->emailVerifiedAt ??= $now;
    }

    public function getDisplayName(): string
    {
        return $this->displayName;
    }

    public function setDisplayName(string $displayName): void
    {
        $this->displayName = trim($displayName);
    }

    public function getUserIdentifier(): string
    {
        if ('' === $this->email) {
            throw new \LogicException('A user must have an email address.');
        }

        return $this->email;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $hashedPassword): void
    {
        $this->password = $hashedPassword;
    }

    /**
     * @return list<string>
     */
    public function getRoles(): array
    {
        return array_values(array_unique([...$this->roles, self::ROLE_USER]));
    }

    public function isAdmin(): bool
    {
        return \in_array(self::ROLE_ADMIN, $this->roles, true);
    }

    public function setAdmin(bool $admin): void
    {
        $roles = array_values(array_diff($this->roles, [self::ROLE_ADMIN]));
        if ($admin) {
            $roles[] = self::ROLE_ADMIN;
        }
        $this->roles = $roles;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLastLoginAt(): ?\DateTimeImmutable
    {
        return $this->lastLoginAt;
    }

    public function setLastLoginAt(\DateTimeImmutable $lastLoginAt): void
    {
        $this->lastLoginAt = $lastLoginAt;
    }

    public function getDefaultVisibility(): Visibility
    {
        return $this->defaultVisibility;
    }

    public function setDefaultVisibility(Visibility $defaultVisibility): void
    {
        $this->defaultVisibility = $defaultVisibility;
    }

    public function hasCalendarFeed(): bool
    {
        return null !== $this->calendarTokenHash;
    }

    public function setCalendarTokenHash(?string $calendarTokenHash): void
    {
        $this->calendarTokenHash = $calendarTokenHash;
    }

    public function getAvatarVersion(): ?string
    {
        return $this->avatarVersion;
    }

    public function hasAvatar(): bool
    {
        return null !== $this->avatarVersion;
    }

    public function setAvatarVersion(?string $avatarVersion): void
    {
        $this->avatarVersion = $avatarVersion;
    }

    /**
     * Only the hash of the password is serialized into the session.
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        $data = (array) $this;
        $data["\0".self::class."\0password"] = hash('crc32c', $this->password);

        return $data;
    }
}
