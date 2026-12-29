<?php

namespace App\Tests\Functional;

use App\Entity\Notification;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class NotificationApiTest extends WebTestCase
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

    public function testCreateListFilterAndUnreadCount(): void
    {
        $sender = $this->createUser('sender@example.com');
        $recipient = $this->createUser('recipient@example.com');

        $this->client->loginUser($sender, 'api');

        $this->client->jsonRequest('POST', '/api/notifications', [
            'userId' => $recipient->getId()?->toRfc4122(),
            'title' => 'New Order',
            'message' => 'Order #42 was placed.',
            'type' => 'order',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $created = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame('New Order', $created['title']);
        self::assertSame('order', $created['type']);
        self::assertFalse($created['isRead']);
        self::assertSame($recipient->getId()?->toRfc4122(), $created['userId']);

        $this->client->loginUser($recipient, 'api');

        $this->client->jsonRequest('POST', '/api/notifications', [
            'title' => 'System Alert',
            'message' => 'Scheduled maintenance tonight.',
            'type' => 'warning',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->client->request('GET', '/api/notifications/unread-count');
        self::assertResponseIsSuccessful();
        $unreadData = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame(2, $unreadData['unreadCount']);

        $this->client->request('GET', '/api/notifications?type=warning&page=1&limit=10');
        self::assertResponseIsSuccessful();
        $filtered = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame(1, $filtered['total']);
        self::assertSame(2, $filtered['unreadCount']);
        self::assertSame('System Alert', $filtered['items'][0]['title']);

        $this->client->request('GET', '/api/notifications?isRead=true');
        self::assertResponseIsSuccessful();
        $readOnly = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame(0, $readOnly['total']);
    }

    public function testMarkAsReadUpdateDeleteAndOwnershipIsolation(): void
    {
        $owner = $this->createUser('owner@example.com');
        $other = $this->createUser('other@example.com');

        $n1 = $this->createNotification($owner, 'First', 'First message', 'info');
        $n2 = $this->createNotification($owner, 'Second', 'Second message', 'alert');

        $n1Id = $n1->getId()?->toRfc4122();
        $n2Id = $n2->getId()?->toRfc4122();

        $this->client->loginUser($other, 'api');
        $this->client->request('GET', '/api/notifications/' . $n1Id);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->request('PATCH', '/api/notifications/' . $n1Id . '/read');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->request('DELETE', '/api/notifications/' . $n1Id);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->loginUser($owner, 'api');

        $this->client->request('GET', '/api/notifications/' . $n1Id);
        self::assertResponseIsSuccessful();

        $this->client->request('PATCH', '/api/notifications/' . $n1Id . '/read');
        self::assertResponseIsSuccessful();
        $marked = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertTrue($marked['isRead']);

        $this->client->jsonRequest('PATCH', '/api/notifications/' . $n2Id, [
            'title' => 'Updated Second',
            'isRead' => false,
        ]);
        self::assertResponseIsSuccessful();
        $updated = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame('Updated Second', $updated['title']);

        $this->client->request('GET', '/api/notifications/unread-count');
        $countAfterOneRead = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame(1, $countAfterOneRead['unreadCount']);

        $this->client->request('PATCH', '/api/notifications/read-all');
        self::assertResponseIsSuccessful();
        $readAll = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame(1, $readAll['markedAsRead']);
        self::assertSame(0, $readAll['unreadCount']);

        $this->client->request('DELETE', '/api/notifications/' . $n1Id);
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        $this->client->request('GET', '/api/notifications/' . $n1Id);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testValidationAndMissingRecipient(): void
    {
        $user = $this->createUser('user@example.com');
        $this->client->loginUser($user, 'api');

        $this->client->jsonRequest('POST', '/api/notifications', [
            'userId' => '01950000-0000-7000-8000-000000000000',
            'title' => 'Test',
            'message' => 'Hello',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $this->client->jsonRequest('POST', '/api/notifications', [
            'userId' => 'not-a-uuid',
            'title' => '',
            'message' => '',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    private function createUser(string $email): User
    {
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $user = (new User())
            ->setEmail($email)
            ->setRoles(['ROLE_USER']);
        $user->setPassword($hasher->hashPassword($user, 'Password123'));

        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    private function createNotification(User $user, string $title, string $message, string $type): Notification
    {
        $notification = (new Notification())
            ->setUser($user)
            ->setTitle($title)
            ->setMessage($message)
            ->setType($type);

        $this->em->persist($notification);
        $this->em->flush();

        return $notification;
    }
}
