<?php

namespace App\Schedule;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Downloads schedules with conditional requests (ETag / Last-Modified), so an
 * unchanged schedule costs one small request.
 */
final class ScheduleFetcher
{
    public const int MAX_SIZE = 30 * 1024 * 1024;

    public function __construct(
        #[Autowire(service: 'app.schedule_http_client')]
        private readonly HttpClientInterface $httpClient,
    ) {
    }

    /**
     * @throws ScheduleFetchException
     */
    public function fetch(string $url, ?string $etag = null, ?string $lastModified = null): FetchResult
    {
        if (1 !== preg_match('#^https?://#i', $url)) {
            throw new ScheduleFetchException('Only http and https URLs are supported.');
        }

        $headers = ['Accept' => 'application/json, application/xml;q=0.9, text/xml;q=0.9, text/calendar;q=0.9, */*;q=0.5'];
        if (null !== $etag) {
            $headers['If-None-Match'] = $etag;
        }
        if (null !== $lastModified) {
            $headers['If-Modified-Since'] = $lastModified;
        }

        try {
            $response = $this->httpClient->request('GET', $url, [
                'headers' => $headers,
                'timeout' => 20,
                'max_duration' => 120,
                'max_redirects' => 5,
                'on_progress' => static function (int $downloaded, int $size): void {
                    if ($downloaded > self::MAX_SIZE || $size > self::MAX_SIZE) {
                        throw new ScheduleFetchException(\sprintf('The schedule is larger than %d MB.', self::MAX_SIZE / 1024 / 1024));
                    }
                },
            ]);

            $status = $response->getStatusCode();
            if (304 === $status) {
                return new FetchResult(null, $etag, $lastModified);
            }
            if ($status >= 300) {
                throw new ScheduleFetchException(\sprintf('The server answered with HTTP status %d.', $status));
            }

            $content = $response->getContent();
            $responseHeaders = $response->getHeaders();
        } catch (ExceptionInterface $e) {
            $previous = $e->getPrevious();
            if ($previous instanceof ScheduleFetchException) {
                throw $previous;
            }

            throw new ScheduleFetchException(\sprintf('The schedule could not be downloaded: %s', $e->getMessage()), previous: $e);
        }

        return new FetchResult(
            $content,
            self::header($responseHeaders, 'etag', 255),
            self::header($responseHeaders, 'last-modified', 100),
        );
    }

    /**
     * @param array<string, list<string>> $headers
     */
    private static function header(array $headers, string $name, int $maxLength): ?string
    {
        $value = $headers[$name][0] ?? null;

        return null === $value || '' === $value || \strlen($value) > $maxLength ? null : $value;
    }
}
