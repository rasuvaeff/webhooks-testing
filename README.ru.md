# rasuvaeff/webhooks-testing

[![Stable Version](https://poser.pugx.org/rasuvaeff/webhooks-testing/v/stable)](https://packagist.org/packages/rasuvaeff/webhooks-testing)
[![Total Downloads](https://poser.pugx.org/rasuvaeff/webhooks-testing/downloads)](https://packagist.org/packages/rasuvaeff/webhooks-testing)
[![Build](https://github.com/rasuvaeff/webhooks-testing/actions/workflows/build.yml/badge.svg)](https://github.com/rasuvaeff/webhooks-testing/actions)
[![Static analysis](https://github.com/rasuvaeff/webhooks-testing/actions/workflows/static-analysis.yml/badge.svg)](https://github.com/rasuvaeff/webhooks-testing/actions)
[![Psalm Level](https://shepherd.dev/github/rasuvaeff/webhooks-testing/level.svg)](https://shepherd.dev/github/rasuvaeff/webhooks-testing)
[![License](https://poser.pugx.org/rasuvaeff/webhooks-testing/license)](https://packagist.org/packages/rasuvaeff/webhooks-testing)

[English version](README.md)

Контрактные проверки для хранилищ [`rasuvaeff/webhooks`](https://github.com/rasuvaeff/webhooks):
40 именованных сценариев для `WebhookDeliveryStorage` и 6 для `NonceStorage`
показывают, делает ли ваша реализация то, на что рассчитывают диспетчер,
воркеры и защита от повторов. Тестовый фреймворк не нужен.

> Пользуетесь AI-ассистентом? В [llms.txt](llms.txt) лежит компактный справочник по API.

## Требования

- PHP 8.3+
- `rasuvaeff/webhooks` ^0.1

## Установка

```bash
composer require --dev rasuvaeff/webhooks-testing
```

## Использование

Сценарий получает фабрику **пустого** хранилища и бросает
`ContractViolationException`, если хранилище отвечает не так, как требует
контракт. Передайте сценарии в data provider.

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

Нарушение называет шаг, ожидаемое значение и ответ хранилища:

```text
getById() after save() by a worker whose lease was taken over, attempts: expected 1, got 2
```

### Что обязана делать фабрика

| Требование | Почему |
|---|---|
| Вернуть пустое хранилище | каждый сценарий начинает с пустого хранилища; очистите таблицу или создайте новую базу в фабрике |
| Собрать хранилище так же, как в бою | сценарий стоит ровно столько, сколько конфигурация, на которой он шёл; запускайте его на той базе, с которой работаете |

Часы от сценария хранилищам не нужны: каждый момент, с которым работает
сценарий доставок, передаётся хранилищу аргументом.

### API

| Элемент | Назначение |
|---|---|
| `StorageContract::deliveryScenarios()` | 40 проверок `WebhookDeliveryStorage`, `array<имя, DeliveryStorageScenario>` |
| `StorageContract::nonceScenarios()` | 6 проверок `NonceStorage`, `array<имя, NonceStorageScenario>` |
| `DeliveryStorageScenario::$name`, `NonceStorageScenario::$name` | имя сценария, совпадает с ключом массива |
| `DeliveryStorageScenario::run(Closure $factory)` | `Closure(): WebhookDeliveryStorage` |
| `NonceStorageScenario::run(Closure $factory)` | `Closure(): NonceStorage` |
| `ContractViolationException` | что бросает проваленная проверка |

### Что проверяется

| Группа | Сценарии |
|---|---|
| Сохранение | чтение без изменений; новая доставка сохраняет свой статус; повторное сохранение обновляет попытку и не трогает статус; идентификаторы, отличающиеся только регистром, это разные доставки; длинный URL и длинная ошибка сохраняются |
| Список | порядок и лимит `findPending()`; он показывает захваченные и ожидающие доставки, не выдаёт токен и ничего не захватывает |
| Захват | сначала самые старые; лимит; захваченная доставка остаётся в ожидании; аренда держится до истечения; у каждого вызова свой токен; граница задержки; свой порог для каждого числа попыток, наибольший для больших чисел; доставка без оставшихся попыток выдаётся; завершённые не выдаются |
| Исходы | `markDelivered()` и `markFailed()` записывают попытку переданной копии; завершённая доставка остаётся завершённой; запись воркера никогда не создаёт доставку; исход трогает только свою доставку; копия без токена не ограждается |
| Аренда | `releaseClaim()` освобождает одну аренду и только когда есть что освобождать; захваченная копия сохраняет попытку и держит аренду; копия, чья аренда отпущена или чья доставка завершена, отбрасывается; истёкшая аренда, которую никто не перехватил, всё ещё принадлежит своему воркеру; сохранение, исход и освобождение под потерянной арендой ничего не меняют |
| Метки | принимаются один раз; независимы; сравниваются побайтно: регистр, диакритика, пробел в конце и 255-й символ имеют значение |

### Что не проверяется

- Два процесса, захватывающие одновременно или добавляющие одну метку одновременно.
- Очистка старых доставок и меток.
- `last_error` длиннее нескольких килобайт: сколько может вместить ошибка,
  решает бэкенд.

Это остаётся собственным интеграционным тестам бэкенда.

## Безопасность

Сценарии свободно пишут и удаляют. Запускайте их на тестовой базе или на
хранилище в памяти и никогда на таблицах с настоящими доставками или метками.

## Примеры

Исполняемые скрипты лежат в [`examples/`](examples/).

## Разработка

```bash
make build        # full gate: validate + normalize + require-checker + cs + psalm + test
make cs-fix
make psalm
make test
make mutation
```

## Лицензия

BSD-3-Clause. См. [LICENSE.md](LICENSE.md).
