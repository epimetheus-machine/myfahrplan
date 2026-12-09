<?php

namespace App\Form\Model;

use App\Entity\NotificationChannel;
use App\Entity\NotificationSettings;
use App\Entity\NotificationType;
use App\Notification\Channel\NtfyChannel;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class NotificationSettingsData
{
    /** @var list<NotificationType> */
    public array $email = [];

    /** @var list<NotificationType> */
    public array $ntfy = [];

    #[Assert\Length(max: 255)]
    #[Assert\Regex(pattern: NtfyChannel::URL_PATTERN, message: 'notification.ntfy_url.invalid')]
    public ?string $ntfyUrl = null;

    /** A new token; empty keeps the stored one. */
    #[Assert\Length(max: 255)]
    #[Assert\Regex(pattern: '/^[\x21-\x7E]+$/', message: 'notification.ntfy_token.invalid')]
    public ?string $ntfyToken = null;

    public bool $removeNtfyToken = false;

    public bool $hasNtfyToken = false;

    public static function fromSettings(NotificationSettings $settings): self
    {
        $data = new self();
        $data->email = $settings->getTypes(NotificationChannel::Email);
        $data->ntfy = $settings->getTypes(NotificationChannel::Ntfy);
        $data->ntfyUrl = $settings->getNtfyUrl();
        $data->hasNtfyToken = null !== $settings->getNtfyToken();

        return $data;
    }

    public function applyTo(NotificationSettings $settings): void
    {
        $settings->setTypes(NotificationChannel::Email, $this->email);
        $settings->setTypes(NotificationChannel::Ntfy, $this->ntfy);

        $url = null !== $this->ntfyUrl && '' !== trim($this->ntfyUrl) ? trim($this->ntfyUrl) : null;
        $token = match (true) {
            $this->removeNtfyToken => null,
            null !== $this->ntfyToken && '' !== $this->ntfyToken => $this->ntfyToken,
            default => $settings->getNtfyToken(),
        };
        $settings->setNtfy($url, $token);
    }

    #[Assert\Callback]
    public function validateNtfy(ExecutionContextInterface $context): void
    {
        if ([] !== $this->ntfy && (null === $this->ntfyUrl || '' === trim($this->ntfyUrl))) {
            $context->buildViolation('notification.ntfy_url.required')->atPath('ntfyUrl')->addViolation();
        }
    }
}
