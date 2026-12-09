<?php

namespace App\Notification\Channel;

use App\Entity\NotificationChannel;
use App\Entity\NotificationSettings;
use App\Notification\NotificationFormatter;
use App\Notification\NotificationText;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Publishes notifications to the user's ntfy topic (https://ntfy.sh or a
 * self-hosted server), using ntfy's JSON publishing API.
 *
 * Requests only go to public addresses, like schedule downloads.
 */
final readonly class NtfyChannel implements DeliveryChannel
{
    /** More notifications than this at once are sent as one summary. */
    public const int MAX_MESSAGES = 3;

    /** https://host[:port][/prefix]/topic */
    public const string URL_PATTERN = '#^https://[^/?\#\s]+(?:/[^?\#\s]*)?/[-_A-Za-z0-9]{1,64}$#';

    public function __construct(
        #[Autowire(service: 'app.ntfy_http_client')]
        private HttpClientInterface $httpClient,
        private NotificationFormatter $formatter,
        private TranslatorInterface $translator,
    ) {
    }

    public function channel(): NotificationChannel
    {
        return NotificationChannel::Ntfy;
    }

    public function deliver(NotificationSettings $settings, array $notifications): void
    {
        if (\count($notifications) > self::MAX_MESSAGES) {
            $this->publish($settings, $this->formatter->summary(\count($notifications)));

            return;
        }

        foreach ($notifications as $notification) {
            $this->publish($settings, $this->formatter->format($notification));
        }
    }

    public function sendTest(NotificationSettings $settings): void
    {
        $this->publish($settings, new NotificationText(
            $this->translator->trans('notification.test.title'),
            [$this->translator->trans('notification.test.body')],
            $this->formatter->summary(0)->url,
        ));
    }

    private function publish(NotificationSettings $settings, NotificationText $text): void
    {
        $url = $settings->getNtfyUrl();
        if (null === $url || 1 !== preg_match(self::URL_PATTERN, $url)) {
            throw new DeliveryFailedException('No valid ntfy topic URL.');
        }

        $topicStart = strrpos($url, '/');
        $headers = [];
        if (null !== $token = $settings->getNtfyToken()) {
            $headers['Authorization'] = 'Bearer '.$token;
        }

        try {
            $response = $this->httpClient->request('POST', substr($url, 0, (int) $topicStart + 1), [
                'headers' => $headers,
                'json' => array_filter([
                    'topic' => substr($url, (int) $topicStart + 1),
                    'title' => $text->title,
                    'message' => '' !== $text->body() ? $text->body() : $text->title,
                    'click' => $text->url,
                    'priority' => $text->important ? 4 : null,
                ], static fn (mixed $value): bool => null !== $value),
                'timeout' => 10,
                'max_redirects' => 0,
            ]);
            $status = $response->getStatusCode();
        } catch (ExceptionInterface $e) {
            throw new DeliveryFailedException('The ntfy server could not be reached: '.$e->getMessage(), previous: $e);
        }

        if ($status < 200 || $status >= 300) {
            throw new DeliveryFailedException(\sprintf('The ntfy server answered with status %d.', $status));
        }
    }
}
