# AGENTS.md — webhooks-testing

Guidance for AI agents working on this package. Read before changing code.

## What this is

Contract checks for storages of `rasuvaeff/webhooks`, as named scenarios that
need no test framework. Namespace: `Rasuvaeff\WebhooksTesting`.

Public API:
- `StorageContract::deliveryScenarios()` — checks of `WebhookDeliveryStorage`.
- `StorageContract::nonceScenarios()` — checks of `NonceStorage`.
- `DeliveryStorageScenario`, `NonceStorageScenario` — `$name`, `run(Closure $factory)`.
- `ContractViolationException`.

Everything under `Internal\` is `@internal`: the scenario bodies
(`WriteScenarios`, `ClaimScenarios`, `OutcomeScenarios`, `LeaseScenarios`,
`NonceScenarios`), the `Check` helpers and the `Deliveries` fixtures.

## Golden rules

1. **Verification is mandatory.** Never claim "done" without a fresh green
   `composer build`. "Should work" does not count.
2. **No suppressions.** No `@psalm-suppress`, no baseline. Fix the root cause.
3. **A check must be able to fail.** Every check in a scenario needs a defect
   in `tests/Support/DefectiveDeliveryStorage.php` or
   `DefectiveNonceStorage.php` that trips it first. A check that no defect
   reaches is removed or reordered, not kept "to be safe": the mutation gate
   treats it as a surviving `MethodCallRemoval`.
4. **Preserve the public contract.** A scenario name is public: consumers see
   it as a data-set name. Update README + tests with any API change.

## Commands

No PHP/Composer on the host — run in Docker via the `composer:2` image.

```bash
docker run --rm -v "$PWD":/app -w /app composer:2 composer build
docker run --rm -v "$PWD":/app -w /app composer:2 composer cs:fix
docker run --rm -v "$PWD":/app -w /app composer:2 composer psalm
docker run --rm -v "$PWD":/app -w /app composer:2 composer test
docker run --rm -v "$PWD":/app -w /app composer:2 composer release-check
```

Or with Make:

```bash
make build
make cs-fix
make psalm
make test
make test-coverage
make mutation
make release-check
```

`make test-coverage` and `make mutation` bootstrap `pcov` inside the
`composer:2` container because the base image has no coverage driver.

## Invariants & gotchas

- **The scenarios take no clock.** `WebhookDeliveryStorage::claimReady()`
  receives `$now`, so a scenario moves time by passing another moment. Do not
  add a clock to a factory: a storage that reads the time on its own for a
  lease is outside the contract.
- **Keys are compared byte for byte.** "ids that differ only in case" and the
  two byte-level nonce scenarios fail on a MySQL or MariaDB table whose key
  column is a `varchar` under the default collation; that is the defect they
  exist to catch, and `rasuvaeff/yii3-webhooks-db` 5.0.0 has it. Do not relax
  them to make such a table pass.
- **A fixture error stays short.** `last_error` is a `text` column of 65,535
  bytes on MySQL; the long-value scenario uses a few kilobytes on purpose.
- **Every outcome has its own defect.** `markDelivered()` and `markFailed()`
  share their code in most storages, but a storage may fence one and not the
  other, so the defects come in pairs (`MarkDeliveredIgnoresTheToken`,
  `MarkFailedIgnoresTheToken`, …). A new check on one of the two methods needs
  its own.
- **`tests/fixtures/defect-reports.json` pins the whole matrix**: which
  scenarios every defect trips and with what report. After a deliberate change
  regenerate it with `UPDATE_DEFECT_REPORTS=1 composer test` and read the
  diff; an unexpected line there is a scenario that changed its meaning.
- **`everyDefectIsCaughtAndEveryScenarioCanFail` holds both directions**: a
  new defect must trip a scenario, a new scenario needs a defect it alone or
  first catches.
- **Fixture arithmetic is excluded from mutation** (`Plus`, `Minus`,
  `Multiplication`, `IncrementInteger`, `DecrementInteger` in
  `infection.json5`, for `*Scenarios` only). The boundaries are pinned by
  named defects instead: a lease that expires a second late or early, a strict
  backoff comparison.
- Fixtures are whole seconds in UTC; ids stay within 32 characters, the
  column width of the database backends.
- The package requires nothing but the core. Do not add a test framework or a
  database driver to `require`.
- Code: `declare(strict_types=1)`, explicit types, `#[\Override]`.
- `examples/` is part of the public contract: keep scripts runnable and update
  `examples/README.md` when example usage changes.
- **CI workflows are SHA-pinned.** Every `uses:` in `.github/workflows/*.yml`
  references a 40-char commit SHA with a `# vN` trailing comment
  (e.g. `actions/checkout@<sha> # v4`). Never revert to floating `@vN` tags.
  Updates go through Dependabot, which bumps the SHA and preserves the comment.
  Workflows also carry `permissions: { contents: read }` at workflow level and
  `persist-credentials: false` on every `actions/checkout` step. Verify with
  `zizmor --persona=auditor .github/` — must report no `unpinned-uses`,
  `excessive-permissions`, or `artipacked` findings.

- **The answers of the writes are part of the contract** (webhooks 1.0).
  `save()`, `markDelivered()`, `markFailed()` and `releaseClaim()` return
  whether the write landed, and `every write says whether it landed` checks
  the answer on both sides of a takeover. A storage that drops a stale write
  correctly but answers `true` fails it — that is the point: the answer is the
  only way a worker learns its lease was lost. The scenario also saves the
  same copy twice: MySQL reports changed rows, not matched ones, so a storage
  that trusts the row count answers `false` for a write that landed.

## When you finish

- Update `README.md` **and `README.ru.md`** (both languages, same commit;
  and `examples/` if usage changed); update `CHANGELOG.md` when releasing.
- Re-run `composer build`; if the change affects public API or release safety,
  also run `make release-check`. Paste the output.
