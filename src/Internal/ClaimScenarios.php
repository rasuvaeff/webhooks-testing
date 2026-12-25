<?php

declare(strict_types=1);

namespace Rasuvaeff\WebhooksTesting\Internal;

use Rasuvaeff\Webhooks\WebhookDelivery;
use Rasuvaeff\Webhooks\WebhookDeliveryStatus;
use Rasuvaeff\Webhooks\WebhookDeliveryStorage;

/**
 * What `claimReady()` hands out, and to whom.
 *
 * @internal
 */
final class ClaimScenarios
{
    public static function handsOutOldestFirst(WebhookDeliveryStorage $storage): void
    {
        Deliveries::save(
            $storage,
            Deliveries::make(id: 'd-late', createdAt: 30),
            Deliveries::make(id: 'd-b', createdAt: 10),
            Deliveries::make(id: 'd-a', createdAt: 10),
        );

        Check::ids(Deliveries::claim($storage), ['d-a', 'd-b', 'd-late'], 'claimReady()');
    }

    public static function claimedStaysPending(WebhookDeliveryStorage $storage): void
    {
        $delivery = Deliveries::make(id: 'd-1');
        $claimed = Deliveries::saveAndClaim($storage, $delivery);

        Check::same($claimed->getClaimToken() === null, expected: false, what: 'a claimed copy carries no claim token');
        Check::delivery($claimed, $delivery, 'the copy claimReady() hands out');
        Check::stored($storage, $delivery, 'getById() of a claimed delivery');
    }

    public static function limitBelowOneAsksForNothing(WebhookDeliveryStorage $storage): void
    {
        Deliveries::save($storage, Deliveries::make(id: 'd-1', createdAt: 1), Deliveries::make(id: 'd-2', createdAt: 2));

        Check::ids($storage->findPending(0), [], 'findPending() with a limit of 0');
        Check::ids($storage->findPending(-1), [], 'findPending() with a limit of -1');
        Check::ids(Deliveries::claim($storage, limit: 0), [], 'claimReady() with a limit of 0');
        Check::ids(Deliveries::claim($storage, limit: -1), [], 'claimReady() with a limit of -1');
    }

    public static function honoursLimit(WebhookDeliveryStorage $storage): void
    {
        Deliveries::save(
            $storage,
            Deliveries::make(id: 'd-1', createdAt: 1),
            Deliveries::make(id: 'd-2', createdAt: 2),
            Deliveries::make(id: 'd-3', createdAt: 3),
        );

        Check::ids(Deliveries::claim($storage, limit: 2), ['d-1', 'd-2'], 'claimReady() with a limit of 2');
        Check::ids(Deliveries::claim($storage, limit: 2), ['d-3'], 'the next claimReady() with a limit of 2');
    }

    public static function leaseHoldsUntilItExpires(WebhookDeliveryStorage $storage): void
    {
        $first = Deliveries::saveAndClaim($storage, Deliveries::make(id: 'd-1'));

        Check::ids(Deliveries::claim($storage), [], 'claimReady() at the moment of the claim');
        Check::ids(Deliveries::claim($storage, Deliveries::NOW + Deliveries::LEASE - 1), [], 'claimReady() a second before the lease expires');

        $again = Deliveries::claim($storage, Deliveries::NOW + Deliveries::LEASE);

        Check::ids($again, ['d-1'], 'claimReady() when the lease has expired');
        Check::same($again[0]->getClaimToken() === $first->getClaimToken(), expected: false, what: 'the new lease carries the token of the expired one');
    }

    public static function everyCallHasItsOwnToken(WebhookDeliveryStorage $storage): void
    {
        Deliveries::save($storage, Deliveries::make(id: 'd-1', createdAt: 1), Deliveries::make(id: 'd-2', createdAt: 2));

        $first = Deliveries::claim($storage, limit: 1);
        $second = Deliveries::claim($storage, limit: 1);

        Check::ids([...$first, ...$second], ['d-1', 'd-2'], 'two claimReady() calls with a limit of 1');
        Check::same($first[0]->getClaimToken() === $second[0]->getClaimToken(), expected: false, what: 'two claimReady() calls share a token');
    }

    public static function skipsBackoff(WebhookDeliveryStorage $storage): void
    {
        Deliveries::save(
            $storage,
            Deliveries::make(id: 'd-waiting', createdAt: 1, attempts: 1, lastAttemptAt: 501),
            Deliveries::make(id: 'd-ready', createdAt: 2, attempts: 1, lastAttemptAt: 500),
            Deliveries::make(id: 'd-fresh', createdAt: 3),
        );

        Check::ids(Deliveries::claim($storage, thresholds: [1 => 500]), ['d-ready', 'd-fresh'], 'claimReady() with a threshold of 500 for one attempt');
    }

