<?php

declare(strict_types=1);

namespace Rasuvaeff\WebhooksTesting\Tests\Support;

/**
 * One way {@see DefectiveDeliveryStorage} breaks the contract.
 */
enum DeliveryDefect
{
    case SaveDropsTheError;
    case SaveDropsTheEventType;
    case SaveDropsTheEventId;
    case SaveMovesCreatedAt;
    case SaveCutsTheUrl;
    case SaveCutsTheError;
    case SaveFoldsTheIdCase;
    case SaveFoldsTheIdCaseAndKeepsTheFirst;
    case SaveKeepsTheFirst;
    case SaveKeepsTheError;
    case SaveWritesPendingOverAFinishedStatus;
    case SaveWritesAFinishedStatusOverPending;
    case SaveForcesNewToPending;
    case SaveOfAClaimedCopyCreates;
    case SaveOfAClaimedCopyIgnoresTheToken;
    case SaveOfAClaimedCopyIsDropped;
    case SaveWithoutATokenClearsTheLease;
    case SaveWithoutATokenIsDroppedUnderALease;
    case GetByIdLeaksTheToken;
    case GetByIdInventsADelivery;
    case FindPendingLeaksTheToken;
    case FindPendingInInsertionOrder;
    case FindPendingBreaksTiesBackwards;
    case FindPendingListsFinished;
    case FindPendingSkipsClaimed;
    case FindPendingSkipsAttempted;
    case FindPendingIgnoresTheLimit;
    case FindPendingClaims;
    case ClaimInInsertionOrder;
    case ClaimBreaksTiesBackwards;
    case ClaimIgnoresTheLimit;
    case ClaimCountsAnAttempt;
    case ClaimHandsOutACopyWithoutAToken;
    case ClaimSharesOneToken;
    case ClaimIgnoresTheLease;
    case ClaimLeaseNeverExpires;
    case ClaimLeaseExpiresASecondLate;
    case ClaimLeaseExpiresASecondEarly;
    case ClaimIgnoresTheBackoff;
    case ClaimBackoffIsStrict;
    case ClaimUsesTheLowestThresholdOnly;
    case ClaimUsesTheHighestThresholdOnly;
    case ClaimSkipsCountsAboveTheHighestThreshold;
    case ClaimSkipsCountsBelowTheLowestThreshold;
    case ClaimWithoutThresholdsHandsOutNothing;
    case ClaimSkipsExhausted;
    case ClaimHandsOutExhaustedAStepEarly;
    case ClaimTakesFinished;
    case ClaimSkipsAttempted;
    case MarkDeliveredKeepsTheOldAttempt;
    case MarkFailedKeepsTheOldAttempt;
    case MarkDeliveredWritesFailed;
    case MarkFailedWritesDelivered;
    case MarkDeliveredOverwritesAFailedDelivery;
    case MarkFailedOverwritesADeliveredDelivery;
    case MarkDeliveredCreates;
    case MarkFailedCreates;
    case MarkDeliveredSettlesTheWholeClaim;
    case MarkFailedSettlesTheWholeClaim;
    case MarkDeliveredIgnoresTheToken;
    case MarkFailedIgnoresTheToken;
    case MarkWithoutATokenIsFenced;
    case MarkOfAnExpiredLeaseIsDropped;
    case ReleaseAlwaysAnswersTrue;
    case ReleaseAnswersFalse;
    case ReleaseKeepsTheLease;
    case ReleaseIgnoresTheToken;
    case ReleaseWithoutATokenIsRefused;
    case ReleaseClearsTheWholeClaim;
    case ReleaseFinishes;
    case ReleaseRemovesTheDelivery;
    case SaveAnswersFalseWhenNothingChanged;
    case SaveAlwaysAnswersTrue;
    case SaveAlwaysAnswersFalse;
    case MarkDeliveredAlwaysAnswersTrue;
    case MarkDeliveredAlwaysAnswersFalse;
    case MarkFailedAlwaysAnswersTrue;
    case MarkFailedAlwaysAnswersFalse;
    case FindPendingReadsAZeroLimitAsNone;
    case FindPendingCutsANegativeLimitFromTheEnd;
    case ClaimReadsAZeroLimitAsNone;
    case ClaimCutsANegativeLimitFromTheEnd;
}
