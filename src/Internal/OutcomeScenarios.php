<?php

declare(strict_types=1);

namespace Rasuvaeff\WebhooksTesting\Internal;

use Rasuvaeff\Webhooks\WebhookDeliveryStatus;
use Rasuvaeff\Webhooks\WebhookDeliveryStorage;

/**
 * What `markDelivered()` and `markFailed()` write, and what they leave alone.
 *
 * @internal
 */
final class OutcomeScenarios
{
    public static function markDeliveredRecordsTheOutcome(WebhookDeliveryStorage $storage): void
    {
        $claimed = Deliveries::saveAndClaim($storage, Deliveries::make(id: 'd-1'));
        $attempted = $claimed->withAttempt(Deliveries::at(1_010));

        $storage->markDelivered($attempted);

        Check::stored($storage, $attempted->withStatus(WebhookDeliveryStatus::Delivered), 'getById() after markDelivered()');
        Check::ids(Deliveries::claim($storage, Deliveries::NOW + Deliveries::LEASE), [], 'claimReady() after markDelivered()');
    }

    public static function markFailedRecordsTheOutcome(WebhookDeliveryStorage $storage): void
    {
        $claimed = Deliveries::saveAndClaim($storage, Deliveries::make(id: 'd-1', attempts: 4, lastAttemptAt: 100, lastError: 'HTTP 502'));
        $attempted = $claimed->withAttempt(Deliveries::at(1_010), 'HTTP 503');

        $storage->markFailed($attempted);

        Check::stored($storage, $attempted->withStatus(WebhookDeliveryStatus::Failed), 'getById() after markFailed()');
        Check::ids(Deliveries::claim($storage, Deliveries::NOW + Deliveries::LEASE), [], 'claimReady() after markFailed()');
    }

    public static function finishedStaysFinished(WebhookDeliveryStorage $storage): void
    {
        $delivered = Deliveries::make(id: 'd-delivered')->withAttempt(Deliveries::at(10));
        $failed = Deliveries::make(id: 'd-failed')->withAttempt(Deliveries::at(10), 'HTTP 500');
        Deliveries::save($storage, $delivered, $failed);
        $storage->markDelivered($delivered);
        $storage->markFailed($failed);

        $storage->markFailed($delivered->withAttempt(Deliveries::at(20), 'late'));
        $storage->markDelivered($failed->withAttempt(Deliveries::at(20)));

        Check::stored($storage, $delivered->withStatus(WebhookDeliveryStatus::Delivered), 'getById() after markFailed() of a delivered delivery');
        Check::stored($storage, $failed->withStatus(WebhookDeliveryStatus::Failed), 'getById() after markDelivered() of a failed delivery');
    }

    public static function workerWriteNeverCreates(WebhookDeliveryStorage $storage): void
    {
        $storage->markDelivered(Deliveries::make(id: 'd-delivered'));
        $storage->markFailed(Deliveries::make(id: 'd-failed'));
        $storage->save(Deliveries::make(id: 'd-saved')->withClaimToken('no-such-lease'));

        Check::absent($storage, 'd-delivered', 'getById() after markDelivered() of an unknown delivery');
        Check::absent($storage, 'd-failed', 'getById() after markFailed() of an unknown delivery');
        Check::absent($storage, 'd-saved', 'getById() after save() of a claimed copy of an unknown delivery');
        Check::same($storage->releaseClaim(Deliveries::make(id: 'd-released')), expected: false, what: 'releaseClaim() of an unknown delivery');
    }

    public static function outcomeTouchesOnlyItsDelivery(WebhookDeliveryStorage $storage): void
    {
        Deliveries::save($storage, Deliveries::make(id: 'd-1', createdAt: 1), Deliveries::make(id: 'd-2', createdAt: 2), Deliveries::make(id: 'd-3', createdAt: 3));
        $claimed = Deliveries::claimExactly($storage, ['d-1', 'd-2', 'd-3']);

        $storage->markDelivered($claimed[0]->withAttempt(Deliveries::at(1_010)));
        Check::status($storage, 'd-2', WebhookDeliveryStatus::Pending, 'status of a delivery claimed together with one that was delivered');
        Check::ids(Deliveries::claim($storage), [], 'claimReady() after one delivery of a claim was delivered');

        $storage->markFailed($claimed[1]->withAttempt(Deliveries::at(1_020), 'HTTP 500'));
        Check::status($storage, 'd-3', WebhookDeliveryStatus::Pending, 'status of a delivery claimed together with one that was failed');
        Check::same($storage->releaseClaim($claimed[2]), expected: true, what: 'releaseClaim() of a delivery claimed together with two that were finished');
    }

    public static function copyWithoutATokenIsNotFenced(WebhookDeliveryStorage $storage): void
    {
        Deliveries::save($storage, Deliveries::make(id: 'd-1', createdAt: 1), Deliveries::make(id: 'd-2', createdAt: 2));
        Deliveries::claim($storage);
        $first = Deliveries::make(id: 'd-1', createdAt: 1)->withAttempt(Deliveries::at(1_010), 'cancelled by the operator');
        $second = Deliveries::make(id: 'd-2', createdAt: 2)->withAttempt(Deliveries::at(1_010));

        $storage->markFailed($first);
        $storage->markDelivered($second);

        Check::stored($storage, $first->withStatus(WebhookDeliveryStatus::Failed), 'getById() after markFailed() of a claimed delivery by a copy without a token');
        Check::stored($storage, $second->withStatus(WebhookDeliveryStatus::Delivered), 'getById() after markDelivered() of a claimed delivery by a copy without a token');
    }
}
