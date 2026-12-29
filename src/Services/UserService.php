<?php

namespace App\Services;

use App\Dto\PaginationDTO;
use App\Dto\RegisterUserDTO;
use App\Dto\UpdateUserDTO;
use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class UserService
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {}

    public function register(RegisterUserDTO $dto): User
    {
        $email = trim((string) $dto->email);

        if ($this->userRepository->findOneBy(['email' => $email]) !== null) {
            throw new ConflictHttpException('Email is already registered.');
        }

        $user = new User();
        $user->setEmail($email);
        $user->setRoles(['ROLE_USER']);
        $user->setPassword($this->passwordHasher->hashPassword($user, (string) $dto->password));

        $this->userRepository->save($user);

        return $user;
    }

    /**
     * @return array{items: list<User>, total: int, page: int, limit: int}
     */
    public function list(PaginationDTO $pagination): array
    {
        $result = $this->userRepository->findPaginated($pagination->page, $pagination->limit);

        return [
            'items' => $result['items'],
            'total' => $result['total'],
            'page' => $pagination->page,
            'limit' => $pagination->limit,
        ];
    }

    public function update(User $user, UpdateUserDTO $dto): User
    {
        if ($dto->email !== null) {
            $email = trim($dto->email);
            $existing = $this->userRepository->findOneBy(['email' => $email]);
            if ($existing !== null && !$existing->getId()?->equals($user->getId())) {
                throw new ConflictHttpException('Email is already registered.');
            }
            $user->setEmail($email);
        }

        if ($dto->password !== null && $dto->password !== '') {
            $user->setPassword($this->passwordHasher->hashPassword($user, $dto->password));
        }

        $this->userRepository->save($user);

        return $user;
    }

    public function delete(User $user): void
    {
        $this->userRepository->remove($user);
    }
}
