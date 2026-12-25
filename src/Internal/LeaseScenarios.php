<?php

declare(strict_types=1);

namespace Rasuvaeff\WebhooksTesting\Internal;

use Rasuvaeff\Webhooks\WebhookDelivery;
use Rasuvaeff\Webhooks\WebhookDeliveryStatus;
use Rasuvaeff\Webhooks\WebhookDeliveryStorage;

/**
 * The lease a claim writes: giving it back, keeping it past its term, and
 * losing it to another worker.
 *
 * @internal
 */
final class LeaseScenarios
{
    public static function releaseFreesTheLease(WebhookDeliveryStorage $storage): void
    {
        $claimed = Deliveries::saveAndClaim($storage, Deliveries::make(id: 'd-1'));

        Check::same($storage->releaseClaim($claimed), expected: true, what: 'releaseClaim() by the worker that holds the lease');
        Check::status($storage, 'd-1', WebhookDeliveryStatus::Pending, 'status after releaseClaim()');
        Check::ids(Deliveries::claim($storage), ['d-1'], 'claimReady() right after releaseClaim()');
        Check::same($storage->releaseClaim($claimed), expected: false, what: 'a second releaseClaim() of the same copy');
    }

    public static function releaseTouchesOnlyItsDelivery(WebhookDeliveryStorage $storage): void
    {
        Deliveries::save($storage, Deliveries::make(id: 'd-1', createdAt: 1), Deliveries::make(id: 'd-2', createdAt: 2));
        $claimed = Deliveries::claimExactly($storage, ['d-1', 'd-2']);

        $storage->releaseClaim($claimed[0]);

        Check::ids(Deliveries::claim($storage), ['d-1'], 'claimReady() after one delivery of a claim was released');
        Check::same($storage->releaseClaim($claimed[1]), expected: true, what: 'releaseClaim() of a delivery claimed together with one that was released');
    }

    public static function releaseNeedsALease(WebhookDeliveryStorage $storage): void
    {
        $free = Deliveries::make(id: 'd-free', createdAt: 9);
        $finished = Deliveries::make(id: 'd-finished', createdAt: 1);
        Deliveries::save($storage, $finished, $free);
        Check::ids(Deliveries::claim($storage, limit: 1), ['d-finished'], 'claimReady() with a limit of 1');
        $storage->markDelivered($finished);

        Check::same($storage->releaseClaim($free), expected: false, what: 'releaseClaim() of a delivery nobody claimed');
        Check::same($storage->releaseClaim($finished), expected: false, what: 'releaseClaim() of a delivered delivery');
    }

    public static function releaseWithoutATokenClearsTheLease(WebhookDeliveryStorage $storage): void
    {
        $delivery = Deliveries::make(id: 'd-1');
        $claimed = Deliveries::saveAndClaim($storage, $delivery);

        Check::same($storage->releaseClaim($delivery), expected: true, what: 'releaseClaim() of a claimed delivery by a copy without a token');
        Check::same($storage->releaseClaim($claimed), expected: false, what: 'releaseClaim() by the worker whose lease was cleared');
        Check::ids(Deliveries::claim($storage), ['d-1'], 'claimReady() after the lease was cleared');
    }

    public static function claimedCopySavesItsAttempt(WebhookDeliveryStorage $storage): void
    {
        $claimed = Deliveries::saveAndClaim($storage, Deliveries::make(id: 'd-1'));
        $attempted = $claimed->withAttempt(Deliveries::at(1_010), 'HTTP 503');

        $storage->save($attempted);

        Check::stored($storage, $attempted, 'getById() after save() by the worker that holds the lease');
        Check::ids(Deliveries::claim($storage, Deliveries::NOW + 20), [], 'claimReady() after save() by the worker that holds the lease');
        Check::same($storage->releaseClaim($attempted), expected: true, what: 'releaseClaim() after save() by the worker that holds the lease');
    }

