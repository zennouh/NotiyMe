<?php

namespace App\Controller\Auth;

use App\Dto\RegisterUserDTO;
use App\Services\UserService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

class AuthController extends AbstractController
{
    public function __construct(
        private readonly UserService $userService,
    ) {}

    #[Route('/api/register', name: 'api_signup', methods: ['POST'])]
    public function signup(#[MapRequestPayload] RegisterUserDTO $dto): JsonResponse
    {
        $user = $this->userService->register($dto);

        return $this->json([
            'message' => 'User registered successfully.',
            'user' => $user,
        ], Response::HTTP_CREATED, [], ['groups' => ['user:read']]);
    }

    #[Route('/api/login', name: 'api_login', methods: ['POST'])]
    public function login(): never
    {
        throw new \LogicException('This method should not be reached.');
    }
}
