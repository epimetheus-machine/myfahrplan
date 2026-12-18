<?php

namespace App\Schedule\Import;

/**
 * The talk references in whatever another tool exported: a link (halfnarp:
 * …#halfnarp=v1&c=40c3&ids=3XCCN3%2C7S9VPD), a file (skedz: JSON with the
 * talks' guids), or a pasted list. Takes every guid and every word that may
 * be a pretalx code; which of them are talks, the conference's talks tell.
 */
final readonly class TalkReferences
{
    /** Enough for any favorites list; keeps the lookup small. */
    private const int LIMIT = 2000;

    /**
     * @param list<string> $guids lowercase
     * @param list<string> $codes
     */
    private function __construct(
        public array $guids,
        public array $codes,
    ) {
    }

    public static function fromText(string $text): self
    {
        // Links encode the commas between ids (%2C).
        $text = rawurldecode($text);

        $guid = '/\b[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\b/i';
        preg_match_all($guid, $text, $guids);
        // pretalx codes: uppercase letters and digits, with a letter; not
        // the parts of an uppercase guid.
        $text = (string) preg_replace($guid, ' ', $text);
        preg_match_all('/(?<![A-Za-z0-9])(?=[0-9]*[A-Z])[A-Z0-9]{4,20}(?![A-Za-z0-9])/', $text, $codes);

        return new self(
            \array_slice(array_values(array_unique(array_map(strtolower(...), $guids[0]))), 0, self::LIMIT),
            \array_slice(array_values(array_unique($codes[0])), 0, self::LIMIT),
        );
    }

    public function isEmpty(): bool
    {
        return [] === $this->guids && [] === $this->codes;
    }
}
