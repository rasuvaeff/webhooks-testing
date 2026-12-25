<?php

declare(strict_types=1);

/**
 * Runs both contracts against the core's in-memory storages, then against a
 * nonce storage with a defect, and prints what the scenarios report.
 *
 * Run: php examples/custom-storage.php
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use Rasuvaeff\Webhooks\InMemoryDeliveryStorage;
use Rasuvaeff\Webhooks\InMemoryNonceStorage;
use Rasuvaeff\Webhooks\NonceStorage;
use Rasuvaeff\WebhooksTesting\ContractViolationException;
use Rasuvaeff\WebhooksTesting\StorageContract;

/**
 * Compares nonces the way a case-insensitive database column does.
 */
final class CaseFoldingNonceStorage implements NonceStorage
{
    /** @var array<string, true> */
    private array $nonces = [];

    public function has(string $nonce): bool
    {
        return isset($this->nonces[strtolower($nonce)]);
    }

    public function add(string $nonce): bool
    {
        if ($this->has($nonce)) {
            return false;
        }

        return $this->nonces[strtolower($nonce)] = true;
    }
}

/**
 * @param array<string, object> $scenarios
 */
$run = static function (string $title, array $scenarios, Closure $factory): void {
    $failed = 0;

    echo $title, "\n";

    foreach ($scenarios as $name => $scenario) {
        try {
            $scenario->run($factory);
        } catch (ContractViolationException $violation) {
            ++$failed;
            echo "  FAIL  {$name}\n        {$violation->getMessage()}\n";
        }
    }

    printf("  %d of %d scenarios pass\n\n", count($scenarios) - $failed, count($scenarios));
};

$run('InMemoryDeliveryStorage', StorageContract::deliveryScenarios(), static fn() => new InMemoryDeliveryStorage());
$run('InMemoryNonceStorage', StorageContract::nonceScenarios(), static fn() => new InMemoryNonceStorage());
$run('CaseFoldingNonceStorage', StorageContract::nonceScenarios(), static fn() => new CaseFoldingNonceStorage());
