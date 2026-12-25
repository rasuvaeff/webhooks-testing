<?php

declare(strict_types=1);

namespace Rasuvaeff\WebhooksTesting\Internal;

use Rasuvaeff\Webhooks\WebhookDeliveryStatus;
use Rasuvaeff\Webhooks\WebhookDeliveryStorage;

/**
 * What `save()`, `getById()` and `findPending()` promise.
 *
 * @internal
 */
final class WriteScenarios
{
    public static function readsBackUnchanged(WebhookDeliveryStorage $storage): void
    {
        $delivery = Deliveries::make(
            id: 'd-1',
            createdAt: 5,
            attempts: 2,
            lastAttemptAt: 40,
            lastError: "HTTP 500\nтайм-аут \"x\"",
            eventId: 'evt-9',
            eventType: 'order.paid',
            endpointUrl: 'https://example.com/hooks?a=1&b=2',
        );

        $storage->save($delivery);

        Check::stored($storage, $delivery, 'getById() after save()');
    }

    public static function unknownIdIsAbsent(WebhookDeliveryStorage $storage): void
    {
        Check::same($storage->getById('d-unknown'), expected: null, what: 'getById() of an unknown id');
    }

    public static function newDeliveryKeepsItsStatus(WebhookDeliveryStorage $storage): void
    {
        $delivered = Deliveries::make(id: 'd-1', attempts: 1, lastAttemptAt: 10, status: WebhookDeliveryStatus::Delivered);

        $storage->save($delivered);

        Check::stored($storage, $delivered, 'getById() of a delivery first saved as delivered');
        Check::ids($storage->findPending(), [], 'findPending() with one delivered delivery');
    }

    public static function savingAgainUpdatesTheAttempt(WebhookDeliveryStorage $storage): void
    {
        $delivery = Deliveries::make(id: 'd-1');
        $storage->save($delivery);

        $failed = $delivery->withAttempt(Deliveries::at(10), 'connection refused');
        $storage->save($failed);
        Check::stored($storage, $failed, 'getById() after saving an attempt');

        $retried = $failed->withAttempt(Deliveries::at(20));
        $storage->save($retried);
        Check::stored($storage, $retried, 'getById() after saving an attempt without an error');
    }

    public static function saveLeavesTheStatus(WebhookDeliveryStorage $storage): void
    {
        $finished = Deliveries::make(id: 'd-1');
        $pending = Deliveries::make(id: 'd-2');
        Deliveries::save($storage, $finished, $pending);
        $storage->markDelivered($finished->withAttempt(Deliveries::at(10)));

        // a stale copy that still says "pending"
        $storage->save($finished->withAttempt(Deliveries::at(20), 'stale'));
        Check::status($storage, 'd-1', WebhookDeliveryStatus::Delivered, 'status after save() of a stale pending copy of a delivered delivery');

        $storage->save($pending->withStatus(WebhookDeliveryStatus::Failed));
        Check::status($storage, 'd-2', WebhookDeliveryStatus::Pending, 'status after save() of a copy that says failed');
    }

    public static function idsDifferingInCaseAreDifferent(WebhookDeliveryStorage $storage): void
    {
        $upper = Deliveries::make(id: 'd-A', eventId: 'evt-upper');
        $lower = Deliveries::make(id: 'd-a', eventId: 'evt-lower');

        Deliveries::save($storage, $upper, $lower);

        Check::stored($storage, $upper, 'getById("d-A") after saving "d-A" and "d-a"');
        Check::stored($storage, $lower, 'getById("d-a") after saving "d-A" and "d-a"');
    }

    public static function longValuesAreKept(WebhookDeliveryStorage $storage): void
    {
        $delivery = Deliveries::make(
            id: 'd-1',
            attempts: 1,
            lastAttemptAt: 10,
            lastError: str_repeat('ошибка ', 700),
            endpointUrl: str_pad('https://example.com/hook?token=', 2_000, 'a'),
        );

        $storage->save($delivery);

        Check::stored($storage, $delivery, 'getById() of a delivery with a long URL and a long error');
    }

    public static function findPendingListsOldestFirst(WebhookDeliveryStorage $storage): void
    {
        Deliveries::save(
            $storage,
            Deliveries::make(id: 'd-late', createdAt: 30),
            Deliveries::make(id: 'd-b', createdAt: 10),
            Deliveries::make(id: 'd-a', createdAt: 10),
            Deliveries::make(id: 'd-delivered', createdAt: 1, status: WebhookDeliveryStatus::Delivered),
            Deliveries::make(id: 'd-failed', createdAt: 2, status: WebhookDeliveryStatus::Failed),
        );

        Check::ids($storage->findPending(), ['d-a', 'd-b', 'd-late'], 'findPending()');
        Check::ids($storage->findPending(2), ['d-a', 'd-b'], 'findPending(2)');
    }

    public static function findPendingClaimsNothing(WebhookDeliveryStorage $storage): void
    {
        Deliveries::save(
            $storage,
            Deliveries::make(id: 'd-claimed', createdAt: 1),
            Deliveries::make(id: 'd-waiting', createdAt: 2, attempts: 1, lastAttemptAt: 990),
        );
        Deliveries::claim($storage, thresholds: [1 => 500]);
        $storage->save(Deliveries::make(id: 'd-new', createdAt: 3));

        $listed = $storage->findPending();

        Check::ids($listed, ['d-claimed', 'd-waiting', 'd-new'], 'findPending() with a claimed delivery and one in backoff');
        Check::same(array_map(static fn($delivery): ?string => $delivery->getClaimToken(), $listed), [null, null, null], 'claim tokens of the copies findPending() lists');
        Check::ids(Deliveries::claim($storage, thresholds: [1 => 500]), ['d-new'], 'claimReady() after findPending()');
    }
}