    public static function everyAttemptCountHasItsThreshold(WebhookDeliveryStorage $storage): void
    {
        Deliveries::save(
            $storage,
            Deliveries::make(id: 'd-1-ready', createdAt: 1, attempts: 1, lastAttemptAt: 900),
            Deliveries::make(id: 'd-1-waiting', createdAt: 2, attempts: 1, lastAttemptAt: 901),
            Deliveries::make(id: 'd-2-ready', createdAt: 3, attempts: 2, lastAttemptAt: 600),
            Deliveries::make(id: 'd-2-waiting', createdAt: 4, attempts: 2, lastAttemptAt: 900),
            Deliveries::make(id: 'd-3-ready', createdAt: 5, attempts: 3, lastAttemptAt: 200),
            Deliveries::make(id: 'd-3-waiting', createdAt: 6, attempts: 3, lastAttemptAt: 600),
        );

        $claimed = Deliveries::claim($storage, thresholds: [1 => 900, 2 => 600, 3 => 200]);

        Check::ids($claimed, ['d-1-ready', 'd-2-ready', 'd-3-ready'], 'claimReady() with thresholds 900, 600 and 200 for one, two and three attempts');
    }

    public static function highestThresholdCoversLargerCounts(WebhookDeliveryStorage $storage): void
    {
        Deliveries::save(
            $storage,
            Deliveries::make(id: 'd-ready', createdAt: 1, attempts: 4, lastAttemptAt: 600),
            Deliveries::make(id: 'd-waiting', createdAt: 2, attempts: 4, lastAttemptAt: 601),
        );

        $claimed = Deliveries::claim($storage, thresholds: [1 => 900, 2 => 600]);

        Check::ids($claimed, ['d-ready'], 'claimReady() of deliveries with four attempts when the highest threshold is for two');
    }

    public static function countBelowTheLowestThresholdIsReady(WebhookDeliveryStorage $storage): void
    {
        $storage->save(Deliveries::make(id: 'd-1', attempts: 1, lastAttemptAt: 999));

        Check::ids(Deliveries::claim($storage, thresholds: [2 => 600]), ['d-1'], 'claimReady() of a delivery with fewer attempts than any threshold names');
    }

    public static function withoutThresholdsEverythingIsReady(WebhookDeliveryStorage $storage): void
    {
        $storage->save(Deliveries::make(id: 'd-1', attempts: 2, lastAttemptAt: 999));

        Check::ids(Deliveries::claim($storage), ['d-1'], 'claimReady() with no thresholds');
    }

    public static function handsOutExhausted(WebhookDeliveryStorage $storage): void
    {
        Deliveries::save(
            $storage,
            Deliveries::make(id: 'd-exhausted', createdAt: 1, attempts: Deliveries::MAX_ATTEMPTS, lastAttemptAt: 999),
            Deliveries::make(id: 'd-waiting', createdAt: 2, attempts: Deliveries::MAX_ATTEMPTS - 1, lastAttemptAt: 999),
        );

        Check::ids(Deliveries::claim($storage, thresholds: [1 => 100]), ['d-exhausted'], 'claimReady() of a delivery that is out of attempts and inside its backoff');
    }

    public static function skipsFinished(WebhookDeliveryStorage $storage): void
    {
        Deliveries::save(
            $storage,
            Deliveries::make(id: 'd-delivered', createdAt: 1, status: WebhookDeliveryStatus::Delivered),
            Deliveries::make(id: 'd-failed', createdAt: 2, status: WebhookDeliveryStatus::Failed),
            Deliveries::make(id: 'd-pending', createdAt: 3),
        );

        Check::ids(Deliveries::claim($storage), ['d-pending'], 'claimReady() with a delivered and a failed delivery');
    }

    public static function storedCopyCarriesNoToken(WebhookDeliveryStorage $storage): void
    {
        $delivery = Deliveries::make(id: 'd-1');
        Deliveries::saveAndClaim($storage, $delivery);

        Check::stored($storage, $delivery, 'getById() while the delivery is claimed');

        $tokens = array_map(static fn(WebhookDelivery $listed): ?string => $listed->getClaimToken(), $storage->findPending());

        Check::same($tokens, [null], 'the claim tokens of the copies findPending() lists while the delivery is claimed');
    }
}
