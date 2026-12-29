<?php

namespace App\Services;

use App\Dto\CreateNotificationDTO;
use App\Dto\NotificationFilterDTO;
use App\Dto\UpdateNotificationDTO;
use App\Entity\Notification;
use App\Entity\User;
use App\Message\PublishNotificationEventMessage;
use App\Repository\NotificationRepository;
use App\Repository\UserRepository;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;

class NotificationService
{
    public function __construct(
        private readonly NotificationRepository $notificationRepository,
        private readonly UserRepository $userRepository,
        private readonly MessageBusInterface $messageBus,
    ) {}

    public function send(User $sender, CreateNotificationDTO $dto): Notification
    {
        $recipient = $dto->userId !== null
            ? $this->userRepository->find(Uuid::fromString($dto->userId))
            : $sender;

        if ($recipient === null) {
            throw new NotFoundHttpException('Recipient user not found.');
        }

        $notification = (new Notification())
            ->setTitle(trim((string) $dto->title))
            ->setMessage(trim((string) $dto->message))
            ->setType(trim($dto->type))
            ->setIsRead(false)
            ->setUser($recipient);

        $this->notificationRepository->save($notification);

        $this->dispatchEvent(
            'notification.created',
            $recipient,
            $notification->getId()?->toRfc4122()
        );

        return $notification;
    }

    /**
     * @return array{items: list<Notification>, total: int, unreadCount: int, page: int, limit: int}
     */
    public function listForUser(User $user, NotificationFilterDTO $filter): array
    {
        $result = $this->notificationRepository->findPaginatedByUser(
            $user,
            $filter->isRead,
            $filter->type,
            $filter->page,
            $filter->limit,
        );

        return [
            'items' => $result['items'],
            'total' => $result['total'],
            'unreadCount' => $this->notificationRepository->countUnreadByUser($user),
            'page' => $filter->page,
            'limit' => $filter->limit,
        ];
    }

    public function countUnread(User $user): int
    {
        return $this->notificationRepository->countUnreadByUser($user);
    }

    public function update(Notification $notification, UpdateNotificationDTO $dto): Notification
    {
        if ($dto->title !== null) {
            $notification->setTitle(trim($dto->title));
        }

        if ($dto->message !== null) {
            $notification->setMessage(trim($dto->message));
        }

        if ($dto->type !== null) {
            $notification->setType(trim($dto->type));
        }

        if ($dto->isRead !== null) {
            $notification->setIsRead($dto->isRead);
        }

        $this->notificationRepository->save($notification);

        if ($notification->getUser() !== null) {
            $this->dispatchEvent(
                'notification.updated',
                $notification->getUser(),
                $notification->getId()?->toRfc4122()
            );
        }

        return $notification;
    }

    public function markAsRead(Notification $notification): Notification
    {
        if (!$notification->isRead()) {
            $notification->setIsRead(true);
            $this->notificationRepository->save($notification);

            if ($notification->getUser() !== null) {
                $this->dispatchEvent(
                    'notification.read',
                    $notification->getUser(),
                    $notification->getId()?->toRfc4122()
                );
            }
        }

        return $notification;
    }

    public function markAllAsRead(User $user): int
    {
        $updated = $this->notificationRepository->markAllAsReadByUser($user);

        if ($updated > 0) {
            $this->dispatchEvent('notification.read_all', $user);
        }

        return $updated;
    }

    public function delete(Notification $notification): void
    {
        $owner = $notification->getUser();
        $notificationId = $notification->getId()?->toRfc4122();

        $this->notificationRepository->remove($notification);

        if ($owner !== null) {
            $this->dispatchEvent('notification.deleted', $owner, $notificationId);
        }
    }

    private function dispatchEvent(string $event, User $user, ?string $notificationId = null): void
    {
        $userId = $user->getId()?->toRfc4122();
        if ($userId === null) {
            return;
        }

        $this->messageBus->dispatch(
            new PublishNotificationEventMessage($event, $userId, $notificationId)
        );
    }
}
