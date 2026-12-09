<?php

namespace App\Notification\Channel;

use App\Entity\NotificationChannel;
use App\Entity\NotificationSettings;
use App\Notification\NotificationFormatter;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Sends a user's new notifications as one e-mail to their account address.
 */
final readonly class EmailChannel implements DeliveryChannel
{
    public function __construct(
        private MailerInterface $mailer,
        private NotificationFormatter $formatter,
        private TranslatorInterface $translator,
        #[Autowire('%env(MAILER_FROM)%')]
        private string $from,
    ) {
    }

    public function channel(): NotificationChannel
    {
        return NotificationChannel::Email;
    }

    public function deliver(NotificationSettings $settings, array $notifications): void
    {
        $subject = 1 === \count($notifications)
            ? $this->formatter->format($notifications[0])->title
            : $this->formatter->summary(\count($notifications))->title;

        $this->send($settings, $subject, 'email/notifications.html.twig', ['notifications' => $notifications]);
    }

    public function sendTest(NotificationSettings $settings): void
    {
        $this->send($settings, $this->translator->trans('notification.test.title'), 'email/test.html.twig', []);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function send(NotificationSettings $settings, string $subject, string $template, array $context): void
    {
        $user = $settings->getUser();
        if (!$user->isEmailVerified()) {
            throw new DeliveryFailedException('The e-mail address is not confirmed.');
        }
        $email = (new TemplatedEmail())
            ->from(Address::create($this->from))
            ->to(new Address($user->getEmail(), $user->getDisplayName()))
            ->subject($subject)
            ->htmlTemplate($template)
            ->context($context + ['user' => $user]);

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $e) {
            throw new DeliveryFailedException('The e-mail could not be sent: '.$e->getMessage(), previous: $e);
        }
    }
}
