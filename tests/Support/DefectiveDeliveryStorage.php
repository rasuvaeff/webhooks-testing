<?php

declare(strict_types=1);

namespace Rasuvaeff\WebhooksTesting\Tests\Support;

use DateTimeImmutable;
use Rasuvaeff\Webhooks\WebhookDelivery;
use Rasuvaeff\Webhooks\WebhookDeliveryStatus;
use Rasuvaeff\Webhooks\WebhookDeliveryStorage;

/**
 * A storage that meets the contract unless it is built with a
 * {@see DeliveryDefect}. The scenarios are measured against it: each must
 * pass without a defect and each defect must trip at least one of them.
 */
final class DefectiveDeliveryStorage implements WebhookDeliveryStorage
{
    /** @var array<string, WebhookDelivery> in insertion order, without claim tokens */
    private array $deliveries = [];

    /** @var array<string, array{at: DateTimeImmutable, token: string, seconds: int}> */
    private array $leases = [];

    private int $calls = 0;

    public function __construct(
        private readonly ?DeliveryDefect $defect = null,
    ) {}

    #[\Override]
    public function save(WebhookDelivery $delivery): bool
    {
        $before = $this->deliveries[$this->id($delivery->getId())] ?? null;
        $written = $this->write($delivery);

        // what a database reports when it counts changed rows, not matched ones
        if ($written && $this->is(DeliveryDefect::SaveAnswersFalseWhenNothingChanged) && $before == ($this->deliveries[$this->id($delivery->getId())] ?? null)) {
            return false;
        }

        return match (true) {
            $this->is(DeliveryDefect::SaveAlwaysAnswersTrue) => true,
            $this->is(DeliveryDefect::SaveAlwaysAnswersFalse) => false,
            default => $written,
        };
    }

    private function write(WebhookDelivery $delivery): bool
    {
        $id = $this->id($delivery->getId());
        $token = $delivery->getClaimToken();
        $existing = $this->deliveries[$id] ?? null;

        if ($token !== null) {
            if ($this->is(DeliveryDefect::SaveOfAClaimedCopyIsDropped)) {
                return false;
            }

            if ($existing === null && !$this->is(DeliveryDefect::SaveOfAClaimedCopyCreates)) {
                return false;
            }

            if ($existing !== null && !$this->holds($id, $token) && !$this->is(DeliveryDefect::SaveOfAClaimedCopyIgnoresTheToken)) {
                return false;
            }
        } elseif (isset($this->leases[$id])) {
            if ($this->is(DeliveryDefect::SaveWithoutATokenIsDroppedUnderALease)) {
                return false;
            }

            if ($this->is(DeliveryDefect::SaveWithoutATokenClearsTheLease)) {
                unset($this->leases[$id]);
            }
        }

        if ($existing !== null && ($this->is(DeliveryDefect::SaveKeepsTheFirst) || ($this->is(DeliveryDefect::SaveFoldsTheIdCaseAndKeepsTheFirst) && $id !== $delivery->getId()))) {
            return false;
        }

        $status = match (true) {
            $existing !== null && !$this->overwritesTheStatus($existing->getStatus(), $delivery->getStatus()) => $existing->getStatus(),
            $existing === null && $this->is(DeliveryDefect::SaveForcesNewToPending) => WebhookDeliveryStatus::Pending,
            default => $delivery->getStatus(),
        };
        $error = $delivery->getLastError();

        if ($this->is(DeliveryDefect::SaveDropsTheError)) {
            $error = null;
        } elseif ($this->is(DeliveryDefect::SaveKeepsTheError)) {
            $error ??= $existing?->getLastError();
        } elseif ($error !== null && $this->is(DeliveryDefect::SaveCutsTheError)) {
            $error = substr($error, 0, 255);
        }

        $this->deliveries[$id] = new WebhookDelivery(
            id: $id,
            eventId: $this->is(DeliveryDefect::SaveDropsTheEventId) ? 'unknown' : $delivery->getEventId(),
            eventType: $this->is(DeliveryDefect::SaveDropsTheEventType) ? '' : $delivery->getEventType(),
            endpointUrl: $this->is(DeliveryDefect::SaveCutsTheUrl) ? substr($delivery->getEndpointUrl(), 0, 255) : $delivery->getEndpointUrl(),
            status: $status,
            createdAt: $this->is(DeliveryDefect::SaveMovesCreatedAt) ? $delivery->getCreatedAt()->modify('+1 second') : $delivery->getCreatedAt(),
            attempts: $delivery->getAttempts(),
            lastAttemptAt: $delivery->getLastAttemptAt(),
            lastError: $error,
        );

        return true;
    }

