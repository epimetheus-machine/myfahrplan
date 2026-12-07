<?php

namespace App\Tests\Schedule;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Answers the schedule downloads in tests (see config/services.yaml, when@test).
 *
 * The state is static, so it survives the kernel reboots between the requests
 * of a test client. Call reset() in tearDown().
 */
final class ScheduleServer
{
    public const string URL = 'https://schedule.example.org/schedule.xml';

    /** @var list<MockResponse> */
    private static array $responses = [];

    /** @var list<array{method: string, url: string, headers: list<string>}> */
    private static array $requests = [];

    public static function queue(MockResponse ...$responses): void
    {
        array_push(self::$responses, ...$responses);
    }

    /**
     * @param array<string, string> $headers response headers
     */
    public static function queueContent(string $content, array $headers = []): void
    {
        self::queue(new MockResponse($content, ['response_headers' => $headers]));
    }

    /**
     * @param array<string, string> $replacements applied to the fixture's content
     * @param array<string, string> $headers      response headers
     */
    public static function queueFixture(string $name, array $replacements = [], array $headers = []): void
    {
        self::queueContent(strtr(self::fixture($name), $replacements), $headers);
    }

    public static function fixture(string $name): string
    {
        $content = file_get_contents(\dirname(__DIR__).'/Fixtures/schedules/'.$name);
        if (false === $content) {
            throw new \RuntimeException(\sprintf('Fixture "%s" not found.', $name));
        }

        return $content;
    }

    /**
     * @return list<array{method: string, url: string, headers: list<string>}>
     */
    public static function requests(): array
    {
        return self::$requests;
    }

    public static function reset(): void
    {
        self::$responses = [];
        self::$requests = [];
    }

    /**
     * @param array<string, mixed> $options
     */
    public static function handle(string $method, string $url, array $options): MockResponse
    {
        $headers = $options['headers'] ?? [];
        self::$requests[] = ['method' => $method, 'url' => $url, 'headers' => \is_array($headers) ? array_values(array_filter($headers, 'is_string')) : []];

        return array_shift(self::$responses) ?? throw new \LogicException(\sprintf('No response queued for %s %s.', $method, $url));
    }
}
