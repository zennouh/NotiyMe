<?php

namespace App\Controller;

use App\Entity\User;
use App\Services\NotificationPublisher;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Jwt\Grant;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/mercure')]
class MercureController extends AbstractController
{
    public function __construct(
        private readonly HubInterface $hub,
        private readonly NotificationPublisher $notificationPublisher,
    ) {}

    #[Route('/token', name: 'api_mercure_token', methods: ['GET'])]
    public function token(#[CurrentUser] User $user): JsonResponse
    {
        $factory = $this->hub->getFactory();
        if ($factory === null) {
            throw new ServiceUnavailableHttpException(null, 'Mercure token factory is not configured.');
        }

        $userId = $user->getId()?->toRfc4122();
        if ($userId === null) {
            throw new ServiceUnavailableHttpException(null, 'User identifier is missing.');
        }

        $topic = $this->notificationPublisher->getUserTopic($userId);
        $token = $factory->create(
            [new Grant([Grant::ACTION_SUBSCRIBE], [$topic])],
            ['sub' => $userId]
        );

        return $this->json([
            'hubUrl' => $this->hub->getPublicUrl(),
            'topic' => $topic,
            'token' => $token,
        ], Response::HTTP_OK);
    }
}
