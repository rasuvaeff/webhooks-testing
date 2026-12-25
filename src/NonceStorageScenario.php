<?php

declare(strict_types=1);

namespace Rasuvaeff\WebhooksTesting;

use Closure;
use Rasuvaeff\Webhooks\NonceStorage;

/**
 * One named check of {@see NonceStorage}.
 *
 * @api
 */
final readonly class NonceStorageScenario
{
    /**
     * @param non-empty-string $name
     * @param Closure(NonceStorage): void $steps
     *
     * @internal build scenarios through {@see StorageContract}
     */
    public function __construct(
        public string $name,
        private Closure $steps,
    ) {}

    /**
     * Runs the scenario against a storage the factory builds for it.
     *
     * The storage must be empty.
     *
     * @param Closure(): NonceStorage $factory
     *
     * @throws ContractViolationException when the storage breaks the contract
     */
    public function run(Closure $factory): void
    {
        ($this->steps)($factory());
    }
}
