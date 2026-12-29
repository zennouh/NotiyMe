<?php

namespace App\Security\Authentication;

use App\Entity\User;
use App\Services\JwtService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationSuccessHandlerInterface;

class LoginSuccessHandler implements AuthenticationSuccessHandlerInterface
{
    public function __construct(
        private readonly JwtService $jwtService,
    ) {}

    public function onAuthenticationSuccess(
        Request $request,
        TokenInterface $token,
        ?string $firewallName = null,
    ): ?Response {
        $user = $token->getUser();

        if (!$user instanceof UserInterface) {
            return new JsonResponse(
                ['message' => 'Authenticated user not found.'],
                Response::HTTP_UNAUTHORIZED
            );
        }

        $jwt = $this->jwtService->generateToken([
            'sub' => $user->getUserIdentifier(),
            'roles' => $user->getRoles(),
        ]);

        $userData = [
            'email' => $user->getUserIdentifier(),
            'roles' => $user->getRoles(),
        ];

        if ($user instanceof User && $user->getId() !== null) {
            $userData['id'] = $user->getId()->toRfc4122();
        }

        return new JsonResponse([
            'message' => 'Login successful.',
            'token' => $jwt,
            'user' => $userData,
        ], Response::HTTP_OK);
    }
}
