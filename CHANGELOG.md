# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 1.0.0 — 2026-12-27

No API change since 0.5.0: this release starts the SemVer promise.

- **Changed:** requires `rasuvaeff/context` ^1.0.

## 0.5.0 — 2026-11-27

- **Fixed:** `ContextMiddleware` cancels the request controller also when
  preparing the request throws (baggage decoding, `correlationIdGenerator`,
  `correlationIdResolver`, attribute assignment); before, every such failure
  left the request context attached to a long-lived `parent`. The original
  exception propagates unchanged; a context exception thrown there is mapped
  by `responseFactory` like one from the handler (#26).
- **Fixed:** `ContextMiddleware` no longer calls the handler for a request
  context that is already cancelled or expired (a terminated `parent`, a zero
  or negative budget). With a `responseFactory` the request is answered with
  `cancelledStatus` / `expiredStatus`; without one the
  `ContextCancelledException` / `ContextExpiredException` propagates before
  the handler runs (#27).
- **Changed (tests):** the budget-header dataset feeds raw header values to
  the middleware through a request double: nyholm/psr7 1.8.3 rejects a
  trailing newline in `withHeader()`.

## 0.4.1 — 2026-11-22

- **Changed:** PHP 8.6 is supported: the `php` constraint is widened to
  `8.3 - 8.6` (#23). CI runs PHP 8.6 as a regular matrix entry; the
  backward-compatibility job runs on PHP 8.5.

## 0.4.0 — 2026-11-20

- Added: `ContextClient(maxTimeout:)` caps Guzzle's `timeout`/`connect_timeout`
  at a stricter limit of the client; the default (the full budget) is unchanged (#13).
- Added: `ContextMiddleware(correlationIdResolver:, correlationResponseHeader:)`
  — take the correlation id from the application and echo it on the response (#14).
- Added: `ContextMiddleware(parent:)` derives every request context from a
  given context, e.g. a server's shutdown context (#15).
- Added: `PreflightClient(expireTransportFailures:)` maps a client exception
  after the deadline to `ContextExpiredException` (opt-in), and
  `PreflightClient::withContext()` reuses the configuration for another
  context (#16).
- Changed: the budget header is read by `rasuvaeff/context`'s
  `WireCodec::budgetFromWire()`, the one rule shared with `WireCodec::decode()`;
  it now also accepts leading zeros (`"007"`), nothing previously accepted is
  rejected (#17).
- Changed: `ContextMiddleware` rejects an `expiredStatus`/`cancelledStatus`
  outside 100–599 in the constructor instead of on first use (#19).
- Adapters use `Context::budgetMs()` and `WireCodec::encodeValues()`/`decodeValues()`;
  baggage values now live on the request context itself instead of a derived child.
- Tests use the core `Rasuvaeff\Context\Testing` clocks; new property tests for
  `CorrelationId::isValid()` (accept ⇔ charset) and the budget header (#20).
- Requires `rasuvaeff/context` ^0.5.

## 0.3.1 — 2026-11-20

- Fixed: an outgoing `baggage` header already over 8192 bytes is passed through unchanged instead of losing the members of other propagators; nothing is added to it (#18).
- Fixed: a numeric baggage key (`'1'` arrives as an int array key) no longer throws `TypeError` in the outgoing merge (refs rasuvaeff/context#22). Still installs with `rasuvaeff/context` ^0.3.
- Docs: the internal `Baggage` docblocks now match the code: the 180-member limit bounds only what is added (#18).
- Mutation testing now counts code the tests execute but do not name in `#[Covers]` (`infection --threads=max --with-uncovered`); the `PublicVisibility` mutator is off and default values in parameter lists are ignored. No `src/` changes.

## 0.3.0 — 2026-10-15

- Added: request-scoped values cross services in the W3C `baggage` header through a `rasuvaeff/context` `WireCodec` (#9). `ContextMiddleware(wireCodec:)` reads allow-listed values (invalid ones dropped, never thrown); `PreflightClient`/`ContextClient` (`wireCodec:`) append the context's values, keeping members already present and never overriding a key; percent-encoding and the 8192-byte / 180-member limits. Outgoing baggage is opt-in per client instance — never configure it on a client that calls a third party.
- Requires `rasuvaeff/context` ^0.3.
- CI: property regression corpus is cached between runs.

## 0.2.2 — 2026-10-15

- Allow `rasuvaeff/context` ^0.3, so the package installs next to context 0.3. No code changes: nothing used here changed in 0.3 (all additions).

## 0.2.1 — 2026-10-15

- Fixed: a deadline passing inside `ContextClient::send()` could send the
  request with `timeout => 0`, which curl treats as no timeout;
  `PreflightClient` could send a budget header of `0`. Both now read the
  budget before the final check and throw `ContextExpiredException` instead
  (#6).
- Docs: `Limitations` section in both READMEs.

## 0.2.0 — 2026-10-11

- **Deadline propagation** (#1): `ContextMiddleware` accepts an optional
  `deadlineHeader`; an incoming budget in whole milliseconds (1–999999999)
  shortens the configured timeout, a longer or malformed value is ignored.
  `PreflightClient` and `ContextClient` take `deadlineHeader` and send the
  remaining budget downstream.
- **BC — correlation ids** (#2): `CorrelationId` now validates its value
  (1–128 characters of `A-Z a-z 0-9 . _ : -`), adds `isValid()` and
  `generate()`. `ContextMiddleware` generates an id when the header is
  missing or invalid (injectable `correlationIdGenerator`), so every request
  has one, and stores it in the context. Both clients take
  `correlationHeader` to forward it; an explicit header on the request wins.
- **Exception mapping** (#3): with an optional `responseFactory`,
  `ContextMiddleware` turns `ContextExpiredException` into `expiredStatus`
  (504) and `ContextCancelledException` into `cancelledStatus` (499); off by
  default. Adds `psr/http-factory` to the requirements.
- **BC — `ContextClient`** (#4): rejects an object without a Guzzle-compatible
  `request()` method at construction; sends the body as its stream and keeps
  the protocol version; sets `http_errors => false`, so 4xx/5xx responses are
  returned like PSR-18; a transport failure after the budget ran out becomes
  `ContextExpiredException` with the transport exception as `previous`.
- Requires `rasuvaeff/context` ^0.2. Package brought up to the monorepo
  template (`@api`, `#[Covers]`, missing repository files, `README.ru.md`,
  release workflow, runnable example).

## 0.1.0 — 2026-10-10

- Added PSR-15 request context middleware, PSR-18 preflight checks, and the
  explicit Guzzle-compatible `ContextClient` adapter.
