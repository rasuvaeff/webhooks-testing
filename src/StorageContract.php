<?php

declare(strict_types=1);

namespace Rasuvaeff\WebhooksTesting;

use Rasuvaeff\Webhooks\NonceStorage;
use Rasuvaeff\Webhooks\WebhookDeliveryStorage;
use Rasuvaeff\WebhooksTesting\Internal\ClaimScenarios;
use Rasuvaeff\WebhooksTesting\Internal\LeaseScenarios;
use Rasuvaeff\WebhooksTesting\Internal\NonceScenarios;
use Rasuvaeff\WebhooksTesting\Internal\OutcomeScenarios;
use Rasuvaeff\WebhooksTesting\Internal\WriteScenarios;

/**
 * The contracts of `rasuvaeff/webhooks` storages as named scenarios.
 *
 * Feed them to the data provider of any test framework: each scenario takes a
 * factory of an empty storage and throws {@see ContractViolationException}
 * when the storage answers differently from what the contract says.
 *
 * What the scenarios cannot see stays with the backend's own tests: two
 * processes claiming at once, two processes adding one nonce at once, and the
 * cleanup of old rows.
 *
 * @api
 */
final class StorageContract
{
    /**
     * Checks of {@see WebhookDeliveryStorage}: what the dispatcher and a
     * worker rely on.
     *
     * @return array<non-empty-string, DeliveryStorageScenario> keyed by scenario name
     */
    public static function deliveryScenarios(): array
    {
        $steps = [
            'a saved delivery is read back unchanged' => WriteScenarios::readsBackUnchanged(...),
            'an unknown id has no delivery' => WriteScenarios::unknownIdIsAbsent(...),
            'a new delivery keeps the status it was saved with' => WriteScenarios::newDeliveryKeepsItsStatus(...),
            'saving again updates the attempt' => WriteScenarios::savingAgainUpdatesTheAttempt(...),
            'save leaves the status of a stored delivery' => WriteScenarios::saveLeavesTheStatus(...),
            'ids that differ only in case are different deliveries' => WriteScenarios::idsDifferingInCaseAreDifferent(...),
            'a long URL and a long error are kept whole' => WriteScenarios::longValuesAreKept(...),
            'findPending lists pending deliveries oldest first' => WriteScenarios::findPendingListsOldestFirst(...),
            'findPending lists claimed and waiting deliveries and claims nothing' => WriteScenarios::findPendingClaimsNothing(...),
            'claimReady hands out the oldest first' => ClaimScenarios::handsOutOldestFirst(...),
            'a claimed delivery stays pending' => ClaimScenarios::claimedStaysPending(...),
            'claimReady honours the limit' => ClaimScenarios::honoursLimit(...),
            'a limit below one claims and lists nothing' => ClaimScenarios::limitBelowOneAsksForNothing(...),
            'a lease holds until it expires' => ClaimScenarios::leaseHoldsUntilItExpires(...),
            'every claimReady call has its own token' => ClaimScenarios::everyCallHasItsOwnToken(...),
            'claimReady skips a delivery still waiting for its next attempt' => ClaimScenarios::skipsBackoff(...),
            'every attempt count has its own threshold' => ClaimScenarios::everyAttemptCountHasItsThreshold(...),
            'the highest threshold covers larger attempt counts' => ClaimScenarios::highestThresholdCoversLargerCounts(...),
            'an attempt count below the lowest threshold is ready' => ClaimScenarios::countBelowTheLowestThresholdIsReady(...),
            'without thresholds every pending delivery is ready' => ClaimScenarios::withoutThresholdsEverythingIsReady(...),
            'claimReady hands out a delivery that is out of attempts' => ClaimScenarios::handsOutExhausted(...),
            'claimReady skips finished deliveries' => ClaimScenarios::skipsFinished(...),
            'a stored copy carries no claim token' => ClaimScenarios::storedCopyCarriesNoToken(...),
            'markDelivered records the outcome' => OutcomeScenarios::markDeliveredRecordsTheOutcome(...),
            'markFailed records the outcome' => OutcomeScenarios::markFailedRecordsTheOutcome(...),
            'a finished delivery stays finished' => OutcomeScenarios::finishedStaysFinished(...),
            'a worker write never creates a delivery' => OutcomeScenarios::workerWriteNeverCreates(...),
            'an outcome touches only its own delivery' => OutcomeScenarios::outcomeTouchesOnlyItsDelivery(...),
            'a copy without a token is not fenced' => OutcomeScenarios::copyWithoutATokenIsNotFenced(...),
            'releaseClaim frees the lease' => LeaseScenarios::releaseFreesTheLease(...),
            'a release touches only its own delivery' => LeaseScenarios::releaseTouchesOnlyItsDelivery(...),
            'releaseClaim needs a lease' => LeaseScenarios::releaseNeedsALease(...),
            'releaseClaim without a token clears the lease' => LeaseScenarios::releaseWithoutATokenClearsTheLease(...),
            'a claimed copy saves its attempt and keeps the lease' => LeaseScenarios::claimedCopySavesItsAttempt(...),
            'save without a token leaves the lease' => LeaseScenarios::saveWithoutATokenLeavesTheLease(...),
            'every write says whether it landed' => LeaseScenarios::writesSayWhetherTheyLanded(...),
            'a copy whose lease was released is dropped' => LeaseScenarios::releasedCopyIsDropped(...),
            'a claimed copy of a finished delivery is dropped' => LeaseScenarios::finishedCopyIsDropped(...),
            'an expired lease nobody took over still belongs to its worker' => LeaseScenarios::expiredLeaseStillBelongsToItsWorker(...),
            'a save under a lost lease is dropped' => LeaseScenarios::lateSaveIsDropped(...),
            'an outcome under a lost lease is dropped' => LeaseScenarios::lateOutcomeIsDropped(...),
            'a release under a lost lease leaves the lease' => LeaseScenarios::lateReleaseLeavesTheLease(...),
        ];

        $scenarios = [];

        foreach ($steps as $name => $step) {
            $scenarios[$name] = new DeliveryStorageScenario($name, $step);
        }

        return $scenarios;
    }

    /**
     * Checks of {@see NonceStorage}: what the replay guard relies on.
     *
     * @return array<non-empty-string, NonceStorageScenario> keyed by scenario name
     */
    public static function nonceScenarios(): array
    {
        $steps = [
            'an unknown nonce is absent' => NonceScenarios::unknownNonceIsAbsent(...),
            'a nonce is accepted once' => NonceScenarios::nonceIsAcceptedOnce(...),
            'nonces are independent' => NonceScenarios::noncesAreIndependent(...),
            'nonces that differ only in case are different' => NonceScenarios::caseMatters(...),
            'every byte of a nonce matters' => NonceScenarios::everyByteMatters(...),
            'a nonce of 255 characters is kept whole' => NonceScenarios::longNonceIsKeptWhole(...),
        ];

        $scenarios = [];

        foreach ($steps as $name => $step) {
            $scenarios[$name] = new NonceStorageScenario($name, $step);
        }

        return $scenarios;
    }
}
