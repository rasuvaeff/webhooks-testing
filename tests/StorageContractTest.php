<?php

declare(strict_types=1);

namespace Rasuvaeff\WebhooksTesting\Tests;

use Rasuvaeff\Webhooks\InMemoryDeliveryStorage;
use Rasuvaeff\Webhooks\InMemoryNonceStorage;
use Rasuvaeff\Webhooks\NonceStorage;
use Rasuvaeff\Webhooks\WebhookDeliveryStorage;
use Rasuvaeff\WebhooksTesting\ContractViolationException;
use Rasuvaeff\WebhooksTesting\DeliveryStorageScenario;
use Rasuvaeff\WebhooksTesting\Internal\Check;
use Rasuvaeff\WebhooksTesting\Internal\ClaimScenarios;
use Rasuvaeff\WebhooksTesting\Internal\Deliveries;
use Rasuvaeff\WebhooksTesting\Internal\LeaseScenarios;
use Rasuvaeff\WebhooksTesting\Internal\NonceScenarios;
use Rasuvaeff\WebhooksTesting\Internal\OutcomeScenarios;
use Rasuvaeff\WebhooksTesting\Internal\WriteScenarios;
use Rasuvaeff\WebhooksTesting\NonceStorageScenario;
use Rasuvaeff\WebhooksTesting\StorageContract;
use Rasuvaeff\WebhooksTesting\Tests\Support\DefectiveDeliveryStorage;
use Rasuvaeff\WebhooksTesting\Tests\Support\DefectiveNonceStorage;
use Rasuvaeff\WebhooksTesting\Tests\Support\DeliveryDefect;
use Rasuvaeff\WebhooksTesting\Tests\Support\NonceDefect;
use Testo\Assert;
use Testo\Assert\ExpectNoAssertions;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(StorageContract::class)]
#[Covers(DeliveryStorageScenario::class)]
#[Covers(NonceStorageScenario::class)]
#[Covers(ContractViolationException::class)]
#[Covers(Check::class)]
#[Covers(Deliveries::class)]
#[Covers(WriteScenarios::class)]
#[Covers(ClaimScenarios::class)]
#[Covers(OutcomeScenarios::class)]
#[Covers(LeaseScenarios::class)]
#[Covers(NonceScenarios::class)]
final class StorageContractTest
{
    #[ExpectNoAssertions]
    #[DataProvider('deliveryProvider')]
    public function theCoreInMemoryDeliveryStorageMeetsTheContract(DeliveryStorageScenario $scenario): void
    {
        $scenario->run(static fn(): WebhookDeliveryStorage => new InMemoryDeliveryStorage());
    }

    #[ExpectNoAssertions]
    #[DataProvider('nonceProvider')]
    public function theCoreInMemoryNonceStorageMeetsTheContract(NonceStorageScenario $scenario): void
    {
        $scenario->run(static fn(): NonceStorage => new InMemoryNonceStorage());
    }

    #[ExpectNoAssertions]
    #[DataProvider('deliveryProvider')]
    public function theReferenceDeliveryStorageMeetsTheContract(DeliveryStorageScenario $scenario): void
    {
        $scenario->run(static fn(): WebhookDeliveryStorage => new DefectiveDeliveryStorage());
    }

    #[ExpectNoAssertions]
    #[DataProvider('nonceProvider')]
    public function theReferenceNonceStorageMeetsTheContract(NonceStorageScenario $scenario): void
    {
        $scenario->run(static fn(): NonceStorage => new DefectiveNonceStorage());
    }