    #[\Override]
    public function findPending(int $limit = 100): array
    {
        $pending = array_values(array_filter(
            $this->deliveries,
            fn(WebhookDelivery $delivery): bool => ($delivery->getStatus() === WebhookDeliveryStatus::Pending || $this->is(DeliveryDefect::FindPendingListsFinished))
                && (!isset($this->leases[$delivery->getId()]) || !$this->is(DeliveryDefect::FindPendingSkipsClaimed))
                && ($delivery->getAttempts() <= 0 || !$this->is(DeliveryDefect::FindPendingSkipsAttempted)),
        ));

        $pending = $this->ordered($pending, DeliveryDefect::FindPendingInInsertionOrder, DeliveryDefect::FindPendingBreaksTiesBackwards);

        if (!$this->is(DeliveryDefect::FindPendingIgnoresTheLimit)) {
            $pending = \array_slice($pending, 0, $this->limit($limit, DeliveryDefect::FindPendingReadsAZeroLimitAsNone, DeliveryDefect::FindPendingCutsANegativeLimitFromTheEnd));
        }

        if ($this->is(DeliveryDefect::FindPendingClaims)) {
            foreach ($pending as $delivery) {
                $this->leases[$delivery->getId()] ??= ['at' => new DateTimeImmutable('2026-01-01 00:16:40 UTC'), 'token' => 'listed', 'seconds' => 300];
            }
        }

        return $this->is(DeliveryDefect::FindPendingLeaksTheToken)
            ? array_map(fn(WebhookDelivery $delivery): WebhookDelivery => $delivery->withClaimToken($this->leases[$delivery->getId()]['token'] ?? null), $pending)
            : $pending;
    }

    #[\Override]
    public function claimReady(
        DateTimeImmutable $now,
        array $readyThresholds,
        int $maxAttempts,
        int $leaseSeconds = 300,
        int $limit = 100,
    ): array {
        $ready = array_values(array_filter(
            $this->deliveries,
            fn(WebhookDelivery $delivery): bool => ($delivery->getStatus() === WebhookDeliveryStatus::Pending || $this->is(DeliveryDefect::ClaimTakesFinished))
                && $this->isLeaseFree($delivery->getId(), $now, $leaseSeconds)
                && $this->isReady($delivery, $readyThresholds, $maxAttempts),
        ));

        $ready = $this->ordered($ready, DeliveryDefect::ClaimInInsertionOrder, DeliveryDefect::ClaimBreaksTiesBackwards);

        if (!$this->is(DeliveryDefect::ClaimIgnoresTheLimit)) {
            $ready = \array_slice($ready, 0, $this->limit($limit, DeliveryDefect::ClaimReadsAZeroLimitAsNone, DeliveryDefect::ClaimCutsANegativeLimitFromTheEnd));
        }

        $token = $this->is(DeliveryDefect::ClaimSharesOneToken) ? 'claim' : 'claim-' . ++$this->calls;
        $claimed = [];

        foreach ($ready as $delivery) {
            $this->leases[$delivery->getId()] = ['at' => $now, 'token' => $token, 'seconds' => $leaseSeconds];

            if ($this->is(DeliveryDefect::ClaimCountsAnAttempt)) {
                $delivery = $this->deliveries[$delivery->getId()] = $delivery->withAttempt($now);
            }

            $claimed[] = $this->is(DeliveryDefect::ClaimHandsOutACopyWithoutAToken) ? $delivery : $delivery->withClaimToken($token);
        }

        return $claimed;
    }

