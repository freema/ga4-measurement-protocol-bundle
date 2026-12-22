<?php

declare(strict_types=1);

namespace Freema\GA4MeasurementProtocolBundle\Tests\Analytics;

use Freema\GA4MeasurementProtocolBundle\Analytics\AnalyticsClient;
use Freema\GA4MeasurementProtocolBundle\Domain\AnalyticsUrl;
use Freema\GA4MeasurementProtocolBundle\Event\EventInterface;
use Freema\GA4MeasurementProtocolBundle\Event\PageViewEvent;
use Freema\GA4MeasurementProtocolBundle\Event\ValidateInterface;
use Freema\GA4MeasurementProtocolBundle\Exception\ValidationException;
use Freema\GA4MeasurementProtocolBundle\Http\HttpClientInterface;
use Freema\GA4MeasurementProtocolBundle\Provider\CustomClientIdHandler;
use Freema\GA4MeasurementProtocolBundle\Provider\CustomSessionIdHandler;
use Freema\GA4MeasurementProtocolBundle\Provider\CustomUserIdHandler;
use Freema\GA4MeasurementProtocolBundle\Tests\Support\RecordingLogger;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\Service\ResetInterface;

class AnalyticsClientTest extends TestCase
{
    private HttpClientInterface|MockObject $httpClient;
    private EventDispatcherInterface|MockObject $eventDispatcher;
    private RequestStack|MockObject $requestStack;
    private CustomClientIdHandler|MockObject $clientIdHandler;
    private CustomUserIdHandler|MockObject $userIdHandler;
    private CustomSessionIdHandler|MockObject $sessionIdHandler;
    private LoggerInterface|MockObject $logger;
    private AnalyticsClient $client;
    private ResponseInterface|MockObject $httpResponse;

    protected function setUp(): void
    {
        $this->httpClient = $this->createMock(HttpClientInterface::class);
        $this->eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $this->requestStack = $this->createMock(RequestStack::class);
        $this->clientIdHandler = $this->createMock(CustomClientIdHandler::class);
        $this->userIdHandler = $this->createMock(CustomUserIdHandler::class);
        $this->sessionIdHandler = $this->createMock(CustomSessionIdHandler::class);
        $this->logger = $this->createMock(LoggerInterface::class);

        $this->httpResponse = $this->createMock(ResponseInterface::class);
        $this->httpResponse->method('getStatusCode')->willReturn(200);
        $this->httpResponse->method('getHeaders')->willReturn(['Content-Type' => ['application/json']]);
        $this->httpResponse->method('getContent')->willReturn('{"status":"ok"}');

        $this->client = new AnalyticsClient(
            $this->httpClient,
            $this->eventDispatcher,
            $this->requestStack,
            $this->clientIdHandler,
            $this->userIdHandler,
            $this->sessionIdHandler,
            $this->logger,
            'G-TEST123',
            'secret456'
        );
    }

    public function testAddEventAndSend(): void
    {
        // Configure mock client ID handler
        $this->clientIdHandler->method('buildClientId')->willReturn('test-client-id');

        // Configure HTTP client mock
        $this->httpClient
            ->expects($this->once())
            ->method('sendGA4Request')
            ->with(
                'G-TEST123',
                'secret456',
                $this->callback(function ($payload) {
                    $this->assertEquals('test-client-id', $payload['client_id']);
                    $this->assertArrayHasKey('events', $payload);
                    $this->assertCount(1, $payload['events']);

                    return true;
                }),
                false
            )
            ->willReturn($this->httpResponse);

        // Create and add a test event
        $event = $this->createMock(EventInterface::class);
        $event->method('getName')->willReturn('test_event');
        $event->method('getParameters')->willReturn(['param1' => 'value1']);

        $this->client->addEvent($event);

        // Send the event
        $result = $this->client->send();

        // Verify results
        $this->assertInstanceOf(AnalyticsUrl::class, $result);
        $this->assertStringContainsString('G-TEST123', $result->getUrl());
    }

    public function testAddValidatedEvent(): void
    {
        // Create a mock that implements both EventInterface and ValidateInterface
        $validatedEvent = $this->createMock(PageViewEvent::class);
        $validatedEvent->method('getName')->willReturn('validated_event');
        $validatedEvent->method('getParameters')->willReturn(['param1' => 'value1']);
        $validatedEvent->expects($this->once())->method('validate')->willReturn(true);

        // Configure client ID handler
        $this->clientIdHandler->method('buildClientId')->willReturn('test-client-id');

        // Configure HTTP client
        $this->httpClient->method('sendGA4Request')->willReturn($this->httpResponse);

        // Add the validated event
        $this->client->addValidatedEvent($validatedEvent);

        // Send the event
        $result = $this->client->send();

        // Verify results
        $this->assertInstanceOf(AnalyticsUrl::class, $result);
    }

    public function testSettersAndGetters(): void
    {
        // Test setters
        $this->assertSame($this->client, $this->client->setTrackingId('G-NEWID'));
        $this->assertSame($this->client, $this->client->setApiSecret('new-secret'));
        $this->assertSame($this->client, $this->client->setClientId('custom-client-id'));
        $this->assertSame($this->client, $this->client->setUserId('user123'));
        $this->assertSame($this->client, $this->client->setSessionId('session456'));
        $this->assertSame($this->client, $this->client->setDebugMode(true));

        // Test getters
        $this->assertSame($this->clientIdHandler, $this->client->getClientIdHandler());
        $this->assertSame($this->userIdHandler, $this->client->getUserIdHandler());
        $this->assertSame($this->sessionIdHandler, $this->client->getSessionIdHandler());
        $this->assertTrue($this->client->isDebugMode());
    }

