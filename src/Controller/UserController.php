<?php

namespace App\Controller;

use App\Dto\PaginationDTO;
use App\Dto\UpdateUserDTO;
use App\Entity\User;
use App\Security\Voter\UserVoter;
use App\Services\UserService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/users')]
class UserController extends AbstractController
{
    public function __construct(
        private readonly UserService $userService,
    ) {}

    #[Route('', name: 'api_users_list', methods: ['GET'])]
    public function list(#[MapQueryString] PaginationDTO $pagination = new PaginationDTO()): JsonResponse
    {
        return $this->json(
            $this->userService->list($pagination),
            Response::HTTP_OK,
            [],
            ['groups' => ['user:read']]
        );
    }

    #[Route('/me', name: 'api_users_me', methods: ['GET'])]
    public function me(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json($user, Response::HTTP_OK, [], ['groups' => ['user:read']]);
    }

    #[Route('/{id}', name: 'api_users_show', methods: ['GET'], requirements: ['id' => Requirement::UUID])]
    #[IsGranted(UserVoter::VIEW, subject: 'targetUser')]
    public function show(User $targetUser): JsonResponse
    {
        return $this->json($targetUser, Response::HTTP_OK, [], ['groups' => ['user:read']]);
    }

    #[Route('/{id}', name: 'api_users_update', methods: ['PATCH'], requirements: ['id' => Requirement::UUID])]
    #[IsGranted(UserVoter::UPDATE, subject: 'targetUser')]
    public function update(User $targetUser, #[MapRequestPayload] UpdateUserDTO $dto): JsonResponse
    {
        $updated = $this->userService->update($targetUser, $dto);

        return $this->json($updated, Response::HTTP_OK, [], ['groups' => ['user:read']]);
    }

    #[Route('/{id}', name: 'api_users_delete', methods: ['DELETE'], requirements: ['id' => Requirement::UUID])]
    #[IsGranted(UserVoter::DELETE, subject: 'targetUser')]
    public function delete(User $targetUser): JsonResponse
    {
        $this->userService->delete($targetUser);

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }
}
