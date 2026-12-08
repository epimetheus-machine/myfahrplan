<?php

namespace App\Form\Model;

use App\Entity\Group;
use Symfony\Component\Validator\Constraints as Assert;

final class InvitationData
{
    #[Assert\Length(max: 200)]
    public ?string $note = null;

    #[Assert\Choice(choices: [1, 7, 30])]
    public int $validForDays = 7;

    /** @var list<Group> */
    public array $groups = [];
}
