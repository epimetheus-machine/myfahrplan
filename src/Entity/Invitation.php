<?php

namespace App\Entity;

use App\Repository\InvitationRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A single-use invitation link to register an account.
 *
 * Only the SHA-256 hash of the token is stored; the token itself is shown to
 * the admin once, when the invitation is created.
 */
#[ORM\Entity(repositoryClass: InvitationRepository::class)]
class Invitation
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 64, unique: true)]
    private string $tokenHash;

    /** Optional note for the admin, e.g. who the invitation is for. */
    #[ORM\Column(length: 200, nullable: true)]
    private ?string $note;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $createdBy;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $usedAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $usedBy = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $revokedAt = null;

    /** @var Collection<int, Group> the new user joins these groups */
    #[ORM\ManyToMany(targetEntity: Group::class)]
    #[ORM\JoinTable(name: 'invitation_group')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(onDelete: 'CASCADE')]
    private Collection $groups;

    /**
     * @param iterable<Group> $groups
     */
    public function __construct(string $tokenHash, ?User $createdBy, \DateTimeImmutable $createdAt, \DateTimeImmutable $expiresAt, ?string $note = null, iterable $groups = [])
    {
        $this->id = Uuid::v7();
        $unique = [];
        foreach ($groups as $group) {
            $unique[$group->getId()->toRfc4122()] = $group;
        }
        $this->groups = new ArrayCollection(array_values($unique));
        $this->tokenHash = $tokenHash;
        $this->createdBy = $createdBy;
        $this->createdAt = $createdAt;
        $this->expiresAt = $expiresAt;
        $note = null !== $note ? trim($note) : null;
        $this->note = '' === $note ? null : $note;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getUsedAt(): ?\DateTimeImmutable
    {
        return $this->usedAt;
    }

    public function getUsedBy(): ?User
    {
        return $this->usedBy;
    }

    /**
     * @return list<Group>
     */
    public function getGroups(): array
    {
        $groups = $this->groups->toArray();
        usort($groups, static fn (Group $a, Group $b): int => strcasecmp($a->getName(), $b->getName()));

        return $groups;
    }

    public function getRevokedAt(): ?\DateTimeImmutable
    {
        return $this->revokedAt;
    }

    public function getStatus(\DateTimeImmutable $now): InvitationStatus
    {
        return match (true) {
            null !== $this->usedAt => InvitationStatus::Used,
            null !== $this->revokedAt => InvitationStatus::Revoked,
            $this->expiresAt <= $now => InvitationStatus::Expired,
            default => InvitationStatus::Open,
        };
    }

    public function isUsable(\DateTimeImmutable $now): bool
    {
        return InvitationStatus::Open === $this->getStatus($now);
    }

    public function markUsed(User $user, \DateTimeImmutable $now): void
    {
        if (!$this->isUsable($now)) {
            throw new \LogicException('This invitation cannot be used.');
        }

        $this->usedBy = $user;
        $this->usedAt = $now;
    }

    public function revoke(\DateTimeImmutable $now): void
    {
        if (InvitationStatus::Open === $this->getStatus($now)) {
            $this->revokedAt = $now;
        }
    }
}