    #[\Override]
    public function markDelivered(WebhookDelivery $delivery): bool
    {
        $marked = $this->mark(
            $delivery,
            $this->is(DeliveryDefect::MarkDeliveredWritesFailed) ? WebhookDeliveryStatus::Failed : WebhookDeliveryStatus::Delivered,
            DeliveryDefect::MarkDeliveredKeepsTheOldAttempt,
            DeliveryDefect::MarkDeliveredIgnoresTheToken,
            DeliveryDefect::MarkDeliveredOverwritesAFailedDelivery,
            DeliveryDefect::MarkDeliveredCreates,
            DeliveryDefect::MarkDeliveredSettlesTheWholeClaim,
        );

        return match (true) {
            $this->is(DeliveryDefect::MarkDeliveredAlwaysAnswersTrue) => true,
            $this->is(DeliveryDefect::MarkDeliveredAlwaysAnswersFalse) => false,
            default => $marked,
        };
    }

    #[\Override]
    public function markFailed(WebhookDelivery $delivery): bool
    {
        $marked = $this->mark(
            $delivery,
            $this->is(DeliveryDefect::MarkFailedWritesDelivered) ? WebhookDeliveryStatus::Delivered : WebhookDeliveryStatus::Failed,
            DeliveryDefect::MarkFailedKeepsTheOldAttempt,
            DeliveryDefect::MarkFailedIgnoresTheToken,
            DeliveryDefect::MarkFailedOverwritesADeliveredDelivery,
            DeliveryDefect::MarkFailedCreates,
            DeliveryDefect::MarkFailedSettlesTheWholeClaim,
        );

        return match (true) {
            $this->is(DeliveryDefect::MarkFailedAlwaysAnswersTrue) => true,
            $this->is(DeliveryDefect::MarkFailedAlwaysAnswersFalse) => false,
            default => $marked,
        };
    }

    #[\Override]
    public function releaseClaim(WebhookDelivery $delivery): bool
    {
        $id = $this->id($delivery->getId());
        $stored = $this->deliveries[$id] ?? null;
        $token = $delivery->getClaimToken();
        $lease = $this->leases[$id] ?? null;

        $releasable = $stored !== null
            && $stored->getStatus() === WebhookDeliveryStatus::Pending
            && $lease !== null
            && match (true) {
                $token === null => !$this->is(DeliveryDefect::ReleaseWithoutATokenIsRefused),
                default => $lease['token'] === $token || $this->is(DeliveryDefect::ReleaseIgnoresTheToken),
            };

        if (!$releasable) {
            return $this->is(DeliveryDefect::ReleaseAlwaysAnswersTrue);
        }

        if ($this->is(DeliveryDefect::ReleaseClearsTheWholeClaim)) {
            $this->leases = array_filter($this->leases, static fn(array $other): bool => $other['token'] !== $lease['token']);
        }

        if ($this->is(DeliveryDefect::ReleaseFinishes)) {
            $this->deliveries[$id] = $stored->withStatus(WebhookDeliveryStatus::Failed);
        }

        if ($this->is(DeliveryDefect::ReleaseRemovesTheDelivery)) {
            unset($this->deliveries[$id]);
        }

        if (!$this->is(DeliveryDefect::ReleaseKeepsTheLease)) {
            unset($this->leases[$id]);
        }

        return !$this->is(DeliveryDefect::ReleaseAnswersFalse);
    }

