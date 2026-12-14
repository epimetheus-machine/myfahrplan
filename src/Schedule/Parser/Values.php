<?php

namespace App\Schedule\Parser;

use App\Text\HtmlToMarkdown;
use Symfony\Component\Uid\Uuid;

/**
 * Normalizes values read from schedule files, which are often not as clean as
 * their schemas promise.
 */
final class Values
{
    /** Namespace for guids derived from talk ids, for talks without a guid. */
    private const string TALK_NAMESPACE = 'a3a1f0c2-5d0e-4bd6-9a32-6c1b6f0e2d47';

    /**
     * A trimmed string, or null for empty and non-scalar values.
     */
    public static function text(mixed $value, ?int $maxLength = null): ?string
    {
        if ($value instanceof \SimpleXMLElement) {
            $value = (string) $value;
        }

        if (\is_int($value) || \is_float($value)) {
            $value = (string) $value;
        }

        if (!\is_string($value)) {
            return null;
        }

        $value = trim($value);
        if ('' === $value) {
            return null;
        }

        return null === $maxLength ? $value : mb_substr($value, 0, $maxLength);
    }

    /**
     * A yes or no, as JSON gives it or as text; null if the schedule does not say.
     */
    public static function bool(mixed $value): ?bool
    {
        if (\is_bool($value)) {
            return $value;
        }

        return match (null !== ($text = self::text($value)) ? strtolower($text) : null) {
            'true', '1', 'yes' => true,
            'false', '0', 'no' => false,
            default => null,
        };
    }

    /**
     * A talk text as Markdown: some schedules, such as Pentabarf's, give it as HTML.
     */
    public static function richText(mixed $value): ?string
    {
        $text = self::text($value);
        if (null === $text || !HtmlToMarkdown::isHtml($text)) {
            return $text;
        }

        return self::text(HtmlToMarkdown::convert($text));
    }

    /**
     * A duration like "00:30", "1:30" or "01:30:00", in minutes.
     */
    public static function duration(?string $value): ?int
    {
        if (null === $value || 1 !== preg_match('/^(\d{1,3}):([0-5]\d)(?::([0-5]\d))?$/', $value, $matches)) {
            return null;
        }

        return (int) $matches[1] * 60 + (int) $matches[2];
    }

    public static function uuid(?string $value): ?Uuid
    {
        return null !== $value && Uuid::isValid($value) ? Uuid::fromString($value) : null;
    }

    /**
     * The talk's guid; if it has none, one derived from the conference acronym
     * and the talk id, so it stays the same between imports.
     */
    public static function talkGuid(?string $guid, ?string $acronym, ?string $id): ?Uuid
    {
        $uuid = self::uuid($guid);
        if (null !== $uuid || null === $id) {
            return $uuid;
        }

        return Uuid::v5(Uuid::fromString(self::TALK_NAMESPACE), ($acronym ?? '').':'.$id);
    }

    /**
     * A date and time; values without an offset are read in the given time zone.
     */
    public static function dateTime(?string $value, \DateTimeZone $timeZone): ?\DateTimeImmutable
    {
        if (null === $value || 1 !== preg_match('/^\d{4}-\d{2}-\d{2}/', $value)) {
            return null;
        }

        try {
            return new \DateTimeImmutable($value, $timeZone);
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * The date part of a date or date-time value.
     */
    public static function date(?string $value): ?\DateTimeImmutable
    {
        if (null === $value || 1 !== preg_match('/^(\d{4}-\d{2}-\d{2})/', $value, $matches)) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $matches[1], new \DateTimeZone('UTC'));

        return false === $date ? null : $date;
    }

    /**
     * A valid IANA time zone name, or null.
     */
    public static function timeZone(?string $value): ?string
    {
        if (null === $value || !\in_array($value, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true)) {
            return null;
        }

        return $value;
    }

    /**
     * A http(s) URL, or null.
     */
    public static function url(?string $value): ?string
    {
        return null !== $value && 1 === preg_match('#^https?://\S+$#i', $value) ? $value : null;
    }
}
