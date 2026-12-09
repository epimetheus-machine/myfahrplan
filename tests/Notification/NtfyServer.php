<?php

namespace App\Tests\Notification;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Answers ntfy requests in tests (see config/services.yaml, when@test) and
 * records them. Answers 200 unless another status is set.
 *
 * The state is static, so it survives kernel reboots. Call reset() in tearDown().
 */
final class NtfyServer
{
    /** @var list<array{url: string, headers: list<string>, body: array<string, mixed>}> */
    private static array $requests = [];

    private static int $status = 200;

    public static function failWith(int $status): void
    {
        self::$status = $status;
    }

    /**
     * @return list<array{url: string, headers: list<string>, body: array<string, mixed>}>
     */
    public static function requests(): array
    {
        return self::$requests;
    }

    public static function reset(): void
    {
        self::$requests = [];
        self::$status = 200;
    }

    /**
     * @param array<string, mixed> $options
     */
    public static function handle(string $method, string $url, array $options): MockResponse
    {
        $headers = $options['headers'] ?? [];
        $body = \is_string($options['body'] ?? null) ? json_decode($options['body'], true) : null;
        self::$requests[] = [
            'url' => $url,
            'headers' => \is_array($headers) ? array_values(array_filter($headers, 'is_string')) : [],
            'body' => \is_array($body) ? $body : [],
        ];

        return new MockResponse('{}', ['http_code' => self::$status]);
    }
}