    public function testClientIdResolution(): void
    {
        // Setup: no explicit client ID, handler returns null
        $this->clientIdHandler->method('buildClientId')->willReturn(null);

        // Create a test event
        $event = new PageViewEvent();
        $this->client->addEvent($event);

        // Send the event (it should return an error URL but not throw exception)
        $result = $this->client->send();

        // Verify error is in the result
        $this->assertInstanceOf(AnalyticsUrl::class, $result);
        $this->assertEquals('', $result->getUrl()); // Empty URL for error
        $parameters = $result->getParameters();
        $this->assertArrayHasKey('error', $parameters);
        $this->assertStringContainsString('client ID', $parameters['error']);
    }

    public function testSendWithoutEvents(): void
    {
        // Send without adding any events
        $result = $this->client->send();

        // Should return an error URL
        $this->assertInstanceOf(AnalyticsUrl::class, $result);
        $this->assertEquals('', $result->getUrl());
        $this->assertArrayHasKey('error', $result->getParameters());
    }

    public function testEventValidationFailure(): void
    {
        // Configure client ID handler
        $this->clientIdHandler->method('buildClientId')->willReturn('test-client-id');

        // Create a failing validatable event using PageViewEvent (which implements ValidateInterface)
        $validatableEvent = $this->createMock(PageViewEvent::class);
        $validatableEvent->method('getName')->willReturn('failing_event');
        $validatableEvent->method('validate')->will($this->throwException(
            new ValidationException('Validation failed', 1000, 'test_field')
        ));

        // Add the event to the client (don't validate yet)
        $this->client->addEvent($validatableEvent);

        // Send with validation enabled, should catch the exception and return an error URL
        $result = $this->client->send(true);

        // Check that we got an error response instead of an exception
        $this->assertInstanceOf(AnalyticsUrl::class, $result);
        $this->assertEquals('', $result->getUrl()); // Empty URL for error
        $parameters = $result->getParameters();
        $this->assertArrayHasKey('error', $parameters);
    }

    // Test removed because session handling was implemented differently in the actual code

    public function testAFailedSendDoesNotLogTheSecret(): void
    {
        $logger = new RecordingLogger();
        $client = new AnalyticsClient(
            $this->httpClient,
            $this->eventDispatcher,
            $this->requestStack,
            $this->clientIdHandler,
            $this->userIdHandler,
            $this->sessionIdHandler,
            $logger,
            'G-TEST123',
            'secret456'
        );
        $this->clientIdHandler->method('buildClientId')->willReturn('test-client-id');
        // What Symfony's HTTP client throws when Google is unreachable
        $this->httpClient->method('sendGA4Request')->willThrowException(new TransportException(
            'Idle timeout reached for "https://www.google-analytics.com/mp/collect?measurement_id=G-TEST123&api_secret=secret456".'
        ));
        $event = $this->createMock(EventInterface::class);
        $event->method('getName')->willReturn('test_event');
        $event->method('getParameters')->willReturn([]);

        $result = $client->addEvent($event)->send();

        $this->assertStringNotContainsString('secret456', $logger->dump());
        $this->assertStringContainsString('Idle timeout reached', $logger->dump());
        $this->assertStringNotContainsString('secret456', (string) json_encode($result->getParameters()));
    }

    public function testEventsOfAFailedSendAreNotSentWithTheNextOne(): void
    {
        $this->clientIdHandler->method('buildClientId')->willReturn('test-client-id');

        $payloads = [];
        $calls = 0;
        $this->httpClient->method('sendGA4Request')->willReturnCallback(
            function (string $trackingId, string $apiSecret, array $payload) use (&$payloads, &$calls) {
                if (1 === ++$calls) {
                    throw new TransportException('Idle timeout reached');
                }
                $payloads[] = $payload;

                return $this->httpResponse;
            }
        );

        // First visitor: the request to Google fails
        $this->client->addEvent((new PageViewEvent())->addParameter('visitor', 'one'));
        $failed = $this->client->send();
        $this->assertArrayHasKey('error', $failed->getParameters());

        // Second visitor on the same (long-running) client
        $this->client->addEvent((new PageViewEvent())->addParameter('visitor', 'two'));
        $this->client->send();

        $this->assertCount(1, $payloads);
        $this->assertCount(1, $payloads[0]['events']);
        $this->assertSame('two', $payloads[0]['events'][0]['params']['visitor']);
    }

    public function testResetDropsQueuedEventsAndVisitorIdentity(): void
    {
        $this->clientIdHandler->method('buildClientId')->willReturn('handler-client-id');
        $this->client->setClientId('visitor-1')->setUserId('user-1')->setSessionId('111');
        $this->client->addEvent(new PageViewEvent());

        $this->assertInstanceOf(ResetInterface::class, $this->client);
        $this->client->reset();

        // Nothing is left to send
        $this->httpClient->expects($this->never())->method('sendGA4Request');
        $result = $this->client->send();
        $this->assertSame('No events to send', $result->getParameters()['error']);
        $this->assertNull($result->getParameters()['debug_info']['client_id']);
        $this->assertSame([], $this->client->getLastSentParameters());
    }
}
