<?php

declare(strict_types=1);

namespace Rasuvaeff\WebhooksTesting\Tests\Support;

/**
 * One way {@see DefectiveNonceStorage} breaks the contract.
 */
enum NonceDefect
{
    case HasAlwaysAnswersTrue;
    case HasAlwaysAnswersFalse;
    case AddAlwaysAnswersTrue;
    case AddAlwaysAnswersFalse;
    case AddDoesNotStore;
    case AddForgetsTheOthers;
    case RefusedAddForgetsTheNonce;
    case HasMatchesByPrefix;
    case FoldsCase;
    case IgnoresTrailingSpaces;
    case IgnoresLeadingSpaces;
    case FoldsAccents;
    case CutsAt254;
    case CutsAt200;
}
