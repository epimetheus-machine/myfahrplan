<?php

namespace App\Notification;

use App\Entity\Notification;
use App\Entity\NotificationType;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Turns notifications into plain text with an absolute link, for channels
 * outside the app. Works without a request (in the worker), using the
 * router's default URI.
 */
final readonly class NotificationFormatter
{
    public function __construct(
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function format(Notification $notification): NotificationText
    {
        $payload = $notification->getPayload();

        return match ($notification->getType()) {
            NotificationType::TalkChanged => $this->talkChanged($payload),
            NotificationType::SpeakerAppears => $this->speakerAppears($payload),
            NotificationType::NewTalks => $this->newTalks($payload),
            NotificationType::AddedToGroup => new NotificationText(
                $this->trans('notification.group.added', ['group' => self::string($payload, 'group', 'name')]),
                [] === self::conferenceTitles($payload) ? [] : [$this->trans('notification.group.conferences', ['conferences' => implode(', ', self::conferenceTitles($payload))])],
                $this->url('app_account', [], 'your-groups'),
            ),
        };
    }

    /**
     * A summary for several notifications.
     */
    public function summary(int $count): NotificationText
    {
        return new NotificationText(
            $this->trans('notification.push.summary', ['count' => $count]),
            [],
            $this->url('app_notifications'),
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function talkChanged(array $payload): NotificationText
    {
        $change = self::string($payload, 'change');
        $timeZone = self::string($payload, 'conference', 'timeZone');
        $lines = [self::string($payload, 'conference', 'title')];

        $fields = \is_array($payload['fields'] ?? null) ? $payload['fields'] : [];
        foreach ($fields as $field => $values) {
            if (!\is_string($field) || !\is_array($values)) {
                continue;
            }
            $lines[] = \sprintf(
                '%s: %s → %s',
                $this->trans('notification.talk.field.'.$field),
                $this->value($field, $values['old'] ?? null, $timeZone),
                $this->value($field, $values['new'] ?? null, $timeZone),
            );
        }

        return new NotificationText(
            $this->trans('notification.push.talk_'.$change, ['talk' => self::string($payload, 'talk', 'title')]),
            $lines,
            $this->url('app_talk', ['slug' => self::string($payload, 'conference', 'slug'), 'guid' => self::string($payload, 'talk', 'guid')]),
            'cancelled' === $change,
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function speakerAppears(array $payload): NotificationText
    {
        $talks = \is_array($payload['talks'] ?? null) ? $payload['talks'] : [];
        $lines = [];
        foreach ($talks as $talk) {
            if (\is_array($talk) && \is_string($talk['title'] ?? null)) {
                $lines[] = '• '.$talk['title'];
            }
        }
        $more = $payload['moreTalks'] ?? 0;
        if (\is_int($more) && $more > 0) {
            $lines[] = $this->trans('notification.speaker.more_talks', ['count' => $more]);
        }

        return new NotificationText(
            $this->trans('notification.push.speaker', [
                'speaker' => self::string($payload, 'speaker', 'name'),
                'conference' => self::string($payload, 'conference', 'title'),
            ]),
            $lines,
            $this->url('app_speaker', ['id' => self::string($payload, 'speaker', 'id')]),
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function newTalks(array $payload): NotificationText
    {
        $talks = \is_array($payload['talks'] ?? null) ? $payload['talks'] : [];
        $count = \is_int($payload['talkCount'] ?? null) ? $payload['talkCount'] : \count($talks);
        $lines = [];
        foreach ($talks as $talk) {
            if (\is_array($talk) && \is_string($talk['title'] ?? null)) {
                $lines[] = '• '.$talk['title'];
            }
        }
        if ($count > \count($lines)) {
            $lines[] = $this->trans('notification.new_talks.more', ['count' => $count - \count($lines)]);
        }
        $rooms = \is_array($payload['rooms'] ?? null) ? array_filter($payload['rooms'], 'is_string') : [];
        if ([] !== $rooms) {
            $lines[] = $this->trans('notification.new_talks.rooms', ['count' => \count($rooms), 'rooms' => implode(', ', $rooms)]);
        }

        return new NotificationText(
            $this->trans('notification.push.new_talks', ['count' => $count, 'conference' => self::string($payload, 'conference', 'title')]),
            $lines,
            $this->url('app_schedule', ['slug' => self::string($payload, 'conference', 'slug'), 'mark' => 'new']),
        );
    }

    private function value(string $field, mixed $value, string $timeZone): string
    {
        if (null === $value || '' === $value || [] === $value) {
            return $this->trans('notification.talk.none');
        }
        if (\is_array($value)) {
            return implode(', ', array_map(static fn (mixed $item): string => \is_scalar($item) ? (string) $item : '', $value));
        }
        if ('start' === $field && \is_string($value)) {
            return $this->dateTime($value, $timeZone);
        }
        if ('duration' === $field && is_numeric($value)) {
            return $this->trans('notification.talk.minutes', ['minutes' => (int) $value]);
        }

        return \is_scalar($value) ? (string) $value : '';
    }

    /**
     * Like the web page: medium date and 24-hour time in the conference's time zone.
     */
    private function dateTime(string $value, string $timeZone): string
    {
        try {
            $date = new \DateTimeImmutable($value);
            $zone = new \DateTimeZone('' !== $timeZone ? $timeZone : 'UTC');
        } catch (\Exception) {
            return $value;
        }

        $locale = $this->translator instanceof LocaleAwareInterface ? $this->translator->getLocale() : 'en';
        $day = \IntlDateFormatter::create($locale, \IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE, $zone);
        $time = \IntlDateFormatter::create($locale, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, $zone, null, 'HH:mm');

        return $day->format($date).', '.$time->format($date);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function trans(string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function url(string $route, array $parameters = [], ?string $fragment = null): string
    {
        if (null !== $fragment) {
            $parameters['_fragment'] = $fragment;
        }

        return $this->urls->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
    }

    /**
     * The conferences of a group, for "added to a group". Older notifications have none.
     *
     * @param array<string, mixed> $payload
     *
     * @return list<string>
     */
    private static function conferenceTitles(array $payload): array
    {
        $titles = $payload['conferences'] ?? [];

        return \is_array($titles) ? array_values(array_filter($titles, 'is_string')) : [];
    }

    /**
     * A string from the payload, '' if it is missing.
     *
     * @param array<string, mixed> $payload
     */
    private static function string(array $payload, string ...$path): string
    {
        $value = $payload;
        foreach ($path as $key) {
            if (!\is_array($value) || !\array_key_exists($key, $value)) {
                return '';
            }
            $value = $value[$key];
        }

        return \is_scalar($value) ? (string) $value : '';
    }
}