    #[\Override]
    public function getById(string $id): ?WebhookDelivery
    {
        $id = $this->id($id);
        $delivery = $this->deliveries[$id] ?? null;

        if ($delivery === null) {
            return $this->is(DeliveryDefect::GetByIdInventsADelivery)
                ? new WebhookDelivery($id, 'unknown', '', '', WebhookDeliveryStatus::Pending, new DateTimeImmutable('2026-01-01 UTC'))
                : null;
        }

        return $this->is(DeliveryDefect::GetByIdLeaksTheToken) ? $delivery->withClaimToken($this->leases[$id]['token'] ?? null) : $delivery;
    }

    private function mark(WebhookDelivery $delivery, WebhookDeliveryStatus $status, DeliveryDefect $keepsTheOldAttempt, DeliveryDefect $ignoresTheToken, DeliveryDefect $overwritesFinished, DeliveryDefect $creates, DeliveryDefect $settlesTheWholeClaim): bool
    {
        $id = $this->id($delivery->getId());
        $stored = $this->deliveries[$id] ?? null;
        $token = $delivery->getClaimToken();

        if ($stored === null) {
            if ($this->is($creates)) {
                $this->deliveries[$id] = $delivery->withStatus($status)->withClaimToken(null);

                return true;
            }

            return false;
        }

        if ($stored->getStatus() !== WebhookDeliveryStatus::Pending && !$this->is($overwritesFinished)) {
            return false;
        }

        if ($token === null) {
            if (isset($this->leases[$id]) && $this->is(DeliveryDefect::MarkWithoutATokenIsFenced)) {
                return false;
            }
        } elseif (!$this->holds($id, $token) && !$this->is($ignoresTheToken)) {
            return false;
        } elseif ($this->is(DeliveryDefect::MarkOfAnExpiredLeaseIsDropped)
            && isset($this->leases[$id])
            && $delivery->getLastAttemptAt() >= $this->leases[$id]['at']->modify(sprintf('+%d seconds', $this->leases[$id]['seconds']))
        ) {
            return false;
        }

        $settled = [$id];

        if ($token !== null && $this->is($settlesTheWholeClaim)) {
            $settled = array_keys(array_filter($this->leases, static fn(array $lease): bool => $lease['token'] === $token));
        }

        foreach ($settled as $settledId) {
            $current = $this->deliveries[$settledId];
            $source = $this->is($keepsTheOldAttempt) || $settledId !== $id ? $current : $delivery;

            $this->deliveries[$settledId] = new WebhookDelivery(
                id: $settledId,
                eventId: $current->getEventId(),
                eventType: $current->getEventType(),
                endpointUrl: $current->getEndpointUrl(),
                status: $status,
                createdAt: $current->getCreatedAt(),
                attempts: $source->getAttempts(),
                lastAttemptAt: $source->getLastAttemptAt(),
                lastError: $source->getLastError(),
            );
            unset($this->leases[$settledId]);
        }

        return true;
    }

    /**
     * How many deliveries a listing may hand out: none for a limit below one.
     */
    private function limit(int $limit, DeliveryDefect $zeroIsNoLimit, DeliveryDefect $negativeCutsFromTheEnd): ?int
    {
        return match (true) {
            $limit === 0 && $this->is($zeroIsNoLimit) => null,
            $limit < 0 && $this->is($negativeCutsFromTheEnd) => $limit,
            default => max(0, $limit),
        };
    }

    private function overwritesTheStatus(WebhookDeliveryStatus $stored, WebhookDeliveryStatus $given): bool
    {
        return match ($this->defect) {
            DeliveryDefect::SaveWritesPendingOverAFinishedStatus => $given === WebhookDeliveryStatus::Pending,
            DeliveryDefect::SaveWritesAFinishedStatusOverPending => $stored === WebhookDeliveryStatus::Pending,
            default => false,
        };
    }

    private function holds(string $id, string $token): bool
    {
        return ($this->leases[$id]['token'] ?? null) === $token;
    }

