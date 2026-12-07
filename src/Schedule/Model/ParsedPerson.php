<?php

namespace App\Schedule\Model;

final readonly class ParsedPerson
{
    /**
     * @param string $key identifies the person within the schedule: "guid:…", "id:…" or "name:…"
     */
    public function __construct(
        public string $key,
        public string $name,
        public ?string $guid = null,
        public ?string $sourceId = null,
    ) {
    }

    public static function create(string $name, ?string $guid, ?string $sourceId): self
    {
        $key = match (true) {
            null !== $guid => 'guid:'.$guid,
            null !== $sourceId => 'id:'.$sourceId,
            default => 'name:'.mb_strtolower($name),
        };

        return new self(mb_substr($key, 0, 255), mb_substr($name, 0, 255), $guid, $sourceId);
    }
}
