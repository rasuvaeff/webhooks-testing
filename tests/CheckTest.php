<?php

declare(strict_types=1);

namespace Rasuvaeff\WebhooksTesting\Tests;

use Rasuvaeff\Webhooks\InMemoryDeliveryStorage;
use Rasuvaeff\Webhooks\WebhookDelivery;
use Rasuvaeff\Webhooks\WebhookDeliveryStatus;
use Rasuvaeff\WebhooksTesting\ContractViolationException;
use Rasuvaeff\WebhooksTesting\Internal\Check;
use Rasuvaeff\WebhooksTesting\Internal\Deliveries;
use Testo\Assert;
use Testo\Assert\ExpectNoAssertions;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(Check::class)]
#[Covers(Deliveries::class)]
final class CheckTest
{
    #[ExpectNoAssertions]
    public function equalValuesPass(): void
    {
        Check::same(1, 1, 'count');
        Check::ids([Deliveries::make(id: 'a'), Deliveries::make(id: 'b')], ['a', 'b'], 'ids');
        Check::moment(Deliveries::at(5), Deliveries::at(5)->setTimezone(new \DateTimeZone('Asia/Tokyo')), 'moment');
        Check::moment(null, null, 'moment');
        Check::delivery(Deliveries::make(id: 'a')->withClaimToken('claim-1'), Deliveries::make(id: 'a'), 'delivery');
        Check::attempt(Deliveries::make(id: 'a', attempts: 1, lastAttemptAt: 3, eventId: 'x'), Deliveries::make(id: 'b', attempts: 1, lastAttemptAt: 3), 'attempt');
    }

    #[DataProvider('mismatchProvider')]
    public function aMismatchIsReported(mixed $actual, mixed $expected, string $report): void
    {
        Assert::same(self::report(static fn() => Check::same($actual, $expected, 'value')), $report);
    }

    /**
     * @return iterable<string, array{mixed, mixed, string}>
     */
    public static function mismatchProvider(): iterable
    {
        yield 'strict' => [1, '1', 'value: expected "1", got 1'];
        yield 'zero is not hidden' => [0, false, 'value: expected false, got 0'];
        yield 'status' => [WebhookDeliveryStatus::Failed, WebhookDeliveryStatus::Pending, 'value: expected pending, got failed'];
        yield 'unicode and slashes are readable' => ['a/б', null, 'value: expected null, got "a/б"'];
        yield 'a string of 80 bytes is printed' => [str_repeat('x', 80), '', 'value: expected "", got "' . str_repeat('x', 80) . '"'];
        yield 'a longer string is summarised' => [str_repeat('x', 81), '', 'value: expected "", got a string of 81 bytes'];
        yield 'invalid UTF-8 does not hide the report' => ["\xB1", '', 'value: expected "", got null'];
    }

    public function idsAreComparedInOrder(): void
    {
        Assert::same(
            self::report(static fn() => Check::ids([Deliveries::make(id: 'b'), Deliveries::make(id: 'a')], ['a', 'b'], 'claimReady()')),
            'claimReady(): expected ["a","b"], got ["b","a"]',
        );
    }

    public function momentsAreReportedInUtc(): void
    {
        Assert::same(
            self::report(static fn() => Check::moment(Deliveries::at(1)->setTimezone(new \DateTimeZone('Asia/Tokyo')), null, 'lastAttemptAt')),
            'lastAttemptAt: expected null, got "2026-01-01 00:00:01"',
        );
    }

    #[DataProvider('fieldProvider')]
    public function everyStoredFieldIsCompared(WebhookDelivery $actual, string $report): void
    {
        Assert::same(self::report(static fn() => Check::delivery($actual, self::delivery(), 'getById()')), $report);
    }

    /**
     * @return iterable<string, array{WebhookDelivery, string}>
     */
    public static function fieldProvider(): iterable
    {
        yield 'id' => [self::delivery(id: 'd-2'), 'getById(), id: expected "d-1", got "d-2"'];
        yield 'eventId' => [self::delivery(eventId: 'evt-2'), 'getById(), eventId: expected "evt-1", got "evt-2"'];
        yield 'eventType' => [self::delivery(eventType: 'order.paid'), 'getById(), eventType: expected "order.created", got "order.paid"'];
        yield 'endpointUrl' => [self::delivery(endpointUrl: 'https://example.org/'), 'getById(), endpointUrl: expected "https://example.com/hook", got "https://example.org/"'];
        yield 'status' => [self::delivery(status: WebhookDeliveryStatus::Failed), 'getById(), status: expected pending, got failed'];
        yield 'createdAt' => [self::delivery(createdAt: 9), 'getById(), createdAt: expected "2026-01-01 00:00:01", got "2026-01-01 00:00:09"'];
        yield 'attempts' => [self::delivery(attempts: 3), 'getById(), attempts: expected 2, got 3'];
        yield 'lastAttemptAt' => [self::delivery(lastAttemptAt: null), 'getById(), lastAttemptAt: expected "2026-01-01 00:00:07", got null'];
        yield 'lastError' => [self::delivery(lastError: null), 'getById(), lastError: expected "HTTP 500", got null'];
    }

    public function aMissingDeliveryIsReported(): void
    {
        $storage = new InMemoryDeliveryStorage();

        Assert::same(self::report(static fn() => Check::delivery(null, self::delivery(), 'getById()')), 'getById(): the delivery is not in the storage');
        Assert::same(self::report(static fn() => Check::attempt(null, self::delivery(), 'getById()')), 'getById(): the delivery is not in the storage');
        Assert::same(self::report(static fn() => Check::stored($storage, self::delivery(), 'getById() after save()')), 'getById() after save(): the delivery is not in the storage');
        Assert::same(self::report(static fn() => Check::status($storage, 'd-1', WebhookDeliveryStatus::Pending, 'status')), 'status: expected pending, got null');
    }

