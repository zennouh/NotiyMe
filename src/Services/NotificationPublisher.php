<?php

namespace App\Services;

use App\Repository\NotificationRepository;
use App\Repository\UserRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Uid\Uuid;

class NotificationPublisher
{
    public function __construct(
        private readonly HubInterface $hub,
        private readonly SerializerInterface $serializer,
        private readonly NotificationRepository $notificationRepository,
        private readonly UserRepository $userRepository,
        #[Autowire('%env(string:MERCURE_TOPIC_PREFIX)%')]
        private readonly string $topicPrefix,
    ) {}

    public function getUserTopic(string $userId): string
    {
        return rtrim($this->topicPrefix, '/') . '/' . $userId . '/notifications';
    }

    public function publishEvent(string $event, string $userId, ?string $notificationId = null): ?string
    {
        $user = $this->userRepository->find(Uuid::fromString($userId));
        if ($user === null) {
            return null;
        }

        $notification = $notificationId !== null
            ? $this->notificationRepository->find(Uuid::fromString($notificationId))
            : null;

        $payload = $this->serializer->serialize([
            'event' => $event,
            'unreadCount' => $this->notificationRepository->countUnreadByUser($user),
            'notificationId' => $notificationId,
            'notification' => $notification,
        ], 'json', ['groups' => ['notification:read']]);

        $update = new Update(
            topics: $this->getUserTopic($userId),
            data: $payload,
            private: true,
            type: $event,
        );

        return $this->hub->publish($update);
    }
}
