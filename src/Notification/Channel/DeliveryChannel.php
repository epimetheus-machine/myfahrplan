<?php

namespace App\Notification\Channel;

use App\Entity\Notification;
use App\Entity\NotificationChannel;
use App\Entity\NotificationSettings;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Delivers notifications outside the app.
 */
#[AutoconfigureTag]
interface DeliveryChannel
{
    public function channel(): NotificationChannel;

    /**
     * @param non-empty-list<Notification> $notifications the ones the user wants on this channel
     *
     * @throws DeliveryFailedException
     */
    public function deliver(NotificationSettings $settings, array $notifications): void;

    /**
     * Sends a test message, so that users can check their settings.
     *
     * @throws DeliveryFailedException
     */
    public function sendTest(NotificationSettings $settings): void;
}
