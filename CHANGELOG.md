# Changelog

All notable changes to `contacts-for-laravel` are documented in this file. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

## Unreleased

## 2.2.0 - 2026-12-16

### Added

- Translation keys `contacts::errors.contact_not_found` and `unsupported_owner_key` (en, sk), shared
  with the Rust twin, which reports both cases itself.

### Changed

- `PrimaryContactConflict` and `RelationshipException` messages are translated (new keys
  `contacts::errors.primary_requires_owner`, `primary_trashed`, `unknown_relationship_kind`,
  `related_to_self`; en, sk). The English text is unchanged.

## 2.1.0 - 2026-11-11

### Added

- `Contacts::for($owner)->update()`, `->delete()` and `->setPrimary()`: owner-checked versions of the
  bare facade writes. A contact of another owner — another key, or another model type sharing the
  key — an owner-less contact, or an owner without a key is refused with the new
  `ContactNotOwned` (a `ContactException`) before anything is written or any event fires. Keys are
  compared as strings, so int, uuid and ulid owners all work. `Contacts::fake()` records the
  allowed calls as before and nothing on a refusal. `Contacts::update()`, `delete()` and
  `setPrimary()` are unchanged.
- Translation key `contacts::errors.not_owned` (en, sk).

## 2.0.0 - 2026-11-07

### Changed

- **Breaking:** requires Laravel 13; Laravel 12 is no longer supported. Upgrade the application to Laravel 13 before updating.
- Requires the 2.x releases of the Roundly packages it builds on (their Laravel 13 releases).
- Maintenance: tested on PHP 8.4, 8.5 and 8.6; the test suite runs on Pest 5.

## 1.1.2 - 2026-10-11

### Changed

- Maintenance: requires the latest roundly packages — package-toolkit `^1.3.0`, addresses `^1.0.1`,
  connections `^1.1.0`, crypto `^1.1.2`, enums `^1.1.0`; dev: testing `^1.2.1`.

## 1.1.1 - 2026-10-11

### Changed

- Maintenance: `roundly-consulting/package-toolkit-for-laravel` is now required at `^1.3` (was
  `^1.0`); the facade fix below builds on it, so `composer update` pulls it in.
- Maintenance: CI also runs the test suite against MySQL 8, alongside SQLite and PostgreSQL.

### Security

- A flat `Contacts::confirmVerification()` facade call no longer leaves the `#[SensitiveParameter]` verification token in the facade's stack frame, where error trackers that collect frame arguments could read it (`Contacts::verification()->confirm()` was never affected). Requires package-toolkit `^1.3`.

## 1.1.0 - 2026-10-06

### Added

- `HasContacts::addAddressContact(string $value, ?string $label = null, bool $primary = false)` adds
  a free-text address contact under a name that does not collide with addresses'
  `HasAddresses::addAddress()`.
- `Contacts::for($owner)->sync()` takes a raw kind as well as a `ContactType`, so a registered
  custom kind syncs as itself: `->sync('whatsapp', [...])` reconciles the owner's whatsapp contacts
  and stores every item as `whatsapp`. `Contacts::fake()->assertSynced()` takes the raw kind too.
- A publish-only migration, `update_contacts_table_with_one_primary_per_kind`, adds a partial unique
  index — one live primary per owner and kind — on PostgreSQL and SQLite, after demoting any
  duplicate live primaries (the first by position keeps the flag). Existing installs publish and run
  it: `php artisan vendor:publish --tag=contacts-migrations` then `php artisan migrate`. MySQL has
  no partial indexes and relies on the lock; owner-less contacts are not covered by the index.

### Changed

- Documentation: the `default_country_code` config comment now says what happens without a country
  code — a national number with a trunk 0 (`0900 123 456`) is rejected as an invalid phone, one
  without it is stored as its digits. Behaviour is unchanged.
- The structured address `add()` attaches (`structuredAddress()`, `addStructuredAddress()`,
  `ContactData::$address`) is now the contact's primary `Address`, so `primaryAddress()` finds it
  and `formattedAddress()` renders it — later edits to the address included — instead of falling
  back to the mirrored `value`.
- The `@internal` `ContactsManager::syncFor()` (and `ContactsFake::syncFor()`) now types its kind as
  `ContactType|string`; a host subclass overriding it must widen its parameter the same way.
- `setPrimary()` writes the primary flag with a query on the stored row (as the demotion of the
  previous primary always did): the promoted contact no longer fires Eloquent `saving` / `updated`
  model events — listen for `PrimaryContactChanged`, which now fires after the transaction commits —
  and unsaved changes on the passed copy are no longer saved by it.

### Deprecated

- `HasContacts::addAddress()` — use `addAddressContact()`; the alias is removed in 2.0. Until then a
  model using both `HasContacts` and `HasAddresses` resolves the collision with `use HasAddresses,
  HasContacts { HasAddresses::addAddress insteadof HasContacts; }`.

### Fixed

- A structured address given as an array (`structuredAddress([...])`,
  `ContactData::fromArray(['address' => [...]])`) keeps its `meta` array instead of dropping it.
- `ContactFactory` builds the model configured in `contacts.model`, so `Contact::factory()` and a
  host subclass's `factory()` create the host's model (its casts, events and observers run).
- `Contacts::setPrimary()` refuses a soft-deleted contact with `PrimaryContactConflict::trashed()`
  instead of demoting the live primary and leaving the kind without one.
