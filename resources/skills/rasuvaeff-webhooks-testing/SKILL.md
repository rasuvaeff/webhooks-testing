---
name: rasuvaeff-webhooks-testing
description: >-
  Contract checks for rasuvaeff/webhooks storages with
  rasuvaeff/webhooks-testing — StorageContract::deliveryScenarios(),
  nonceScenarios(), DeliveryStorageScenario::run(), NonceStorageScenario::run().
  Use when writing or reviewing a WebhookDeliveryStorage or NonceStorage
  implementation, when a contract scenario fails, or when wiring the scenarios
  into a Testo or PHPUnit data provider in a project that has this package
  installed.
---

# rasuvaeff/webhooks-testing

Named scenarios that tell whether a storage of `rasuvaeff/webhooks` does what
the dispatcher, the workers and the replay guard rely on. No test framework
dependency. Namespace `Rasuvaeff\WebhooksTesting\`.

## Safety rules — verify these on every change

1. **Never run the scenarios against real data.** They write and delete
   freely. Use a test database or an in-memory storage.

2. **The factory returns an EMPTY storage.** Truncate the tables or create a
   new database inside the factory — rows left by the previous scenario make
   the next one fail with a misleading report.

3. **Run them on the database you ship with.** The byte-for-byte scenarios
   pass on SQLite and PostgreSQL and fail on a MySQL or MariaDB `varchar` key
   under the default collation. A green run on SQLite says nothing about
   MySQL.

4. **Do not weaken a storage to make a scenario pass, and do not skip a
   scenario.** A failure names the step, the expected value and the storage's
   answer; fix the storage. Typical causes: a claim that changes the status;
   an outcome written without the claim token in its `WHERE`; a `WHERE`
   without the delivery id (settles the whole claim); a `save()` that writes
   the status; a release that deletes whatever lease is there.

## Wiring

```php
use Rasuvaeff\WebhooksTesting\StorageContract;

// data providers
foreach (StorageContract::deliveryScenarios() as $name => $scenario) {
    yield $name => [$scenario];
}

// test bodies
$scenario->run(fn () => new MyDeliveryStorage($this->emptyDatabase()));
$scenario->run(fn () => new MyNonceStorage($this->emptyDatabase()));
```

Testo: `#[DataProvider]` + `#[ExpectNoAssertions]`. PHPUnit: `#[DataProvider]`
+ `#[DoesNotPerformAssertions]`.

## Reading a failure

| Report | What the storage did |
|---|---|
| `getById() after markDelivered() by a worker whose lease was taken over, status: expected pending, got delivered` | wrote an outcome without checking the claim token |
| `releaseClaim() by a worker whose lease was taken over: expected false, got true` | cleared a lease that is not the caller's |
| `status after save() of a stale pending copy of a delivered delivery: expected delivered, got pending` | `save()` writes the status |
| `claimReady() of a delivery that is out of attempts and inside its backoff: expected ["d-exhausted"], got []` | dropped the `attempts >= maxAttempts` clause; such a delivery never fails |
| `getById("d-A") after saving "d-A" and "d-a", eventId: expected "evt-upper", got "evt-lower"` | the key column ignores case |
| `has("nonce-a") after add("Nonce-A"): expected false, got true` | the nonce column ignores case: a genuine request is refused as a replay |

## Not covered

Two processes claiming or adding at the same instant, the cleanup of old
rows, and the size a `last_error` may reach. Test those in the backend.
