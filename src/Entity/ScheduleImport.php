<?php

namespace App\Entity;

use App\Repository\ScheduleImportRepository;
use App\Schedule\ScheduleFormat;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * One attempt to import a conference's schedule, with its outcome.
 */
#[ORM\Entity(repositoryClass: ScheduleImportRepository::class)]
#[ORM\Index(columns: ['conference_id', 'started_at'])]
class ScheduleImport
{
    public const array STATS = ['created', 'updated', 'cancelled', 'reactivated', 'unchanged'];

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Conference $conference;

    #[ORM\Column(name: 'triggered_by', length: 20, enumType: ImportTrigger::class)]
    private ImportTrigger $trigger;

    #[ORM\Column(length: 20, enumType: ImportStatus::class)]
    private ImportStatus $status = ImportStatus::Running;

    #[ORM\Column(length: 10, nullable: true, enumType: ScheduleFormat::class)]
    private ?ScheduleFormat $format = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $scheduleVersion = null;

    /** @var array<string, int> number of talks per outcome, see STATS */
    #[ORM\Column(type: Types::JSON)]
    private array $stats = [];

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $warnings = [];

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $error = null;

    #[ORM\Column]
    private \DateTimeImmutable $startedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $finishedAt = null;

    public function __construct(Conference $conference, ImportTrigger $trigger, \DateTimeImmutable $startedAt)
    {
        $this->id = Uuid::v7();
        $this->conference = $conference;
        $this->trigger = $trigger;
        $this->startedAt = $startedAt;
        $this->stats = array_fill_keys(self::STATS, 0);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getConference(): Conference
    {
        return $this->conference;
    }

    public function getTrigger(): ImportTrigger
    {
        return $this->trigger;
    }

    public function getStatus(): ImportStatus
    {
        return $this->status;
    }

    public function getFormat(): ?ScheduleFormat
    {
        return $this->format;
    }

    public function getScheduleVersion(): ?string
    {
        return $this->scheduleVersion;
    }

    /**
     * @return array<string, int>
     */
    public function getStats(): array
    {
        return $this->stats;
    }

    public function getStat(string $name): int
    {
        return $this->stats[$name] ?? 0;
    }

    public function count(string $name): void
    {
        $this->stats[$name] = $this->getStat($name) + 1;
    }

    /**
     * @return list<string>
     */
    public function getWarnings(): array
    {
        return $this->warnings;
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function getStartedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getFinishedAt(): ?\DateTimeImmutable
    {
        return $this->finishedAt;
    }

    /**
     * @param list<string> $warnings
     */
    public function succeed(ScheduleFormat $format, ?string $scheduleVersion, array $warnings, \DateTimeImmutable $finishedAt): void
    {
        $this->status = ImportStatus::Succeeded;
        $this->format = $format;
        $this->scheduleVersion = $scheduleVersion;
        $this->warnings = $warnings;
        $this->finishedAt = $finishedAt;
    }

    public function markUnchanged(\DateTimeImmutable $finishedAt): void
    {
        $this->status = ImportStatus::Unchanged;
        $this->finishedAt = $finishedAt;
    }

    public function fail(string $error, \DateTimeImmutable $finishedAt): void
    {
        $this->status = ImportStatus::Failed;
        $this->error = $error;
        $this->stats = array_fill_keys(self::STATS, 0);
        $this->finishedAt = $finishedAt;
    }
}
