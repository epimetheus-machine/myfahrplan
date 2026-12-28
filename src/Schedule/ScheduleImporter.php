<?php

namespace App\Schedule;

use App\Entity\Conference;
use App\Entity\ImportTrigger;
use App\Entity\ScheduleImport;
use App\Notification\NewTalksNotifier;
use App\Notification\TalkChangeNotifier;
use App\Repository\ConferenceRepository;
use App\Schedule\Model\ParsedSchedule;
use App\Schedule\Parser\ScheduleParser;
use App\Speaker\SpeakerLinker;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\String\Slugger\SluggerInterface;

/**
 * Downloads, reads and applies conference schedules.
 */
final class ScheduleImporter
{
    public function __construct(
        private readonly ScheduleFetcher $fetcher,
        private readonly ScheduleParser $parser,
        private readonly ScheduleSynchronizer $synchronizer,
        private readonly SpeakerLinker $speakerLinker,
        private readonly C3navRoomLinker $c3navRoomLinker,
        private readonly TalkChangeNotifier $talkChangeNotifier,
        private readonly NewTalksNotifier $newTalksNotifier,
        private readonly ConferenceRepository $conferences,
        private readonly EntityManagerInterface $entityManager,
        private readonly SluggerInterface $slugger,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Creates a conference from its schedule URL and imports the schedule.
     * Nothing is stored if the schedule cannot be downloaded or read.
     *
     * @param string|null $title defaults to the title in the schedule
     * @param string|null $slug  defaults to one made from the acronym or title
     *
     * @throws ScheduleFetchException
     * @throws InvalidScheduleException
     */
    public function createConference(string $scheduleUrl, ?int $refreshInterval, ?string $title = null, ?string $slug = null, ?string $timeZone = null): Conference
    {
        $result = $this->fetcher->fetch($scheduleUrl);
        $content = $result->content ?? throw new ScheduleFetchException('The server answered "304 Not Modified" without a schedule.');
        $schedule = $this->parser->parse($content);
        if ([] === $schedule->talks) {
            throw new InvalidScheduleException($this->noTalksMessage($schedule));
        }

        // iCalendar files rarely have a title; the URL is better than nothing.
        $title ??= $schedule->title ?? self::titleFromUrl($scheduleUrl);
        $now = $this->clock->now();
        $conference = new Conference(
            $slug ?? $this->uniqueSlug($schedule->acronym ?? $title),
            $title,
            $scheduleUrl,
            $refreshInterval,
            $now,
        );
        if (null !== $timeZone) {
            // A time zone in the schedule takes precedence.
            $conference->setTimeZone($timeZone);
        }
        $import = new ScheduleImport($conference, ImportTrigger::Manual, $now);

        $this->entityManager->beginTransaction();
        try {
            $this->entityManager->persist($conference);
            $this->entityManager->persist($import);
            $this->entityManager->flush();
            $this->apply($conference, $import, $schedule, $result, self::contentHash($content));
            $this->entityManager->commit();
        } catch (\Throwable $e) {
            $this->entityManager->rollback();

            throw $e;
        }

        return $conference;
    }

    /**
     * Imports the schedule of an existing conference. Problems with the
     * schedule are recorded in the returned import, not thrown.
     *
     * @param bool $force import even if the schedule has not changed
     */
    public function import(Conference $conference, ImportTrigger $trigger, bool $force = false): ScheduleImport
    {
        $now = $this->clock->now();
        $import = new ScheduleImport($conference, $trigger, $now);
        $conference->recordImportAttempt($now);
        $this->entityManager->persist($import);
        $this->entityManager->flush();

        try {
            $result = $this->fetcher->fetch(
                $conference->getScheduleUrl(),
                $force ? null : $conference->getEtag(),
                $force ? null : $conference->getLastModified(),
            );

            $contentHash = null !== $result->content ? self::contentHash($result->content) : null;
            if (null === $result->content || (!$force && $contentHash === $conference->getContentHash())) {
                $import->markUnchanged($this->clock->now());
                $conference->recordSuccessfulImport($now, $result->etag, $result->lastModified, $contentHash);
                $this->entityManager->flush();
                // Persons imported before speakers were linked (cheap otherwise).
                $this->speakerLinker->link($conference);
                // The map changes independently of the schedule.
                $this->c3navRoomLinker->link($conference);

                return $import;
            }

            $schedule = $this->parser->parse($result->content);
            if ([] === $schedule->talks) {
                // Probably a broken export: do not cancel all talks.
                throw new InvalidScheduleException($this->noTalksMessage($schedule));
            }
        } catch (ScheduleFetchException|InvalidScheduleException $e) {
            $import->fail($e->getMessage(), $this->clock->now());
            $this->entityManager->flush();
            $this->logger->warning('Importing the schedule of {conference} failed: {error}', ['conference' => $conference->getSlug(), 'error' => $e->getMessage()]);

            return $import;
        }

        $this->entityManager->beginTransaction();
        try {
            $this->apply($conference, $import, $schedule, $result, $contentHash);
            $this->entityManager->commit();
        } catch (\Throwable $e) {
            $this->entityManager->rollback();

            throw $e;
        }

        $this->c3navRoomLinker->link($conference);

        $this->logger->info('Imported the schedule of {conference}: {stats}', ['conference' => $conference->getSlug(), 'stats' => json_encode($import->getStats())]);

        return $import;
    }

    private function apply(Conference $conference, ScheduleImport $import, ParsedSchedule $schedule, FetchResult $result, ?string $contentHash): void
    {
        $now = $this->clock->now();
        $this->synchronizer->synchronize($conference, $schedule, $import, $now);
        $this->talkChangeNotifier->notify($import);
        $this->newTalksNotifier->notify($import);
        $this->speakerLinker->link($conference);
        $import->succeed($schedule->format, $schedule->version, $schedule->warnings, $this->clock->now());
        $conference->recordSuccessfulImport($now, $result->etag, $result->lastModified, $contentHash);
        $this->entityManager->flush();
    }

    private function noTalksMessage(ParsedSchedule $schedule): string
    {
        $message = 'The schedule contains no talks.';
        if ([] !== $schedule->warnings) {
            $message .= ' '.implode(' ', \array_slice($schedule->warnings, 0, 3));
        }

        return $message;
    }

    /**
     * The hash that tells whether a schedule has changed. iCalendar files from
     * Indico have the time of the download in DTSTAMP, so that is left out.
     */
    private static function contentHash(string $content): string
    {
        return hash('sha256', preg_replace('/^DTSTAMP[:;].*\R/m', '', $content) ?? $content);
    }

    /**
     * The URL without scheme and query, e.g. "events.example.org/event/12/event.ics".
     */
    private static function titleFromUrl(string $url): string
    {
        $parts = parse_url($url);

        return mb_substr(($parts['host'] ?? '').($parts['path'] ?? ''), 0, 255) ?: $url;
    }

    private function uniqueSlug(string $text): string
    {
        $base = $this->slugger->slug($text)->lower()->truncate(90)->trim('-')->toString();
        $base = '' === $base ? 'conference' : $base;

        $slug = $base;
        for ($i = 2; $this->conferences->isSlugTaken($slug); ++$i) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
