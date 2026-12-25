<?php

declare(strict_types=1);

namespace Rasuvaeff\WebhooksTesting\Internal;

use Rasuvaeff\Webhooks\NonceStorage;

/**
 * What a replay guard relies on: a nonce is accepted once, and only that
 * exact nonce is refused afterwards.
 *
 * @internal
 */
final class NonceScenarios
{
    public static function unknownNonceIsAbsent(NonceStorage $storage): void
    {
        Check::same($storage->has('nonce-1'), expected: false, what: 'has() of an unknown nonce');
    }

    public static function nonceIsAcceptedOnce(NonceStorage $storage): void
    {
        Check::same($storage->add('nonce-1'), expected: true, what: 'add() of a new nonce');
        Check::same($storage->has('nonce-1'), expected: true, what: 'has() after add()');
        Check::same($storage->add('nonce-1'), expected: false, what: 'a second add() of the same nonce');
        Check::same($storage->has('nonce-1'), expected: true, what: 'has() after a refused add()');
    }

    public static function noncesAreIndependent(NonceStorage $storage): void
    {
        $storage->add('nonce-1');

        Check::same($storage->has('nonce-2'), expected: false, what: 'has() of a nonce that was not added');
        Check::same($storage->add('nonce-2'), expected: true, what: 'add() of a second nonce');
        Check::same($storage->add('nonce-1'), expected: false, what: 'add() of the first nonce after the second');
    }

    public static function caseMatters(NonceStorage $storage): void
    {
        $storage->add('Nonce-A');

        Check::same($storage->has('nonce-a'), expected: false, what: 'has("nonce-a") after add("Nonce-A")');
        Check::same($storage->add('nonce-a'), expected: true, what: 'add("nonce-a") after add("Nonce-A")');
    }

    public static function everyByteMatters(NonceStorage $storage): void
    {
        $storage->add('nonce');

        Check::same($storage->add('nonce '), expected: true, what: 'add() of a nonce that differs by a trailing space');
        Check::same($storage->add('nöncé'), expected: true, what: 'add() of a nonce that differs by accents');
        Check::same($storage->has('nonce '), expected: true, what: 'has() of the nonce with a trailing space');
        Check::same($storage->has(' nonce'), expected: false, what: 'has() of a nonce with a leading space that was not added');
    }

    public static function longNonceIsKeptWhole(NonceStorage $storage): void
    {
        $long = str_repeat('n', 254);

        Check::same($storage->add($long . 'a'), expected: true, what: 'add() of a nonce of 255 characters');
        Check::same($storage->add($long . 'b'), expected: true, what: 'add() of a nonce that differs in its 255th character');
        Check::same($storage->has($long), expected: false, what: 'has() of the first 254 characters of a stored nonce');
    }
}
