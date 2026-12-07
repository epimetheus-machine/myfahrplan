<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['talk_id', 'person_id'])]
class TalkPerson
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(inversedBy: 'persons')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Talk $talk;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ConferencePerson $person;

    #[ORM\Column]
    private int $position;

    public function __construct(Talk $talk, ConferencePerson $person, int $position)
    {
        $this->id = Uuid::v7();
        $this->talk = $talk;
        $this->person = $person;
        $this->position = $position;
    }

    public function getTalk(): Talk
    {
        return $this->talk;
    }

    public function getPerson(): ConferencePerson
    {
        return $this->person;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): void
    {
        $this->position = $position;
    }
}