    private function isLeaseFree(string $id, DateTimeImmutable $now, int $leaseSeconds): bool
    {
        $lease = $this->leases[$id] ?? null;

        if ($lease === null || $this->is(DeliveryDefect::ClaimIgnoresTheLease)) {
            return true;
        }

        if ($this->is(DeliveryDefect::ClaimLeaseNeverExpires)) {
            return false;
        }

        $seconds = match ($this->defect) {
            DeliveryDefect::ClaimLeaseExpiresASecondLate => $leaseSeconds + 1,
            DeliveryDefect::ClaimLeaseExpiresASecondEarly => $leaseSeconds - 1,
            default => $leaseSeconds,
        };

        return $lease['at'] <= $now->modify(sprintf('-%d seconds', $seconds));
    }

    /**
     * @param array<int, DateTimeImmutable> $thresholds
     */
    private function isReady(WebhookDelivery $delivery, array $thresholds, int $maxAttempts): bool
    {
        $attempts = $delivery->getAttempts();
        $lastAttemptAt = $delivery->getLastAttemptAt();

        if ($attempts > 0 && $this->is(DeliveryDefect::ClaimSkipsAttempted)) {
            return false;
        }

        if ($this->is(DeliveryDefect::ClaimIgnoresTheBackoff)) {
            return true;
        }

        if ($attempts >= $maxAttempts - ($this->is(DeliveryDefect::ClaimHandsOutExhaustedAStepEarly) ? 1 : 0)) {
            if (!$this->is(DeliveryDefect::ClaimSkipsExhausted)) {
                return true;
            }
        }

        if (!$lastAttemptAt instanceof DateTimeImmutable) {
            return true;
        }

        if ($thresholds === []) {
            return !$this->is(DeliveryDefect::ClaimWithoutThresholdsHandsOutNothing);
        }

        ksort($thresholds);
        $lowest = array_key_first($thresholds);
        $highest = array_key_last($thresholds);

        if ($attempts < $lowest) {
            return !$this->is(DeliveryDefect::ClaimSkipsCountsBelowTheLowestThreshold);
        }

        if ($attempts > $highest && $this->is(DeliveryDefect::ClaimSkipsCountsAboveTheHighestThreshold)) {
            return false;
        }

        $applicable = $thresholds[$lowest];

        foreach ($thresholds as $count => $threshold) {
            if ($count <= $attempts) {
                $applicable = $threshold;
            }
        }

        if ($this->is(DeliveryDefect::ClaimUsesTheLowestThresholdOnly)) {
            $applicable = $thresholds[$lowest];
        } elseif ($this->is(DeliveryDefect::ClaimUsesTheHighestThresholdOnly)) {
            $applicable = $thresholds[$highest];
        }

        return $this->is(DeliveryDefect::ClaimBackoffIsStrict) ? $lastAttemptAt < $applicable : $lastAttemptAt <= $applicable;
    }

    /**
     * @param list<WebhookDelivery> $deliveries
     *
     * @return list<WebhookDelivery>
     */
    private function ordered(array $deliveries, DeliveryDefect $insertionOrder, DeliveryDefect $tiesBackwards): array
    {
        if ($this->is($insertionOrder)) {
            return $deliveries;
        }

        $backwards = $this->is($tiesBackwards);

        usort($deliveries, static function (WebhookDelivery $a, WebhookDelivery $b) use ($backwards): int {
            $byAge = $a->getCreatedAt() <=> $b->getCreatedAt();

            if ($byAge !== 0) {
                return $byAge;
            }

            return $backwards ? $b->getId() <=> $a->getId() : $a->getId() <=> $b->getId();
        });

        return $deliveries;
    }

    private function id(string $id): string
    {
        return $this->is(DeliveryDefect::SaveFoldsTheIdCase) || $this->is(DeliveryDefect::SaveFoldsTheIdCaseAndKeepsTheFirst) ? strtolower($id) : $id;
    }

    private function is(DeliveryDefect $defect): bool
    {
        return $this->defect === $defect;
    }
}
