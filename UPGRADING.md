# Upgrading Guide

This document describes breaking changes and how to upgrade from one version to another.

## Upgrading to 1.2.2

1.2.2 is a security and bug fix release. Nothing changes in the public API, but three behaviours do:

- **The PHP session ID is no longer sent to Google.** Up to 1.2.1 the default handlers used `session_id()` when the GA cookies were missing: as the `session_id` event parameter, and its digits as the client ID. Now no `session_id` is sent in that case and the client ID is random. If you relied on the fallback to group events into a session, pass a numeric GA session ID with `setSessionId()` or a custom session ID handler.
- **Events of a failed `send()` are dropped.** They used to stay in the queue and were sent with the next `send()`, in a long-running worker under another visitor's identity. Add the events again if you want to retry.
- **Clients are reset between requests.** A client ID, user ID or session ID set with `setClientId()`, `setUserId()` or `setSessionId()` no longer survives into the next request of a long-running process. A `client_id` from the configuration is kept.

## Upgrading from the legacy `AnalyticsGA4` API (0.x) to the event-based API (1.x)

The 1.x releases use an event-based architecture. This is a significant departure from the legacy API. There is no 2.0 release; earlier versions of this guide called the event-based API "v2.0".

### Key Changes

1. **Event-Based Architecture**
   - Events are now separate objects that encapsulate their data
   - The API has been simplified to `addEvent()` and `send()`
   - No more setting properties on the analytics client directly

2. **Registry Changes**
   - `AnalyticsRegistryInterface::getAnalytics()` has been replaced with `getClient()`
   - Return type is now `AnalyticsClientInterface` instead of `AnalyticsGA4`

3. **Client ID Handling**
   - The default handler reads the `_ga` cookie and falls back to a random client ID for the request when the cookie is missing
   - An exception is raised only when a custom client ID handler returns no client ID

4. **No more Br33f dependency**
   - Removed dependency on the Br33f library

### Upgrading Your Code

#### Using the New API

**Before**:
```php
$analytics = $analyticsRegistry->getAnalytics('front');
$analytics->setDocumentPath('/your-page-path');
$analytics->setDocumentTitle('Your Page Title');
$analytics->sendPageview();
```

**After**:
```php
$analytics = $analyticsRegistry->getClient('front');

$pageViewEvent = new PageViewEvent();
$pageViewEvent->setDocumentPath('/your-page-path');
$pageViewEvent->setDocumentTitle('Your Page Title');

$analytics->addEvent($pageViewEvent);
$analytics->send();
```

#### Ecommerce Tracking

**Before**:
```php
$analytics = $analyticsRegistry->getAnalytics('front');
$analytics->setProductActionToPurchase();
$analytics->setTransactionId($order->getId());
$analytics->setRevenue($order->getTotal());

foreach ($order->getItems() as $item) {
    $analytics->addProduct([
        'sku' => $item->getSku(),
        'name' => $item->getName(),
        'price' => $item->getPrice(),
        'quantity' => $item->getQuantity(),
    ]);
}

$analytics->sendEvent();
```

**After**:
```php
$analytics = $analyticsRegistry->getClient('front');

$purchaseEvent = new PurchaseEvent();
$purchaseEvent->setTransactionId($order->getId());
$purchaseEvent->setValue($order->getTotal());
$purchaseEvent->setCurrency('EUR');

foreach ($order->getItems() as $item) {
    $product = new Item();
    $product->setItemId($item->getSku());
    $product->setItemName($item->getName());
    $product->setPrice($item->getPrice());
    $product->setQuantity($item->getQuantity());
    
    $purchaseEvent->addItem($product);
}

$analytics->addEvent($purchaseEvent);
$analytics->send();
```

#### Custom Parameters

**Before**:
```php
$analytics->addCustomParameter('category', 'user_engagement');
$analytics->addCustomParameter('action', 'click');
```

**After**:
```php
$event->addParameter('category', 'user_engagement');
$event->addParameter('action', 'click');
```

### Client ID Management

The default handler never fails: without a `_ga` cookie it generates a random client ID, and GA4 then counts the visitor as a new user on every request. To keep visitors stable, make a client ID available by:

1. Setting it manually: `$analytics->setClientId('your-client-id')`
2. Configuring it in YAML: `client_id: 'your-client-id'`
3. Implementing a custom client ID handler that reliably returns a client ID
4. Ensuring cookies are properly configured for the default handler

If a custom client ID handler returns nothing, `send()` does not throw: it logs the error and returns an `AnalyticsUrl` with an `error` parameter.

## Additional Resources

For more detailed information on using the new API, refer to the [README.md](README.md) file.