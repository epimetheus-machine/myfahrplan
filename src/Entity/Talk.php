<?php

namespace App\Entity;

use App\Repository\TalkRepository;
use App\Schedule\Model\ParsedTalk;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: TalkRepository::class)]
#[ORM\UniqueConstraint(columns: ['conference_id', 'guid'])]
#[ORM\Index(columns: ['conference_id', 'starts_at'])]
class Talk
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Conference $conference;

    /** The talk's guid from the schedule; stable between imports, used as iCal UID. */
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $guid;

    /** The talk's id or code in the schedule. */
    #[ORM\Column(length: 50, nullable: true)]
    private ?string $sourceId = null;

    /** pretalx's short code, by which other tools (e.g. halfnarp) refer to the talk. */
    #[ORM\Column(length: 50, nullable: true)]
    private ?string $code = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $slug = null;

    #[ORM\Column(type: Types::TEXT)]
    private string $title = '';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $subtitle = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $abstract = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $track = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $type = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $language = null;

    /** True if the schedule says the talk will not be recorded, false if it will be, null if it does not say. */
    #[ORM\Column(nullable: true)]
    private ?bool $doNotRecord = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $startsAt;

    #[ORM\Column]
    private int $durationMinutes = 0;

    /** The conference day of the talk, as listed in the schedule. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $day = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Room $room = null;

    /** Where a talk without a room takes place, as free text from the schedule. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $location = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $url = null;

    #[ORM\Column(length: 20, enumType: TalkState::class)]
    private TalkState $state = TalkState::Scheduled;

    /** Increased on every change; used as iCal SEQUENCE. */
    #[ORM\Column]
    private int $sequence = 0;

    /** @var Collection<int, TalkPerson> */
    #[ORM\OneToMany(targetEntity: TalkPerson::class, mappedBy: 'talk', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $persons;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct(Conference $conference, Uuid $guid, \DateTimeImmutable $createdAt)
    {
        $this->id = Uuid::v7();
        $this->conference = $conference;
        $this->guid = $guid;
        $this->startsAt = $createdAt;
        $this->createdAt = $createdAt;
        $this->updatedAt = $createdAt;
        $this->persons = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getConference(): Conference
    {
        return $this->conference;
    }

    public function getGuid(): Uuid
    {
        return $this->guid;
    }

    public function getSourceId(): ?string
    {
        return $this->sourceId;
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function getSlug(): ?string
    {
        return $this->slug;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getSubtitle(): ?string
    {
        return $this->subtitle;
    }

    public function getAbstract(): ?string
    {
        return $this->abstract;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getTrack(): ?string
    {
        return $this->track;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function getLanguage(): ?string
    {
        return $this->language;
    }

    public function getDoNotRecord(): ?bool
    {
        return $this->doNotRecord;
    }

    /**
     * Only when the schedule says so: most schedules do not tell.
     */
    public function isNotRecorded(): bool
    {
        return true === $this->doNotRecord;
    }

    public function getStartsAt(): \DateTimeImmutable
    {
        return $this->startsAt;
    }

    public function getEndsAt(): \DateTimeImmutable
    {
        return $this->startsAt->modify(\sprintf('+%d minutes', $this->durationMinutes));
    }

    /**
     * The conference day the talk belongs to: the day from the schedule, else
     * the start date in the conference's time zone.
     */
    public function getDay(): \DateTimeImmutable
    {
        return $this->day ?? \DateTimeImmutable::createFromFormat('!Y-m-d', $this->startsAt->setTimezone($this->conference->getDateTimeZone())->format('Y-m-d'), new \DateTimeZone('UTC')) ?: $this->startsAt;
    }

    public function getDurationMinutes(): int
    {
        return $this->durationMinutes;
    }

    public function getRoom(): ?Room
    {
        return $this->room;
    }

    public function getLocation(): ?string
    {
        return $this->location;
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function getState(): TalkState
    {
        return $this->state;
    }

    public function isCancelled(): bool
    {
        return TalkState::Cancelled === $this->state;
    }

    public function getSequence(): int
    {
        return $this->sequence;
    }

    /**
     * @return list<ConferencePerson>
     */
    public function getPersons(): array
    {
        $talkPersons = $this->persons->toArray();
        usort($talkPersons, static fn (TalkPerson $a, TalkPerson $b): int => $a->getPosition() <=> $b->getPosition());

        return array_map(static fn (TalkPerson $talkPerson): ConferencePerson => $talkPerson->getPerson(), $talkPersons);
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Takes over the data of the talk from the schedule. Does not change the
     * sequence: compare snapshot() before and after to detect changes.
     *
     * @param list<ConferencePerson> $persons
     */
    public function update(ParsedTalk $parsed, ?Room $room, array $persons): void
    {
        $this->sourceId = $parsed->sourceId;
        $this->code = $parsed->code;
        $this->slug = $parsed->slug;
        $this->title = $parsed->title;
        $this->subtitle = $parsed->subtitle;
        $this->abstract = $parsed->abstract;
        $this->description = $parsed->description;
        $this->track = $parsed->track;
        $this->type = $parsed->type;
        $this->language = $parsed->language;
        $this->doNotRecord = $parsed->doNotRecord;
        if ($parsed->start != $this->startsAt) {
            $this->startsAt = $parsed->start;
        }
        $this->durationMinutes = $parsed->durationMinutes;
        // New DateTime objects would make Doctrine write the column on every import.
        if ($parsed->day?->format('Y-m-d') !== $this->day?->format('Y-m-d')) {
            $this->day = $parsed->day;
        }
        $this->room = $room;
        $this->location = $parsed->location;
        $this->url = $parsed->url;
        $this->setPersons($persons);
    }

    /**
     * The fields that users care about, to detect and describe changes.
     *
     * @return array<string, string|int|list<string>|null>
     */
    public function snapshot(): array
    {
        return [
            'title' => $this->title,
            'subtitle' => $this->subtitle,
            'start' => $this->startsAt->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM),
            'duration' => $this->durationMinutes,
            'room' => $this->room?->getName(),
            'persons' => array_map(static fn (ConferencePerson $person): string => $person->getName(), $this->getPersons()),
            'track' => $this->track,
            'type' => $this->type,
            'language' => $this->language,
            'abstract' => $this->abstract,
            'description' => $this->description,
            'slug' => $this->slug,
            'url' => $this->url,
        ];
    }

    public function markChanged(\DateTimeImmutable $now): void
    {
        ++$this->sequence;
        $this->updatedAt = $now;
    }

    public function cancel(\DateTimeImmutable $now): void
    {
        if (TalkState::Cancelled !== $this->state) {
            $this->state = TalkState::Cancelled;
            $this->markChanged($now);
        }
    }

    public function reactivate(\DateTimeImmutable $now): void
    {
        if (TalkState::Scheduled !== $this->state) {
            $this->state = TalkState::Scheduled;
            $this->markChanged($now);
        }
    }

    /**
     * @param list<ConferencePerson> $persons
     */
    private function setPersons(array $persons): void
    {
        // Reuse the existing rows: Doctrine inserts before it deletes, so
        // removing and re-adding a person would violate the unique constraint.
        $existing = [];
        foreach ($this->persons as $talkPerson) {
            $existing[$talkPerson->getPerson()->getId()->toRfc4122()] = $talkPerson;
        }

        $keep = [];
        foreach ($persons as $position => $person) {
            $key = $person->getId()->toRfc4122();
            if (isset($keep[$key])) {
                continue;
            }

            if (isset($existing[$key])) {
                $existing[$key]->setPosition($position);
                $keep[$key] = $existing[$key];
            } else {
                $keep[$key] = $talkPerson = new TalkPerson($this, $person, $position);
                $this->persons->add($talkPerson);
            }
        }

        foreach ($existing as $key => $talkPerson) {
            if (!isset($keep[$key])) {
                $this->persons->removeElement($talkPerson);
            }
        }
    }
}
