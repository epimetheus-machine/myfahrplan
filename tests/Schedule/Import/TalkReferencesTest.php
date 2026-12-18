<?php

namespace App\Tests\Schedule\Import;

use App\Schedule\Import\TalkReferences;
use PHPUnit\Framework\TestCase;

final class TalkReferencesTest extends TestCase
{
    public function testHalfnarpLink(): void
    {
        $references = TalkReferences::fromText('https://events.ccc.de/congress/2026/hub/favorites/import/fahrplan/#halfnarp=v1&c=40c3&ids=3XCCN3%2C7S9VPD%2C7YEZPF');

        self::assertSame([], $references->guids);
        self::assertSame(['3XCCN3', '7S9VPD', '7YEZPF'], $references->codes);
    }

    public function testJsonWithGuids(): void
    {
        $references = TalkReferences::fromText('{"sessions": [{"id": "67FC59ED-A487-5E7C-97BF-1A508A460E10", "title": "Opening"}, {"id": "a5fd5f0b-45bc-5766-b07f-5affa570190f"}, {"id": "a5fd5f0b-45bc-5766-b07f-5affa570190f"}]}');

        self::assertSame(['67fc59ed-a487-5e7c-97bf-1a508a460e10', 'a5fd5f0b-45bc-5766-b07f-5affa570190f'], $references->guids);
        self::assertSame([], $references->codes);
    }

    public function testPlainList(): void
    {
        $references = TalkReferences::fromText("3XCCN3\n7s9vpd, 7YEZPF; 2026 v1 AI DE");

        // Codes are uppercase with a letter: lowercase words, years and short words are none.
        self::assertSame(['3XCCN3', '7YEZPF'], $references->codes);
        self::assertTrue(TalkReferences::fromText('nothing here')->isEmpty());
    }
}
