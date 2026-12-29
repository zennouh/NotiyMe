<?php

namespace App\Controller;

use App\Dto\CreateNotificationDTO;
use App\Dto\NotificationFilterDTO;
use App\Dto\UpdateNotificationDTO;
use App\Entity\Notification;
use App\Entity\User;
use App\Security\Voter\NotificationVoter;
use App\Services\NotificationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/notifications')]
class NotificationController extends AbstractController
{
    public function __construct(
        private readonly NotificationService $notificationService,
    ) {}

    #[Route('', name: 'api_notifications_create', methods: ['POST'])]
    public function create(
        #[CurrentUser] User $user,
        #[MapRequestPayload] CreateNotificationDTO $dto,
    ): JsonResponse {
        $notification = $this->notificationService->send($user, $dto);

        return $this->json($notification, Response::HTTP_CREATED, [], ['groups' => ['notification:read']]);
    }

    #[Route('', name: 'api_notifications_list', methods: ['GET'])]
    public function list(
        #[CurrentUser] User $user,
        #[MapQueryString] NotificationFilterDTO $filter = new NotificationFilterDTO(),
    ): JsonResponse {
        return $this->json(
            $this->notificationService->listForUser($user, $filter),
            Response::HTTP_OK,
            [],
            ['groups' => ['notification:read']]
        );
    }

    #[Route('/unread-count', name: 'api_notifications_unread_count', methods: ['GET'])]
    public function unreadCount(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json([
            'unreadCount' => $this->notificationService->countUnread($user),
        ]);
    }

    #[Route('/read-all', name: 'api_notifications_read_all', methods: ['PATCH'])]
    public function markAllAsRead(#[CurrentUser] User $user): JsonResponse
    {
        $markedCount = $this->notificationService->markAllAsRead($user);

        return $this->json([
            'markedAsRead' => $markedCount,
            'unreadCount' => 0,
        ]);
    }

    #[Route('/{id}', name: 'api_notifications_show', methods: ['GET'], requirements: ['id' => Requirement::UUID])]
    #[IsGranted(NotificationVoter::VIEW, subject: 'notification')]
    public function show(Notification $notification): JsonResponse
    {
        return $this->json($notification, Response::HTTP_OK, [], ['groups' => ['notification:read']]);
    }

    #[Route('/{id}', name: 'api_notifications_update', methods: ['PATCH'], requirements: ['id' => Requirement::UUID])]
    #[IsGranted(NotificationVoter::UPDATE, subject: 'notification')]
    public function update(
        Notification $notification,
        #[MapRequestPayload] UpdateNotificationDTO $dto,
    ): JsonResponse {
        $updated = $this->notificationService->update($notification, $dto);

        return $this->json($updated, Response::HTTP_OK, [], ['groups' => ['notification:read']]);
    }

    #[Route('/{id}/read', name: 'api_notifications_mark_read', methods: ['PATCH'], requirements: ['id' => Requirement::UUID])]
    #[IsGranted(NotificationVoter::UPDATE, subject: 'notification')]
    public function markAsRead(Notification $notification): JsonResponse
    {
        $updated = $this->notificationService->markAsRead($notification);

        return $this->json($updated, Response::HTTP_OK, [], ['groups' => ['notification:read']]);
    }

    #[Route('/{id}', name: 'api_notifications_delete', methods: ['DELETE'], requirements: ['id' => Requirement::UUID])]
    #[IsGranted(NotificationVoter::DELETE, subject: 'notification')]
    public function delete(Notification $notification): JsonResponse
    {
        $this->notificationService->delete($notification);

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }
}
