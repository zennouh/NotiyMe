<?php

namespace App\Tests\Functional;

use App\Entity\Notification;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AuthAndUserTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->em->createQuery('DELETE FROM ' . Notification::class)->execute();
        $this->em->createQuery('DELETE FROM ' . User::class)->execute();
    }

    public function testRegisterAndLoginFlow(): void
    {
        $this->client->jsonRequest('POST', '/api/register', [
            'email' => 'alice@example.com',
            'password' => 'SecretPass123',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $registerData = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame('alice@example.com', $registerData['user']['email']);
        self::assertArrayHasKey('id', $registerData['user']);
        self::assertArrayNotHasKey('password', $registerData['user']);

        $this->client->jsonRequest('POST', '/api/login', [
            'email' => 'alice@example.com',
            'password' => 'SecretPass123',
        ]);

        self::assertResponseIsSuccessful();
        $loginData = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertNotEmpty($loginData['token']);
        self::assertSame('alice@example.com', $loginData['user']['email']);
        self::assertSame($registerData['user']['id'], $loginData['user']['id']);

        $this->client->request('GET', '/api/users/me', [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $loginData['token'],
        ]);

        self::assertResponseIsSuccessful();
        $meData = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame('alice@example.com', $meData['email']);

        $this->client->request('GET', '/api/users/me', [], [], [
            'HTTP_AUTHORIZATION' => 'bearer ' . $loginData['token'],
        ]);

        self::assertResponseIsSuccessful();
    }

    public function testRegisterValidationAndDuplicateEmail(): void
    {
        $this->client->jsonRequest('POST', '/api/register', [
            'email' => 'not-an-email',
            'password' => 'short',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $validationError = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame('Validation failed.', $validationError['error']);
        self::assertArrayHasKey('email', $validationError['violations']);
        self::assertArrayHasKey('password', $validationError['violations']);

        $this->createUser('dup@example.com', 'Password123');

        $this->client->jsonRequest('POST', '/api/register', [
            'email' => 'dup@example.com',
            'password' => 'Password123',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
    }

    public function testAuthenticationErrors(): void
    {
        $this->client->request('GET', '/api/users/me');
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $this->client->request('GET', '/api/users/me', [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer invalid.jwt.token',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $this->createUser('bob@example.com', 'Password123');
        $this->client->jsonRequest('POST', '/api/login', [
            'email' => 'bob@example.com',
            'password' => 'WrongPassword',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function testUserManagementCrudAndAuthorization(): void
    {
        $alice = $this->createUser('alice@example.com', 'Password123');
        $bob = $this->createUser('bob@example.com', 'Password123');

        $this->client->loginUser($alice, 'api');

        $this->client->request('GET', '/api/users');
        self::assertResponseIsSuccessful();
        $listData = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame(2, $listData['total']);
        self::assertCount(2, $listData['items']);

        $this->client->request('GET', '/api/users/' . $bob->getId()?->toRfc4122());
        self::assertResponseIsSuccessful();

        $this->client->jsonRequest('PATCH', '/api/users/' . $bob->getId()?->toRfc4122(), [
            'email' => 'hacked@example.com',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->jsonRequest('PATCH', '/api/users/' . $alice->getId()?->toRfc4122(), [
            'email' => 'alice.updated@example.com',
        ]);
        self::assertResponseIsSuccessful();
        $updated = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame('alice.updated@example.com', $updated['email']);

        $aliceId = $alice->getId();
        $freshEm = static::getContainer()->get(EntityManagerInterface::class);
        $alice = $freshEm->find(User::class, $aliceId);
        self::assertInstanceOf(User::class, $alice);
        $this->client->loginUser($alice, 'api');

        $this->client->request('DELETE', '/api/users/' . $bob->getId()?->toRfc4122());
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->request('DELETE', '/api/users/' . $aliceId?->toRfc4122());
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        $freshEm->clear();
        self::assertNull($freshEm->getRepository(User::class)->find($aliceId));
    }

    private function createUser(string $email, string $plainPassword): User
    {
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $user = (new User())
            ->setEmail($email)
            ->setRoles(['ROLE_USER']);
        $user->setPassword($hasher->hashPassword($user, $plainPassword));

        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }
}
