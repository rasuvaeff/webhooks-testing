# rasuvaeff/webhooks-testing

[![Stable Version](https://poser.pugx.org/rasuvaeff/webhooks-testing/v/stable)](https://packagist.org/packages/rasuvaeff/webhooks-testing)
[![Total Downloads](https://poser.pugx.org/rasuvaeff/webhooks-testing/downloads)](https://packagist.org/packages/rasuvaeff/webhooks-testing)
[![Build](https://github.com/rasuvaeff/webhooks-testing/actions/workflows/build.yml/badge.svg)](https://github.com/rasuvaeff/webhooks-testing/actions)
[![Static analysis](https://github.com/rasuvaeff/webhooks-testing/actions/workflows/static-analysis.yml/badge.svg)](https://github.com/rasuvaeff/webhooks-testing/actions)
[![Psalm Level](https://shepherd.dev/github/rasuvaeff/webhooks-testing/level.svg)](https://shepherd.dev/github/rasuvaeff/webhooks-testing)
[![License](https://poser.pugx.org/rasuvaeff/webhooks-testing/license)](https://packagist.org/packages/rasuvaeff/webhooks-testing)

[Русская версия](README.ru.md)

Contract checks for storages of [`rasuvaeff/webhooks`](https://github.com/rasuvaeff/webhooks):
42 named scenarios for `WebhookDeliveryStorage` and 6 for `NonceStorage` that
tell whether your implementation does what the dispatcher, the workers and
the replay guard rely on. No test framework is required.

> Using an AI coding assistant? [llms.txt](llms.txt) has a compact API reference you can use.

## Requirements

- PHP 8.3+
- `rasuvaeff/webhooks` ^0.1

## Installation

```bash
composer require --dev rasuvaeff/webhooks-testing
```

## Usage

A scenario takes a factory of an **empty** storage and throws
`ContractViolationException` when the storage answers differently from what the
contract says. Feed the scenarios to a data provider.

Testo:

```php
use Rasuvaeff\WebhooksTesting\DeliveryStorageScenario;
use Rasuvaeff\WebhooksTesting\NonceStorageScenario;
use Rasuvaeff\WebhooksTesting\StorageContract;
use Testo\Assert\ExpectNoAssertions;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
final class MyStoragesContractTest
{
    #[ExpectNoAssertions]
    #[DataProvider('deliveryScenarios')]
    public function deliveriesMeetTheContract(DeliveryStorageScenario $scenario): void
    {
        $scenario->run(fn (): MyDeliveryStorage => new MyDeliveryStorage($this->emptyDatabase()));
    }

    #[ExpectNoAssertions]
    #[DataProvider('nonceScenarios')]
    public function noncesMeetTheContract(NonceStorageScenario $scenario): void
    {
        $scenario->run(fn (): MyNonceStorage => new MyNonceStorage($this->emptyDatabase()));
    }

    public static function deliveryScenarios(): iterable
    {
        foreach (StorageContract::deliveryScenarios() as $name => $scenario) {
            yield $name => [$scenario];
        }
    }

    public static function nonceScenarios(): iterable
    {
        foreach (StorageContract::nonceScenarios() as $name => $scenario) {
            yield $name => [$scenario];
        }
    }
}
```

PHPUnit:

```php
#[DataProvider('deliveryScenarios')]
#[DoesNotPerformAssertions]
public function testDeliveriesMeetTheContract(DeliveryStorageScenario $scenario): void
{
    $scenario->run(fn (): MyDeliveryStorage => new MyDeliveryStorage($this->emptyDatabase()));
}
```

A violation names the step, what was expected and what the storage answered:

```text
getById() after save() by a worker whose lease was taken over, attempts: expected 1, got 2
```

### What the factory must do

| Requirement | Why |
|---|---|
| Return a storage that holds nothing | every scenario starts from an empty storage; truncate the table or create a new database in the factory |
| Build the storage as production does | a scenario is only worth what the configuration it ran against is; run it on the database you ship with |

The storages need no clock from the scenario: every moment a delivery
scenario works with is passed to the storage as an argument.

### API

| Member | Purpose |
|---|---|
| `StorageContract::deliveryScenarios()` | 42 checks of `WebhookDeliveryStorage`, `array<name, DeliveryStorageScenario>` |
| `StorageContract::nonceScenarios()` | 6 checks of `NonceStorage`, `array<name, NonceStorageScenario>` |
| `DeliveryStorageScenario::$name`, `NonceStorageScenario::$name` | the scenario name, same as the array key |
| `DeliveryStorageScenario::run(Closure $factory)` | `Closure(): WebhookDeliveryStorage` |
| `NonceStorageScenario::run(Closure $factory)` | `Closure(): NonceStorage` |
| `ContractViolationException` | what a failed check throws |

### What is checked

| Group | Scenarios |
|---|---|
| Saving | read back unchanged; a new delivery keeps its status; saving again updates the attempt and leaves the status; ids that differ only in case are different deliveries; a long URL and a long error survive |
| Listing | `findPending()` order and limit; it lists claimed and waiting deliveries, hands out no token and claims nothing |
| Claiming | oldest first; limit; a claimed delivery stays pending; a lease holds until it expires; every call has its own token; the backoff boundary; a threshold per attempt count, the highest one for larger counts; a delivery out of attempts is handed out; finished ones are not |
| Outcomes | `markDelivered()` and `markFailed()` store the attempt of the given copy; a finished delivery stays finished; a worker write never creates a delivery; an outcome touches only its own delivery; a copy without a token is not fenced |
| Lease | `releaseClaim()` frees one lease and only with a lease to free; a claimed copy saves its attempt and keeps the lease; a copy whose lease was released, or whose delivery was finished, is dropped; an expired lease nobody took over still belongs to its worker; a save, an outcome and a release under a lost lease change nothing |
| Nonces | accepted once; independent; compared byte for byte: case, accents, a trailing space and the 255th character all matter |

### What is not checked

- Two processes claiming at once, or adding one nonce at once.
- The cleanup of old deliveries and nonces.
- A `last_error` longer than a few kilobytes: how much an error may hold is
  the backend's choice.

These stay with the backend's own integration tests.

## Security

The scenarios write and delete freely. Run them against a test database or an
in-memory storage, never against tables that hold real deliveries or nonces.

## Examples

Runnable scripts live in [`examples/`](examples/).

## Development

```bash
make build        # full gate: validate + normalize + require-checker + cs + psalm + test
make cs-fix
make psalm
make test
make mutation
```

## License

BSD-3-Clause. See [LICENSE.md](LICENSE.md).
