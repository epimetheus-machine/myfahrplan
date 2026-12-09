<?php

namespace App\Entity;

use App\Repository\GroupRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A group of users who see each other's shared marks and comments, at the
 * conferences the group is for. Groups are managed by the admin and exist only
 * on this instance.
 */
#[ORM\Entity(repositoryClass: GroupRepository::class)]
#[ORM\Table(name: 'user_group')]
#[UniqueEntity(fields: ['name'], message: 'group.name_taken')]
class Group
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 100, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private string $name;

    #[ORM\Column(length: 500, nullable: true)]
    #[Assert\Length(max: 500)]
    private ?string $description = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /**
     * The conferences the members plan together. Shared marks and comments
     * are only visible to the other members at these conferences.
     *
     * @var Collection<int, Conference>
     */
    #[ORM\ManyToMany(targetEntity: Conference::class)]
    #[ORM\JoinTable(name: 'user_group_conference')]
    #[ORM\JoinColumn(name: 'group_id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'conference_id', onDelete: 'CASCADE')]
    #[ORM\OrderBy(['startDate' => 'DESC'])]
    private Collection $conferences;

    public function __construct(string $name, \DateTimeImmutable $createdAt)
    {
        $this->id = Uuid::v7();
        $this->setName($name);
        $this->createdAt = $createdAt;
        $this->conferences = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(?string $name): void
    {
        $this->name = trim($name ?? '');
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): void
    {
        $description = null !== $description ? trim($description) : null;
        $this->description = '' === $description ? null : $description;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * @return Collection<int, Conference>
     */
    public function getConferences(): Collection
    {
        return $this->conferences;
    }

    public function includes(Conference $conference): bool
    {
        return $this->conferences->contains($conference);
    }

    public function addConference(Conference $conference): void
    {
        if (!$this->conferences->contains($conference)) {
            $this->conferences->add($conference);
        }
    }

    public function removeConference(Conference $conference): void
    {
        $this->conferences->removeElement($conference);
    }
}
