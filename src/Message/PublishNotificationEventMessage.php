<?php

namespace App\Message;

final readonly class PublishNotificationEventMessage
{
    public function __construct(
        public string $event,
        public string $userId,
        public ?string $notificationId = null,
    ) {}
}