    /**
     * The whole matrix, pinned: which scenarios every defect trips and what
     * each of them reports. A scenario that stops noticing a defect, or
     * starts tripping on another check, shows up here.
     *
     * Regenerate with `UPDATE_DEFECT_REPORTS=1 composer test` and read the diff.
     */
    public function theReportsOfEveryDefectArePinned(): void
    {
        $reports = ['delivery' => self::deliveryReports(), 'nonce' => self::nonceReports()];
        $file = __DIR__ . '/fixtures/defect-reports.json';
        $json = json_encode($reports, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";

        if (getenv('UPDATE_DEFECT_REPORTS') === '1') {
            file_put_contents($file, $json);
        }

        Assert::same($json, (string) file_get_contents($file));
    }

    public function everyDefectIsCaughtAndEveryScenarioCanFail(): void
    {
        foreach ([[StorageContract::deliveryScenarios(), self::deliveryReports()], [StorageContract::nonceScenarios(), self::nonceReports()]] as [$scenarios, $matrix]) {
            $toothless = array_fill_keys(array_keys($scenarios), value: true);
            $uncaught = [];

            foreach ($matrix as $defect => $reports) {
                if ($reports === []) {
                    $uncaught[] = $defect;
                }

                foreach (array_keys($reports) as $scenario) {
                    unset($toothless[$scenario]);
                }
            }

            Assert::same($uncaught, []);
            Assert::same(array_keys($toothless), []);
        }
    }

    public function scenariosAreKeyedByTheirNames(): void
    {
        foreach ([...StorageContract::deliveryScenarios(), ...StorageContract::nonceScenarios()] as $name => $scenario) {
            Assert::same($scenario->name, $name);
        }

        Assert::same(\count(StorageContract::deliveryScenarios()), 42);
        Assert::same(\count(StorageContract::nonceScenarios()), 6);
    }

    public function everyScenarioGetsAStorageOfItsOwn(): void
    {
        $built = 0;

        foreach (StorageContract::nonceScenarios() as $scenario) {
            $scenario->run(static function () use (&$built): NonceStorage {
                ++$built;

                return new InMemoryNonceStorage();
            });
        }

        foreach (StorageContract::deliveryScenarios() as $scenario) {
            $scenario->run(static function () use (&$built): WebhookDeliveryStorage {
                ++$built;

                return new InMemoryDeliveryStorage();
            });
        }

        Assert::same($built, 48);
    }

    /**
     * @return iterable<string, array{DeliveryStorageScenario}>
     */
    public static function deliveryProvider(): iterable
    {
        foreach (StorageContract::deliveryScenarios() as $name => $scenario) {
            yield $name => [$scenario];
        }
    }

    /**
     * @return iterable<string, array{NonceStorageScenario}>
     */
    public static function nonceProvider(): iterable
    {
        foreach (StorageContract::nonceScenarios() as $name => $scenario) {
            yield $name => [$scenario];
        }
    }

    /**
     * @return array<string, array<string, string>> defect => scenario => report
     */
    private static function deliveryReports(): array
    {
        $reports = [];

        foreach (DeliveryDefect::cases() as $defect) {
            $reports[$defect->name] = [];

            foreach (StorageContract::deliveryScenarios() as $name => $scenario) {
                try {
                    $scenario->run(static fn(): WebhookDeliveryStorage => new DefectiveDeliveryStorage($defect));
                } catch (ContractViolationException $e) {
                    $reports[$defect->name][$name] = $e->getMessage();
                } catch (\Throwable $e) {
                    $reports[$defect->name][$name] = sprintf('%s: %s', $e::class, $e->getMessage());
                }
            }
        }

        return $reports;
    }

    /**
     * @return array<string, array<string, string>> defect => scenario => report
     */
    private static function nonceReports(): array
    {
        $reports = [];

        foreach (NonceDefect::cases() as $defect) {
            $reports[$defect->name] = [];

            foreach (StorageContract::nonceScenarios() as $name => $scenario) {
                try {
                    $scenario->run(static fn(): NonceStorage => new DefectiveNonceStorage($defect));
                } catch (ContractViolationException $e) {
                    $reports[$defect->name][$name] = $e->getMessage();
                }
            }
        }

        return $reports;
    }
}
