<?php

namespace App\Form\Model;

use App\Entity\Group;
use App\Form\ConferenceType;
use Symfony\Component\Validator\Constraints as Assert;

final class NewConferenceData
{
    #[Assert\NotBlank]
    #[Assert\Url(protocols: ['http', 'https'], requireTld: true)]
    #[Assert\Length(max: 2000)]
    public string $scheduleUrl = '';

    #[Assert\Choice(choices: ConferenceType::REFRESH_INTERVALS)]
    public ?int $refreshInterval = 60;

    #[Assert\Length(max: 255)]
    public ?string $title = null;

    #[Assert\Length(max: 100)]
    #[Assert\Regex(pattern: ConferenceType::SLUG_PATTERN, message: 'conference.slug.invalid')]
    public ?string $slug = null;

    #[Assert\Timezone]
    public ?string $timeZone = null;

    /** @var list<Group> groups whose members plan the conference together */
    public array $groups = [];
}
