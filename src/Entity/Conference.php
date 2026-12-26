<?php

namespace App\Entity;

use App\Repository\ConferenceRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Uid\Uuid;

/**
 * A conference with one schedule URL. Conferences are added by the admin and
 * shared by all users of the instance.
 */
#[ORM\Entity(repositoryClass: ConferenceRepository::class)]
#[UniqueEntity('slug', message: 'conference.slug.taken')]
class Conference
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 100, unique: true)]
    private string $slug;

    #[ORM\Column(length: 255)]
    private string $title;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $acronym = null;

    #[ORM\Column(type: Types::TEXT)]
    private string $scheduleUrl;

    /**
     * Base URL of the conference's c3nav map, without a trailing slash; rooms
     * with a guid then link to their location on it. Null: no map.
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $c3navUrl = null;

    /** IANA time zone of the conference; times are shown in this zone. */
    #[ORM\Column(length: 64)]
    private string $timeZone = 'UTC';

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $startDate = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $endDate = null;

    /** Minutes between automatic imports; null disables them. */
    #[ORM\Column(nullable: true)]
    private ?int $refreshInterval;

    /** Inactive conferences are not imported automatically. */
    #[ORM\Column]
    private bool $active = true;

    /** HTTP ETag of the last downloaded schedule, for conditional requests. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $etag = null;

    /** HTTP Last-Modified header of the last downloaded schedule. */
    #[ORM\Column(length: 100, nullable: true)]
    private ?string $lastModified = null;

    /** SHA-256 of the last imported schedule. */
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $contentHash = null;

    /** The "version" field of the last imported schedule. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $scheduleVersion = null;

    /** Last import attempt, successful or not. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastImportAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastSuccessfulImportAt = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(string $slug, string $title, string $scheduleUrl, ?int $refreshInterval, \DateTimeImmutable $createdAt)
    {
        $this->id = Uuid::v7();
        $this->slug = $slug;
        $this->title = $title;
        $this->scheduleUrl = $scheduleUrl;
        $this->refreshInterval = $refreshInterval;
        $this->createdAt = $createdAt;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): void
    {
        $this->slug = $slug;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): void
    {
        $this->title = trim($title);
    }

    public function getAcronym(): ?string
    {
        return $this->acronym;
    }

    public function getScheduleUrl(): string
    {
        return $this->scheduleUrl;
    }

    public function setScheduleUrl(string $scheduleUrl): void
    {
        if ($scheduleUrl !== $this->scheduleUrl) {
            // A new source: do not send the validators of the old one.
            $this->etag = $this->lastModified = $this->contentHash = null;
        }

        $this->scheduleUrl = trim($scheduleUrl);
    }

    public function getC3navUrl(): ?string
    {
        return $this->c3navUrl;
    }

    public function setC3navUrl(?string $c3navUrl): void
    {
        $c3navUrl = rtrim(trim($c3navUrl ?? ''), '/');
        $this->c3navUrl = '' !== $c3navUrl ? $c3navUrl : null;
    }

    public function getTimeZone(): string
    {
        return $this->timeZone;
    }

    public function setTimeZone(string $timeZone): void
    {
        $this->timeZone = $timeZone;
    }

    public function getDateTimeZone(): \DateTimeZone
    {
        return new \DateTimeZone($this->timeZone);
    }

    public function getStartDate(): ?\DateTimeImmutable
    {
        return $this->startDate;
    }

    public function getEndDate(): ?\DateTimeImmutable
    {
        return $this->endDate;
    }

    /**
     * Updates the data that comes from the schedule. The title is only set
     * when the conference is created, so the admin can change it.
     */
    public function updateFromSchedule(?string $acronym, ?string $timeZone, ?\DateTimeImmutable $startDate, ?\DateTimeImmutable $endDate, ?string $scheduleVersion): void
    {
        $this->acronym = $acronym ?? $this->acronym;
        $this->timeZone = $timeZone ?? $this->timeZone;
        $this->startDate = $startDate ?? $this->startDate;
        $this->endDate = $endDate ?? $this->endDate;
        $this->scheduleVersion = $scheduleVersion;
    }

    public function getRefreshInterval(): ?int
    {
        return $this->refreshInterval;
    }

    public function setRefreshInterval(?int $refreshInterval): void
    {
        $this->refreshInterval = $refreshInterval;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
    }

    public function getEtag(): ?string
    {
        return $this->etag;
    }

    public function getLastModified(): ?string
    {
        return $this->lastModified;
    }

    public function getContentHash(): ?string
    {
        return $this->contentHash;
    }

    public function getScheduleVersion(): ?string
    {
        return $this->scheduleVersion;
    }

    public function getLastImportAt(): ?\DateTimeImmutable
    {
        return $this->lastImportAt;
    }

    public function getLastSuccessfulImportAt(): ?\DateTimeImmutable
    {
        return $this->lastSuccessfulImportAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function recordImportAttempt(\DateTimeImmutable $at): void
    {
        $this->lastImportAt = $at;
    }

    /**
     * Remembers what was downloaded, so the next import can skip an unchanged schedule.
     */
    public function recordSuccessfulImport(\DateTimeImmutable $at, ?string $etag, ?string $lastModified, ?string $contentHash): void
    {
        $this->lastImportAt = $at;
        $this->lastSuccessfulImportAt = $at;
        $this->etag = $etag;
        $this->lastModified = $lastModified;
        $this->contentHash = $contentHash ?? $this->contentHash;
    }

    /**
     * When the next automatic import is due, which may have passed already;
     * null without automatic imports, or before the first attempt.
     */
    public function getNextImportAt(): ?\DateTimeImmutable
    {
        if (!$this->active || null === $this->refreshInterval) {
            return null;
        }

        return $this->lastImportAt?->modify(\sprintf('+%d minutes', $this->refreshInterval));
    }

    public function isImportDue(\DateTimeImmutable $now): bool
    {
        if (!$this->active || null === $this->refreshInterval) {
            return false;
        }

        return null === $this->lastImportAt || $this->getNextImportAt() <= $now;
    }
}
