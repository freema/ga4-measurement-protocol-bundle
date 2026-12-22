<?php

declare(strict_types=1);

namespace Freema\GA4MeasurementProtocolBundle\Tests\Provider;

use Freema\GA4MeasurementProtocolBundle\Provider\DefaultClientIdHandler;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

class DefaultClientIdHandlerTest extends TestCase
{
    public function testBuildClientIdFromCookie(): void
    {
        $request = Request::create('https://example.com');
        $request->cookies->set('_ga', 'GA1.2.1234567890.1234567890');

        $requestStack = new RequestStack();
        $requestStack->push($request);

        $handler = new DefaultClientIdHandler($requestStack);

        $clientId = $handler->buildClientId();

        $this->assertEquals('1234567890.1234567890', $clientId);
    }

    public function testThePhpSessionIdIsNotUsedToBuildTheClientId(): void
    {
        $request = Request::create('https://example.com');
        // No _ga cookie set

        $requestStack = new RequestStack();
        $requestStack->push($request);

        // Digits only, so that any part of it would be recognisable in the result
        @session_id('9876501234987650123498765012');
        @session_start();
        $phpSessionId = session_id();

        $handler = new DefaultClientIdHandler($requestStack);
        $clientId = $handler->buildClientId();

        @session_write_close();

        $this->assertSame('9876501234987650123498765012', $phpSessionId);
        $this->assertNotNull($clientId);
        $this->assertStringNotContainsString('9876501234', $clientId);
    }

    public function testBuildClientIdWithoutRequest(): void
    {
        $requestStack = new RequestStack();
        // No request pushed to stack

        $handler = new DefaultClientIdHandler($requestStack);

        $clientId = $handler->buildClientId();

        $this->assertNull($clientId);
    }

    public function testBuildClientIdWithEmptyCookie(): void
    {
        $request = Request::create('https://example.com');
        $request->cookies->set('_ga', '');

        $requestStack = new RequestStack();
        $requestStack->push($request);

        $handler = new DefaultClientIdHandler($requestStack);

        $clientId = $handler->buildClientId();

        // Should generate a client ID in the format of UUID-like string
        $this->assertNotNull($clientId);
        $this->assertMatchesRegularExpression('/[0-9a-f]{4}[0-9a-f]{4}\.[0-9a-f]{4}[0-9a-f]{4}/', $clientId);
    }
}
