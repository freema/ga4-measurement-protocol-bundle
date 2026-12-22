# Changelog

Notable changes to this bundle. Versions follow [Semantic Versioning](https://semver.org/).

## 1.2.2

Security and bug fix release. See [UPGRADING.md](UPGRADING.md#upgrading-to-122) for the behaviour that changes.

### Security

- The PHP session ID is no longer sent to Google. When the GA cookies were missing and a PHP session was active, the default session ID handler sent `session_id()` as the `session_id` event parameter (it was also stored in the profiler), and the default client ID handler built the client ID from its digits. Both fallbacks are removed. A `_ga_session` cookie is used only when it is numeric.

### Fixed

- With several clients configured, each one now reads the GA session cookie of its own property. They shared one session ID handler, which used the tracking ID of the client created last.
- Events of a failed `send()` are dropped instead of being sent with the next `send()`, which in a long-running worker belongs to another visitor.
- `AnalyticsClient` and `AnalyticsRegistry` implement `ResetInterface` and the registry is reset between requests (`kernel.reset`), so queued events and IDs set by hand do not leak from one request to the next.
- README: the purchase examples import the classes that exist (`Event\Ecommerce\PurchaseEvent`, `Domain\Item`) and set the currency that validation requires.
- UPGRADING: the guide described a 2.0 release that does not exist and claimed that no random client ID is generated.

### Changed

- `symfony/service-contracts` is required explicitly. It was already installed as a dependency of the Symfony components.
