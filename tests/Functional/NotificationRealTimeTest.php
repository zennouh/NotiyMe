<?php

namespace App\Tests\Functional;

use App\Entity\Notification;
use App\Entity\User;
use App\Message\PublishNotificationEventMessage;
use Doctrine\ORM\EntityManagerInterface;
use Lcobucci\JWT\Encoding\JoseEncoder;
use Lcobucci\JWT\Token\Parser;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class NotificationRealTimeTest extends WebTestCase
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

    public function testAsyncMessengerQueuesAndPublishesToMercure(): void
    {
        $user = $this->createUser('realtime@example.com');
        $userId = $user->getId()?->toRfc4122();
        $this->client->loginUser($user, 'api');
        $this->client->disableReboot();

        $capturedRequests = [];
        /** @var MockHttpClient $mockHttpClient */
        $mockHttpClient = static::getContainer()->get('test.mercure.http_client');
        $mockHttpClient->setResponseFactory(static function (string $method, string $url, array $options) use (&$capturedRequests): MockResponse {
            $capturedRequests[] = [
                'method' => $method,
                'url' => $url,
                'options' => $options,
            ];

            return new MockResponse('urn:uuid:mercure-event-' . count($capturedRequests));
        });

        $this->client->jsonRequest('POST', '/api/notifications', [
            'title' => 'Live Event',
            'message' => 'Published via Messenger and Mercure.',
            'type' => 'info',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $created = json_decode((string) $this->client->getResponse()->getContent(), true);

        self::assertQueuedMessageCount(1, 'async', PublishNotificationEventMessage::class);
        $handled = self::consumeQueuedMessages('async');
        self::assertSame(1, $handled);

        self::assertCount(1, $capturedRequests);
        self::assertSame('POST', $capturedRequests[0]['method']);
        parse_str($capturedRequests[0]['options']['body'], $formBody);
        self::assertSame('/users/' . $userId . '/notifications', $formBody['topic']);
        self::assertSame('on', $formBody['private']);
        self::assertSame('notification.created', $formBody['type']);

        $publishedPayload = json_decode($formBody['data'], true);
        self::assertSame('notification.created', $publishedPayload['event']);
        self::assertSame(1, $publishedPayload['unreadCount']);
        self::assertSame($created['id'], $publishedPayload['notificationId']);
        self::assertSame('Live Event', $publishedPayload['notification']['title']);

        $this->client->request('PATCH', '/api/notifications/' . $created['id'] . '/read');
        self::assertResponseIsSuccessful();

        self::assertQueuedMessageCount(1, 'async', PublishNotificationEventMessage::class);
        self::consumeQueuedMessages('async');

        self::assertCount(2, $capturedRequests);
        parse_str($capturedRequests[1]['options']['body'], $readFormBody);
        self::assertSame('notification.read', $readFormBody['type']);
        $readPayload = json_decode($readFormBody['data'], true);
        self::assertSame(0, $readPayload['unreadCount']);
        self::assertTrue($readPayload['notification']['isRead']);
    }

    public function testMercureSubscriberTokenEndpoint(): void
    {
        $user = $this->createUser('subscriber@example.com');
        $userId = $user->getId()?->toRfc4122();
        $this->client->loginUser($user, 'api');

        $this->client->request('GET', '/api/mercure/token');
        self::assertResponseIsSuccessful();

        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame('http://localhost:3000/.well-known/mercure', $data['hubUrl']);
        self::assertSame('/users/' . $userId . '/notifications', $data['topic']);
        self::assertNotEmpty($data['token']);

        $parser = new Parser(new JoseEncoder());
        $parsedToken = $parser->parse($data['token']);
        $claims = $parsedToken->claims()->all();

        self::assertSame($userId, $claims['sub']);
        self::assertArrayHasKey('authorization_details', $claims);
        self::assertSame(['subscribe'], $claims['authorization_details'][0]['actions']);
        self::assertSame([['match' => '/users/' . $userId . '/notifications']], $claims['authorization_details'][0]['topics']);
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
}
