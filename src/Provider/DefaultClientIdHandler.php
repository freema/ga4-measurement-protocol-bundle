<?php

declare(strict_types=1);

namespace Freema\GA4MeasurementProtocolBundle\Provider;

use Symfony\Component\HttpFoundation\RequestStack;

class DefaultClientIdHandler implements CustomClientIdHandler
{
    public function __construct(
        private readonly RequestStack $requestStack,
    ) {
    }

    public function buildClientId(): ?string
    {
        $request = $this->requestStack->getMainRequest();
        if (!$request) {
            return null;
        }

        if ($request->cookies->has('_ga')) {
            $gaCookie = $request->cookies->get('_ga');
            $gaCookie = (string) $gaCookie;
            $parts = explode('.', $gaCookie);

            // GA cookie format is typically GA1.2.XXXXXXXXXX.YYYYYYYYYY
            // We need the last two parts to form the client ID
            if (count($parts) >= 3) {
                return $parts[count($parts) - 2].'.'.$parts[count($parts) - 1];
            }
        }

        // The PHP session ID is deliberately not used as a fallback: it is a
        // login credential and no part of it may be sent to Google.

        // No usable _ga cookie: generate a random client ID
        return sprintf(
            '%04x%04x.%04x%04x',
            mt_rand(0, 0xFFFF),
            mt_rand(0, 0xFFFF),
            mt_rand(0, 0xFFFF),
            mt_rand(0, 0xFFFF)
        );
    }
}