    public function aStoredDeliveryIsComparedAndMustCarryNoToken(): void
    {
        $storage = new InMemoryDeliveryStorage();
        $storage->save(self::delivery());

        Assert::same(self::report(static fn() => Check::stored($storage, self::delivery(), 'getById()')), null);
        Assert::same(self::report(static fn() => Check::stored($storage, self::delivery(attempts: 9), 'getById()')), 'getById(), attempts: expected 9, got 2');
        Assert::same(self::report(static fn() => Check::status($storage, 'd-1', WebhookDeliveryStatus::Failed, 'status')), 'status: expected failed, got pending');
    }

    public function aPresentDeliveryIsReportedWhereNoneIsExpected(): void
    {
        $storage = new InMemoryDeliveryStorage();

        Assert::same(self::report(static fn() => Check::absent($storage, 'd-1', 'getById()')), null);

        $storage->save(self::delivery());

        Assert::same(self::report(static fn() => Check::absent($storage, 'd-1', 'getById() after a worker write')), 'getById() after a worker write: delivery "d-1" is in the storage');
    }

    public function fixturesAreWholeSecondsInUtc(): void
    {
        Assert::same(Deliveries::at(0)->format('Y-m-d H:i:s.u e'), '2026-01-01 00:00:00.000000 UTC');
        Assert::same(Deliveries::at(-90)->format('Y-m-d H:i:s'), '2025-12-31 23:58:30');
        Assert::same([Deliveries::MAX_ATTEMPTS, Deliveries::LEASE, Deliveries::NOW], [5, 300, 1_000]);
    }

    public function aFixtureDeliveryHasPlainDefaults(): void
    {
        $delivery = Deliveries::make(id: 'd-1');

        Assert::same(
            [$delivery->getEventId(), $delivery->getEventType(), $delivery->getEndpointUrl(), $delivery->getStatus(), $delivery->getAttempts(), $delivery->getLastAttemptAt(), $delivery->getLastError(), $delivery->getClaimToken()],
            ['evt-1', 'order.created', 'https://example.com/hook', WebhookDeliveryStatus::Pending, 0, null, null, null],
        );
        Assert::same($delivery->getCreatedAt()->format('c'), '2026-01-01T00:00:00+00:00');
        Assert::same(Deliveries::make(id: 'd-2', lastAttemptAt: 7)->getLastAttemptAt()?->format('c'), '2026-01-01T00:00:07+00:00');
    }

    public function theFixtureClaimUsesTheFixtureLimits(): void
    {
        $storage = new InMemoryDeliveryStorage();
        Deliveries::save(
            $storage,
            Deliveries::make(id: 'd-fresh', createdAt: 1),
            Deliveries::make(id: 'd-exhausted', createdAt: 2, attempts: 5, lastAttemptAt: 999),
            Deliveries::make(id: 'd-waiting', createdAt: 3, attempts: 4, lastAttemptAt: 999),
            Deliveries::make(id: 'd-ready', createdAt: 4, attempts: 1, lastAttemptAt: 500),
        );

        $claimed = Deliveries::claim($storage, thresholds: [1 => 500]);

        Check::ids($claimed, ['d-fresh', 'd-exhausted', 'd-ready'], 'claim');
        Assert::same(\count(Deliveries::claim($storage, Deliveries::NOW + 299, [1 => 500])), 0);
        Assert::same(\count(Deliveries::claim($storage, Deliveries::NOW + 300, [1 => 800], 2)), 2);
    }

    public function savingAndClaimingHandsBackTheWorkersCopy(): void
    {
        $storage = new InMemoryDeliveryStorage();

        $claimed = Deliveries::saveAndClaim($storage, Deliveries::make(id: 'd-1'), 2_000);

        Assert::same($claimed->getId(), 'd-1');
        Assert::true($claimed->getClaimToken() !== null);
        Assert::same(\count(Deliveries::claim($storage, 2_299)), 0);
        Assert::same(\count(Deliveries::claim($storage, 2_300)), 1);
    }

    public function savingAndClaimingStopsWhenTheDeliveryIsNotHandedOut(): void
    {
        $storage = new InMemoryDeliveryStorage();
        $storage->save(Deliveries::make(id: 'd-other', createdAt: -1));

        Assert::same(
            self::report(static fn() => Deliveries::saveAndClaim($storage, Deliveries::make(id: 'd-1'))),
            'claimReady() of the only pending delivery "d-1": expected ["d-1"], got ["d-other","d-1"]',
        );
    }

    private static function delivery(
        string $id = 'd-1',
        string $eventId = 'evt-1',
        string $eventType = 'order.created',
        string $endpointUrl = 'https://example.com/hook',
        WebhookDeliveryStatus $status = WebhookDeliveryStatus::Pending,
        int $createdAt = 1,
        int $attempts = 2,
        ?int $lastAttemptAt = 7,
        ?string $lastError = 'HTTP 500',
    ): WebhookDelivery {
        return Deliveries::make($id, $createdAt, $attempts, $lastAttemptAt, $lastError, $status, $eventId, $eventType, $endpointUrl);
    }

    /**
     * @param \Closure(): mixed $check
     */
    private static function report(\Closure $check): ?string
    {
        try {
            $check();
        } catch (ContractViolationException $e) {
            return $e->getMessage();
        }

        return null;
    }
}
