<?php

namespace App\Tests\Schedule;

use App\Schedule\ScheduleFetcher;
use App\Schedule\ScheduleFetchException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ScheduleFetcherTest extends TestCase
{
    public function testReturnsContentAndValidators(): void
    {
        $fetcher = new ScheduleFetcher(new MockHttpClient(new MockResponse('<schedule/>', ['response_headers' => ['ETag' => '"abc"', 'Last-Modified' => 'Fri, 07 Aug 2026 10:00:00 GMT']])));

        $result = $fetcher->fetch('https://example.org/schedule.xml');

        self::assertSame('<schedule/>', $result->content);
        self::assertSame('"abc"', $result->etag);
        self::assertSame('Fri, 07 Aug 2026 10:00:00 GMT', $result->lastModified);
        self::assertFalse($result->isNotModified());
    }

    public function testRejectsOtherSchemes(): void
    {
        $this->expectException(ScheduleFetchException::class);
        $this->expectExceptionMessage('Only http and https URLs are supported.');

        new ScheduleFetcher(new MockHttpClient())->fetch('file:///etc/passwd');
    }

    public function testRejectsLargeFiles(): void
    {
        $fetcher = new ScheduleFetcher(new MockHttpClient(new MockResponse(str_repeat('x', 1024), ['response_headers' => ['Content-Length' => (string) (ScheduleFetcher::MAX_SIZE + 1)]])));

        $this->expectException(ScheduleFetchException::class);
        $this->expectExceptionMessage('The schedule is larger than 30 MB.');

        $fetcher->fetch('https://example.org/schedule.xml');
    }

    public function testReportsTransportErrors(): void
    {
        $fetcher = new ScheduleFetcher(new MockHttpClient(new MockResponse(info: ['error' => 'Could not resolve host'])));

        $this->expectException(ScheduleFetchException::class);
        $this->expectExceptionMessage('The schedule could not be downloaded: Could not resolve host');

        $fetcher->fetch('https://example.org/schedule.xml');
    }
}
