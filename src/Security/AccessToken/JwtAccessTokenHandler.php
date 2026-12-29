<?php

namespace App\Security\AccessToken;

use App\Services\JwtService;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

final class JwtAccessTokenHandler implements AccessTokenHandlerInterface
{
    public function __construct(
        private readonly JwtService $jwtService,
    ) {}

    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        $payload = $this->jwtService->decodeToken($accessToken);
        if ($payload === null) {
            throw new BadCredentialsException('Invalid or expired JWT.');
        }

        $userIdentifier = $payload['sub'] ?? null;
        if (!is_string($userIdentifier) || $userIdentifier === '') {
            throw new BadCredentialsException('Invalid JWT subject.');
        }

        return new UserBadge($userIdentifier, attributes: $payload);
    }
}
