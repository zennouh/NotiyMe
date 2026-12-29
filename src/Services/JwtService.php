<?php

namespace App\Services;

use DomainException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use UnexpectedValueException;

class JwtService
{
    private const ALGORITHM = 'HS256';

    public function __construct(
        #[Autowire('%env(string:JWT_SECRET)%')]
        private readonly string $secret,
        #[Autowire('%env(int:JWT_TTL)%')]
        private readonly int $defaultExpiration,
    ) {
        if ($this->secret === '') {
            throw new \InvalidArgumentException('JWT secret cannot be empty.');
        }

        if ($this->defaultExpiration <= 0) {
            throw new \InvalidArgumentException('JWT default expiration must be positive.');
        }
    }

    public function generateToken(array $payload, ?int $expiration = null): string
    {
        $ttl = $expiration ?? $this->defaultExpiration;

        if ($ttl <= 0) {
            throw new \InvalidArgumentException('JWT expiration must be positive.');
        }

        if (!isset($payload['sub']) || !is_string($payload['sub']) || $payload['sub'] === '') {
            throw new \InvalidArgumentException('JWT subject (sub) must be a non-empty string.');
        }

        $now = time();
        $payload['iat'] = $now;
        $payload['exp'] = $now + $ttl;

        return JWT::encode($payload, $this->secret, self::ALGORITHM);
    }

    public function decodeToken(string $token): ?array
    {
        try {
            $payload = JWT::decode($token, new Key($this->secret, self::ALGORITHM));

            return (array) $payload;
        } catch (UnexpectedValueException | DomainException | \InvalidArgumentException) {
            return null;
        }
    }

    public function extractToken(string $header): string
    {
        if (!preg_match('/^Bearer\s+(\S+)$/i', trim($header), $matches)) {
            throw new AuthenticationException('Invalid authorization header.');
        }

        return $matches[1];
    }
}
