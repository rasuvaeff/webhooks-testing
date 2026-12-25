<?php

declare(strict_types=1);

namespace Rasuvaeff\WebhooksTesting\Internal;

use DateTimeImmutable;
use DateTimeZone;
use Rasuvaeff\Webhooks\WebhookDelivery;
use Rasuvaeff\Webhooks\WebhookDeliveryStatus;
use Rasuvaeff\Webhooks\WebhookDeliveryStorage;

/**
 * Fixtures of the scenarios. Every moment is a whole second in UTC, so a
 * backend that stores seconds reads back exactly what was written.
 *
 * @internal
 */
final class Deliveries
{
    public const int MAX_ATTEMPTS = 5;

    public const int LEASE = 300;

    /** The moment a scenario claims at unless it says otherwise. */
    public const int NOW = 1_000;

    private const int NO_LIMIT = 100;

    public static function at(int $seconds): DateTimeImmutable
    {
        return (new DateTimeImmutable('2026-01-01 00:00:00', new DateTimeZone('UTC')))
            ->modify(sprintf('%+d seconds', $seconds));
    }

    public static function make(
        string $id,
        int $createdAt = 0,
        int $attempts = 0,
        ?int $lastAttemptAt = null,
        ?string $lastError = null,
        WebhookDeliveryStatus $status = WebhookDeliveryStatus::Pending,
        string $eventId = 'evt-1',
        string $eventType = 'order.created',
        string $endpointUrl = 'https://example.com/hook',
    ): WebhookDelivery {
        return new WebhookDelivery(
            id: $id,
            eventId: $eventId,
            eventType: $eventType,
            endpointUrl: $endpointUrl,
            status: $status,
            createdAt: self::at($createdAt),
            attempts: $attempts,
            lastAttemptAt: $lastAttemptAt === null ? null : self::at($lastAttemptAt),
            lastError: $lastError,
        );
    }

    /**
     * Saves the deliveries and returns the storage's own copies of them.
     */
    public static function save(WebhookDeliveryStorage $storage, WebhookDelivery ...$deliveries): void
    {
        foreach ($deliveries as $delivery) {
            $storage->save($delivery);
        }
    }

    /**
     * A claim with the fixtures' attempts limit and lease.
     *
     * @param array<int, int> $thresholds attempt count => seconds, the latest last attempt that is ready
     *
     * @return list<WebhookDelivery>
     */
    public static function claim(WebhookDeliveryStorage $storage, int $now = self::NOW, array $thresholds = [], int $limit = self::NO_LIMIT): array
    {
        return $storage->claimReady(
            now: self::at($now),
            readyThresholds: array_map(self::at(...), $thresholds),
            maxAttempts: self::MAX_ATTEMPTS,
            leaseSeconds: self::LEASE,
            limit: $limit,
        );
    }

    /**
     * A claim that must hand out exactly the given deliveries, in that order.
     *
     * @param non-empty-list<string> $ids
     *
     * @return non-empty-list<WebhookDelivery>
     */
    public static function claimExactly(WebhookDeliveryStorage $storage, array $ids): array
    {
        $claimed = self::claim($storage);

        Check::ids($claimed, $ids, sprintf('claimReady() of %d pending deliveries', \count($ids)));

        /** @var non-empty-list<WebhookDelivery> $claimed */
        return $claimed;
    }

    /**
     * Saves one delivery and claims it: the copy a worker holds.
     */
    public static function saveAndClaim(WebhookDeliveryStorage $storage, WebhookDelivery $delivery, int $now = self::NOW): WebhookDelivery
    {
        $storage->save($delivery);
        $claimed = self::claim($storage, $now);

        Check::ids($claimed, [$delivery->getId()], sprintf('claimReady() of the only pending delivery "%s"', $delivery->getId()));

        return $claimed[0];
    }
}