- `PendingContact::structuredAddress()` no longer turns an explicitly chosen kind
  (`->type('whatsapp')`, `->type(ContactType::Custom)`) into an address: `add()` refuses it with
  `InvalidContactValue::structuredAddressOn()` whatever the call order. Only a builder with no kind
  chosen defaults to address.
- `relationsOfKind()` honours `connections.enforce_active_on_check` like the connections listing
  helpers: while it is on (the default), blocked, pending and expired relationships are left out.
  Turn the flag off to list them again.
- `Contacts::update()` honours `ContactData::$address` like `add()` does: a structured address on a
  non-address kind is refused (`InvalidContactValue::structuredAddressOn()`), a blank value becomes
  the address's render, and the contact's structured `Address` is replaced in the same transaction
  as the row, so `formattedAddress()` renders the new one. A value-only update keeps the structured
  address.
- `sync()` matches a structured-address item (blank value + `address:`) by its rendered address, so
  syncing the same address again updates the contact in place instead of deleting and re-adding it
  (new id, lost verification, cascade-trashed address and connections).
- `sync()` returns the stored primary flags when an item is flagged `isPrimary`: an earlier synced
  contact it demoted no longer comes back as primary too.
- `Contacts::fake()` checks adds and syncs like the real manager — an invalid value or a structured
  address on a non-address kind throws the same `InvalidContactValue` — and the unsaved contacts it
  returns carry what the real ones would store: the primary flag (first of a kind while
  `auto_primary` is on), the position, and for a sync the synced kind and input-order positions.
- `Contacts::verification()->request()` issues the token for the contact as stored, under a row
  lock: a copy loaded before the value changed is refreshed first, so `ContactVerificationRequested`
  carries the value the code can verify and a code sent to an old address can no longer verify a new
  one. Unsaved changes on the passed copy are no longer saved by `request()`.
- Two concurrent promotions in one owner and kind can no longer both win: `setPrimary()` — and every
  add, update, delete and sync that promotes — locks the kind group before demoting, reads the
  contact as stored, and retries once when the one-primary index refuses a primary written past the
  lock.

## 1.0.1 - 2026-10-04

### Changed

- Maintenance: `composer.json` `homepage` and `support.docs` now point to the documentation site.

### Fixed

- Slovak (`sk`) translations now ship alongside English for every language file.

## 1.0.0 - 2026-10-03

Initial public release.

### Added

- Typed contacts on any Eloquent model via the `HasContacts` trait: `addEmail()`, `addPhone()`,
  `addUrl()`, `addAddress()`, `primaryEmail()`, `primaryPhone()` and `contactsOfType()`.
- Six built-in kinds in the `ContactType` enum (email, phone, address, URL, social, custom) plus
  custom kinds registered in config, each with its own label, icon and validation rules.
- Automatic normalization and validation of every value (national phone formats included, capped
  at the 255-character column), one primary contact per kind — kept through updates, deletes and
  syncs, with the next contact promoted while `auto_primary` is on — and ordering by position.
- Soft deletes that trash a contact's structured addresses and connections with it; `restore()`
  brings them back and `forceDelete()` removes them.
- A `Contacts` facade over an injectable `ContactsManager`. `Contacts::for($owner)` returns the
  owner's contact book: fluent adds (`->email(...)->primary()->add()`, `->phone()`, `->url()`,
  `->address()`, `->structuredAddress()`, `->type()`), `add(ContactData)`, `sync()` to reconcile a
  whole set of contacts from a form, and `all()`, `ofType()`, `primary()`, `vCard()` reads. Flat
  `update()`, `setPrimary()`, `delete()`, `sharedWith()` and `validationRules()`.
- Verification by token or numeric code through `Contacts::verification()->request()` /
  `->confirm()` (or `$contact->requestVerification()` / `confirmVerification()`), plus
  `->markVerified()` for out-of-band checks. Only a hash is stored; delivery is left to your own
  mail or SMS listener. Each token survives `verification.max_attempts` wrong guesses (default 5,
  counted in the database) before it is voided with `VerificationAttemptsExceeded`, and changing a
  contact's value or kind drops its verification and any pending token.
- Reusable validation on the normalized value: the `ValidContactValue` rule, `ContactType::rules()`
  and `Contacts::validationRules()` for repeatable contact lists, which checks each value against
  the kind its entry declares.
- Query scopes (`forOwner()`, `ofType()`, `primary()`, `verified()`, `search()`, `ordered()`, …)
  and events for every write (`ContactAdded`, `ContactVerified`, `PrimaryContactChanged`, …).
- The opt-in `RoutesNotificationsViaContacts` trait routes mail, Vonage and Twilio notifications to
  the owner's primary contacts.
- vCard 3.0 export for an owner (`Contacts::for($user)->vCard()`) or a single contact (`toVCard()`).
- Structured postal addresses and contact-to-contact relationships through the addresses and
  connections companion packages (`addStructuredAddress()`, `relateTo()`, `Contacts::sharedWith()`).
- `Contacts::fake()` (`ContactsFake`, a `ContactsManager` subtype, so injected managers get it too)
  records every write — including the `HasContacts` trait and `Contact` verification methods —
  and writes nothing, not even a structured address. Asserts: `assertAdded`, `assertSynced`,
  `assertUpdated`, `assertDeleted`, `assertPrimarySet`, `assertVerified`,
  `assertVerificationRequested`, `assertVerificationConfirmed`, each with an `assertNothing*` /
  `assertNo*` counterpart. Model factory states and Pest expectations such as
  `toHavePrimaryEmail()` round out the test kit.
- `ContactData` carries an optional structured `address`; `$user->contactBook()` returns the same
  book as `Contacts::for($user)`.
