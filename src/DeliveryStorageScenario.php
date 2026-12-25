<?php

declare(strict_types=1);

namespace Rasuvaeff\WebhooksTesting;

use Closure;
use Rasuvaeff\Webhooks\WebhookDeliveryStorage;

/**
 * One named check of {@see WebhookDeliveryStorage}.
 *
 * @api
 */
final readonly class DeliveryStorageScenario
{
    /**
     * @param non-empty-string $name
     * @param Closure(WebhookDeliveryStorage): void $steps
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
     * The storage must be empty. It needs no clock: every moment a scenario
     * works with is passed to the storage as an argument.
     *
     * @param Closure(): WebhookDeliveryStorage $factory
     *
     * @throws ContractViolationException when the storage breaks the contract
     */
    public function run(Closure $factory): void
    {
        ($this->steps)($factory());
    }
}