    public static function saveWithoutATokenLeavesTheLease(WebhookDeliveryStorage $storage): void
    {
        $delivery = Deliveries::make(id: 'd-1');
        $claimed = Deliveries::saveAndClaim($storage, $delivery);
        $edited = $delivery->withAttempt(Deliveries::at(1_010), 'recorded by the operator');

        $storage->save($edited);

        Check::stored($storage, $edited, 'getById() after save() of a claimed delivery by a copy without a token');
        Check::ids(Deliveries::claim($storage), [], 'claimReady() after save() of a claimed delivery by a copy without a token');
        Check::same($storage->releaseClaim($claimed), expected: true, what: 'releaseClaim() by the worker after a save() by a copy without a token');
    }

    public static function writesSayWhetherTheyLanded(WebhookDeliveryStorage $storage): void
    {
        Check::same($storage->save(Deliveries::make(id: 'd-1', createdAt: 1)), expected: true, what: 'save() of a new delivery');
        Check::same($storage->save(Deliveries::make(id: 'd-2', createdAt: 2)), expected: true, what: 'save() of a second new delivery');
        $overrun = Deliveries::claimExactly($storage, ['d-1', 'd-2']);

        $attempted = $overrun[0]->withAttempt(Deliveries::at(1_010), 'HTTP 503');
        Check::same($storage->save($attempted), expected: true, what: 'save() by the worker that holds the lease');
        // the same copy again: nothing changes in the row, and the write still landed
        Check::same($storage->save($attempted), expected: true, what: 'save() of the same copy a second time by the worker that holds the lease');

        // the lease runs out and another worker takes both deliveries over
        $holder = Deliveries::claim($storage, now: Deliveries::NOW + Deliveries::LEASE);
        Check::ids($holder, ['d-1', 'd-2'], 'claimReady() once the lease has run out');

        Check::same($storage->save($overrun[0]->withAttempt(Deliveries::at(1_390), 'late')), expected: false, what: 'save() after another worker took the delivery over');
        Check::same($storage->markDelivered($overrun[0]->withAttempt(Deliveries::at(1_390))), expected: false, what: 'markDelivered() after another worker took the delivery over');
        Check::same($storage->markFailed($overrun[1]->withAttempt(Deliveries::at(1_390), 'late')), expected: false, what: 'markFailed() after another worker took the delivery over');

        Check::same($storage->markDelivered($holder[0]->withAttempt(Deliveries::at(1_400))), expected: true, what: 'markDelivered() by the worker that holds the lease');
        Check::same($storage->markFailed($holder[1]->withAttempt(Deliveries::at(1_400), 'HTTP 410')), expected: true, what: 'markFailed() by the worker that holds the lease');

        Check::same($storage->markFailed(Deliveries::make(id: 'd-1')), expected: false, what: 'markFailed() of a delivery that is already delivered');
        Check::same($storage->markDelivered(Deliveries::make(id: 'd-2')), expected: false, what: 'markDelivered() of a delivery that has already failed');
        Check::same($storage->markDelivered(Deliveries::make(id: 'd-ghost')), expected: false, what: 'markDelivered() of a delivery the storage does not hold');
        Check::same($storage->markFailed(Deliveries::make(id: 'd-ghost')), expected: false, what: 'markFailed() of a delivery the storage does not hold');
    }

    public static function releasedCopyIsDropped(WebhookDeliveryStorage $storage): void
    {
        $delivery = Deliveries::make(id: 'd-1');
        $claimed = Deliveries::saveAndClaim($storage, $delivery);
        $storage->releaseClaim($claimed);
        $late = $claimed->withAttempt(Deliveries::at(1_010), 'late');

        $storage->save($late);
        Check::stored($storage, $delivery, 'getById() after save() of a copy whose lease was released');

        $storage->markDelivered($late);
        Check::stored($storage, $delivery, 'getById() after markDelivered() of a copy whose lease was released');

        $storage->markFailed($late);
        Check::stored($storage, $delivery, 'getById() after markFailed() of a copy whose lease was released');
    }

