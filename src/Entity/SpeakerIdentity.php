<?php

namespace App\Entity;

use App\Repository\SpeakerIdentityRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

use function Symfony\Component\String\u;

/**
 * A speaker across conferences. Each imported ConferencePerson links to one
 * identity; identities are only merged automatically on reliable IDs.
 */
#[ORM\Entity(repositoryClass: SpeakerIdentityRepository::class)]
#[ORM\Index(columns: ['normalized_name'])]
class SpeakerIdentity
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 255)]
    private string $name;

    /** For name matches and search, see normalizeName(). */
    #[ORM\Column(length: 255)]
    private string $normalizedName;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(string $name, \DateTimeImmutable $createdAt)
    {
        $this->id = Uuid::v7();
        $this->setName($name);
        $this->createdAt = $createdAt;
    }

    /**
     * Lowercase ASCII with single spaces, so "Jöhn  Doe" matches "john doe".
     */
    public static function normalizeName(string $name): string
    {
        return u($name)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->trim()->toString();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
        $this->normalizedName = self::normalizeName($name);
    }

    public function getNormalizedName(): string
    {
        return $this->normalizedName;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
