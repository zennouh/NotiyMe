<?php

namespace App\MessageHandler;

use App\Message\PublishNotificationEventMessage;
use App\Services\NotificationPublisher;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class PublishNotificationEventHandler
{
    public function __construct(
        private readonly NotificationPublisher $notificationPublisher,
    ) {}

    public function __invoke(PublishNotificationEventMessage $message): void
    {
        $this->notificationPublisher->publishEvent(
            $message->event,
            $message->userId,
            $message->notificationId,
        );
    }
}