    public static function finishedCopyIsDropped(WebhookDeliveryStorage $storage): void
    {
        $claimed = Deliveries::saveAndClaim($storage, Deliveries::make(id: 'd-1'));
        $attempted = $claimed->withAttempt(Deliveries::at(1_010));
        $storage->markDelivered($attempted);

        $storage->save($attempted->withAttempt(Deliveries::at(1_020), 'again'));

        Check::stored($storage, $attempted->withStatus(WebhookDeliveryStatus::Delivered), 'getById() after save() of a claimed copy of a delivered delivery');
    }

    public static function expiredLeaseStillBelongsToItsWorker(WebhookDeliveryStorage $storage): void
    {
        Deliveries::save($storage, Deliveries::make(id: 'd-1', createdAt: 1), Deliveries::make(id: 'd-2', createdAt: 2));
        $claimed = Deliveries::claimExactly($storage, ['d-1', 'd-2']);
        // both leases ran out long ago, and nobody has claimed the deliveries since
        $attempted = $claimed[0]->withAttempt(Deliveries::at(Deliveries::NOW + 10 * Deliveries::LEASE), 'slow receiver');
        $delivered = $claimed[1]->withAttempt(Deliveries::at(Deliveries::NOW + 10 * Deliveries::LEASE));

        $storage->save($attempted);
        $storage->markDelivered($delivered);

        Check::stored($storage, $attempted, 'getById() after save() under an expired lease nobody took over');
        Check::stored($storage, $delivered->withStatus(WebhookDeliveryStatus::Delivered), 'getById() after markDelivered() under an expired lease nobody took over');
    }

    public static function lateSaveIsDropped(WebhookDeliveryStorage $storage): void
    {
        [$late, $current] = self::takeOver($storage);
        $recorded = $current->withAttempt(Deliveries::at(1_400), 'HTTP 500');
        $storage->save($recorded);

        $storage->save($late->withAttempt(Deliveries::at(1_390), 'late'));

        Check::stored($storage, $recorded, 'getById() after save() by a worker whose lease was taken over');
    }

    public static function lateOutcomeIsDropped(WebhookDeliveryStorage $storage): void
    {
        [$late, $current] = self::takeOver($storage);

        $storage->markDelivered($late->withAttempt(Deliveries::at(1_390)));
        Check::stored($storage, $current, 'getById() after markDelivered() by a worker whose lease was taken over');

        $storage->markFailed($late->withAttempt(Deliveries::at(1_390), 'late'));
        Check::stored($storage, $current, 'getById() after markFailed() by a worker whose lease was taken over');

        $failed = $current->withAttempt(Deliveries::at(1_400), 'HTTP 500');
        $storage->markFailed($failed);
        Check::stored($storage, $failed->withStatus(WebhookDeliveryStatus::Failed), 'getById() after markFailed() by the worker that took the lease over');
    }

    public static function lateReleaseLeavesTheLease(WebhookDeliveryStorage $storage): void
    {
        [$late, $current] = self::takeOver($storage);

        Check::same($storage->releaseClaim($late), expected: false, what: 'releaseClaim() by a worker whose lease was taken over');
        Check::ids(Deliveries::claim($storage, Deliveries::NOW + Deliveries::LEASE + 1), [], 'claimReady() after releaseClaim() by a worker whose lease was taken over');
        Check::same($storage->releaseClaim($current), expected: true, what: 'releaseClaim() by the worker that took the lease over');
    }

    /**
     * @return array{WebhookDelivery, WebhookDelivery} the copy of the worker whose lease ran out and the copy of the one that claimed after it
     */
    private static function takeOver(WebhookDeliveryStorage $storage): array
    {
        $late = Deliveries::saveAndClaim($storage, Deliveries::make(id: 'd-1'));
        $current = Deliveries::claim($storage, Deliveries::NOW + Deliveries::LEASE);

        Check::ids($current, ['d-1'], 'claimReady() when the lease has expired');

        return [$late, $current[0]];
    }
}
