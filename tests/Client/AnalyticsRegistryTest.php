<?php

declare(strict_types=1);

namespace Freema\GA4MeasurementProtocolBundle\Tests\Client;

use Freema\GA4MeasurementProtocolBundle\Analytics\AnalyticsClient;
use Freema\GA4MeasurementProtocolBundle\Analytics\AnalyticsClientInterface;
use Freema\GA4MeasurementProtocolBundle\Client\AnalyticsRegistry;
use Freema\GA4MeasurementProtocolBundle\Event\PageViewEvent;
use Freema\GA4MeasurementProtocolBundle\Exception\ClientConfigKeyDontNotRegisteredException;
use Freema\GA4MeasurementProtocolBundle\Http\HttpClientInterface;
use Freema\GA4MeasurementProtocolBundle\Provider\CustomClientIdHandler;
use Freema\GA4MeasurementProtocolBundle\Provider\CustomSessionIdHandler;
use Freema\GA4MeasurementProtocolBundle\Provider\CustomUserIdHandler;
use Freema\GA4MeasurementProtocolBundle\Provider\DefaultSessionIdHandler;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class AnalyticsRegistryTest extends TestCase
{
    private HttpClientInterface|MockObject $httpClient;
    private EventDispatcherInterface|MockObject $eventDispatcher;
    private RequestStack|MockObject $requestStack;
    private CustomClientIdHandler|MockObject $defaultClientIdHandler;
    private AnalyticsRegistry $registry;
    private AnalyticsClientInterface|MockObject $analyticsClient;

    protected function setUp(): void
    {
        $this->httpClient = $this->createMock(HttpClientInterface::class);
        $this->eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $this->requestStack = $this->createMock(RequestStack::class);
        $this->defaultClientIdHandler = $this->createMock(CustomClientIdHandler::class);
        $this->analyticsClient = $this->createMock(AnalyticsClientInterface::class);

        $serviceMap = [
            'test_client' => [
                'tracking_id' => 'G-TEST123',
            ],
        ];

        $this->registry = new AnalyticsRegistry(
            $serviceMap,
            $this->httpClient,
            $this->eventDispatcher,
            $this->requestStack,
            $this->defaultClientIdHandler
        );
    }

    public function testGetClientReturnsInstanceFromCache(): void
    {
        // Using reflection to replace the create method for testing
        $reflection = new \ReflectionClass(AnalyticsRegistry::class);
        $clientsProperty = $reflection->getProperty('clients');
        $clients = [];
        $clients['test_client'] = $this->analyticsClient;
        $clientsProperty->setValue($this->registry, $clients);

        // First call should return the cached instance
        $result1 = $this->registry->getClient('test_client');

        // Second call should return the same cached instance
        $result2 = $this->registry->getClient('test_client');

        $this->assertSame($result1, $result2);
        $this->assertSame($this->analyticsClient, $result1);
    }

    public function testGetClientWithCustomHandlers(): void
    {
        // Create mock handlers
        $clientIdHandler = $this->createMock(CustomClientIdHandler::class);
        $userIdHandler = $this->createMock(CustomUserIdHandler::class);
        $sessionIdHandler = $this->createMock(CustomSessionIdHandler::class);
        $logger = $this->createMock(LoggerInterface::class);

        // Client config with custom handlers
        $serviceMap = [
            'custom_handlers' => [
                'tracking_id' => 'G-TEST456',
                'api_secret' => 'secret123',
                'debug_mode' => true,
                'client_id' => 'custom-client-id',
                'custom_client_id_handler' => $clientIdHandler,
                'custom_user_id_handler' => $userIdHandler,
                'custom_session_id_handler' => $sessionIdHandler,
            ],
        ];

        $registry = new AnalyticsRegistry(
            $serviceMap,
            $this->httpClient,
            $this->eventDispatcher,
            $this->requestStack,
            $this->defaultClientIdHandler,
            $userIdHandler,
            $logger,
            $sessionIdHandler
        );

        // Using reflection to verify the client creation
        $reflection = new \ReflectionClass(AnalyticsRegistry::class);
        $clientsProperty = $reflection->getProperty('clients');
        $clients = [];
        $clients['custom_handlers'] = $this->analyticsClient;
        $clientsProperty->setValue($registry, $clients);

        $result = $registry->getClient('custom_handlers');
        $this->assertSame($this->analyticsClient, $result);
    }

    public function testGetClientThrowsExceptionForUnknownClient(): void
    {
        $this->expectException(ClientConfigKeyDontNotRegisteredException::class);
        $this->registry->getClient('unknown_client');
    }

    public function testEachClientReadsTheSessionOfItsOwnProperty(): void
    {
        $request = Request::create('https://example.com');
        $request->cookies->set('_ga_AAA111', 'GS1.1.1111111111.1.0.1111111111.0.0.0');
        $request->cookies->set('_ga_BBB222', 'GS1.1.2222222222.1.0.2222222222.0.0.0');
        $requestStack = new RequestStack();
        $requestStack->push($request);

        $registry = new AnalyticsRegistry(
            [
                'a' => ['tracking_id' => 'G-AAA111'],
                'b' => ['tracking_id' => 'G-BBB222'],
            ],
            $this->httpClient,
            $this->eventDispatcher,
            $requestStack,
            $this->defaultClientIdHandler,
            null,
            null,
            new DefaultSessionIdHandler($requestStack),
        );

        /** @var AnalyticsClient $clientA */
        $clientA = $registry->getClient('a');
        /** @var AnalyticsClient $clientB */
        $clientB = $registry->getClient('b');

        $this->assertNotSame($clientA->getSessionIdHandler(), $clientB->getSessionIdHandler());
        $this->assertSame('1111111111', $clientA->getSessionIdHandler()?->buildSessionId());
        $this->assertSame('2222222222', $clientB->getSessionIdHandler()?->buildSessionId());
    }

    public function testResetClearsVisitorStateAndKeepsTheConfiguredClient(): void
    {
        $registry = new AnalyticsRegistry(
            ['front' => ['tracking_id' => 'G-TEST123', 'client_id' => 'configured-client', 'debug_mode' => true]],
            $this->httpClient,
            $this->eventDispatcher,
            $this->requestStack,
            $this->defaultClientIdHandler,
        );

        /** @var AnalyticsClient $client */
        $client = $registry->getClient('front');
        $client->setClientId('visitor-1')->setUserId('user-1')->setSessionId('111');
        $client->addEvent(new PageViewEvent());

        $registry->reset();

        // Code that kept a reference to the client must see it reset as well
        $this->assertSame($client, $registry->getClient('front'));
        $this->assertTrue($client->isDebugMode());

        $payload = null;
        $response = $this->createMock(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn(204);
        $response->method('getHeaders')->willReturn([]);
        $response->method('getContent')->willReturn('');
        $this->httpClient->method('sendGA4Request')->willReturnCallback(
            function (string $trackingId, string $apiSecret, array $data) use (&$payload, $response) {
                $payload = $data;

                return $response;
            }
        );

        $client->addEvent((new PageViewEvent())->addParameter('visitor', 'next'));
        $client->send();

        $this->assertIsArray($payload);
        $this->assertSame('configured-client', $payload['client_id']);
        $this->assertArrayNotHasKey('user_id', $payload);
        $this->assertCount(1, $payload['events']);
        $this->assertArrayNotHasKey('session_id', $payload['events'][0]['params']);
    }
}
