<?php

declare(strict_types=1);

namespace Rasuvaeff\WebhooksTesting\Internal;

use DateTimeImmutable;
use DateTimeZone;
use Rasuvaeff\Webhooks\WebhookDelivery;
use Rasuvaeff\Webhooks\WebhookDeliveryStatus;
use Rasuvaeff\Webhooks\WebhookDeliveryStorage;
use Rasuvaeff\WebhooksTesting\ContractViolationException;

/**
 * @internal
 */
final class Check
{
    public static function same(mixed $actual, mixed $expected, string $what): void
    {
        if ($actual !== $expected) {
            throw new ContractViolationException(sprintf(
                '%s: expected %s, got %s',
                $what,
                self::export($expected),
                self::export($actual),
            ));
        }
    }

    /**
     * @param list<WebhookDelivery> $deliveries
     * @param list<string> $expected
     */
    public static function ids(array $deliveries, array $expected, string $what): void
    {
        self::same(
            array_map(static fn(WebhookDelivery $delivery): string => $delivery->getId(), $deliveries),
            $expected,
            $what,
        );
    }

    public static function moment(?DateTimeImmutable $actual, ?DateTimeImmutable $expected, string $what): void
    {
        self::same(self::utc($actual), self::utc($expected), $what);
    }

    /**
     * Every field a storage persists; the claim token is not one of them.
     */
    public static function delivery(?WebhookDelivery $actual, WebhookDelivery $expected, string $what): WebhookDelivery
    {
        if (!$actual instanceof WebhookDelivery) {
            throw new ContractViolationException(sprintf('%s: the delivery is not in the storage', $what));
        }

        self::same($actual->getId(), $expected->getId(), $what . ', id');
        self::same($actual->getEventId(), $expected->getEventId(), $what . ', eventId');
        self::same($actual->getEventType(), $expected->getEventType(), $what . ', eventType');
        self::same($actual->getEndpointUrl(), $expected->getEndpointUrl(), $what . ', endpointUrl');
        self::same($actual->getStatus(), $expected->getStatus(), $what . ', status');
        self::moment($actual->getCreatedAt(), $expected->getCreatedAt(), $what . ', createdAt');
        self::attempt($actual, $expected, $what);

        return $actual;
    }

    /**
     * What an attempt leaves behind: the count, the moment and the error.
     */
    public static function attempt(?WebhookDelivery $actual, WebhookDelivery $expected, string $what): void
    {
        if (!$actual instanceof WebhookDelivery) {
            throw new ContractViolationException(sprintf('%s: the delivery is not in the storage', $what));
        }

        self::same($actual->getAttempts(), $expected->getAttempts(), $what . ', attempts');
        self::moment($actual->getLastAttemptAt(), $expected->getLastAttemptAt(), $what . ', lastAttemptAt');
        self::same($actual->getLastError(), $expected->getLastError(), $what . ', lastError');
    }

    /**
     * What the storage holds under the id of $expected is $expected, and the
     * copy it gives out by id carries no claim token.
     */
    public static function stored(WebhookDeliveryStorage $storage, WebhookDelivery $expected, string $what): void
    {
        $actual = self::delivery($storage->getById($expected->getId()), $expected, $what);

        self::same($actual->getClaimToken(), null, $what . ', claim token of a copy read by id');
    }

    public static function status(WebhookDeliveryStorage $storage, string $id, WebhookDeliveryStatus $expected, string $what): void
    {
        self::same($storage->getById($id)?->getStatus(), $expected, $what);
    }

    public static function absent(WebhookDeliveryStorage $storage, string $id, string $what): void
    {
        if ($storage->getById($id) instanceof WebhookDelivery) {
            throw new ContractViolationException(sprintf('%s: delivery "%s" is in the storage', $what, $id));
        }
    }

    private static function utc(?DateTimeImmutable $moment): ?string
    {
        return $moment?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    private static function export(mixed $value): string
    {
        if ($value instanceof WebhookDeliveryStatus) {
            return $value->value;
        }

        if (\is_string($value) && \strlen($value) > 80) {
            return sprintf('a string of %d bytes', \strlen($value));
        }

        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);

        return $json === false ? get_debug_type($value) : $json;
    }
}
