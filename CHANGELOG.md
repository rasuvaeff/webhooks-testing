# Changelog

## 0.2.0 — 2026-12-25

- **Breaking: needs `rasuvaeff/webhooks` ^1.0**, where `save()`, `markDelivered()` and `markFailed()` of `WebhookDeliveryStorage` return `bool`.
- Two new delivery scenarios, 48 in all with the nonce ones: every write says whether it landed — `true` from the worker that holds the lease, `false` once another worker took the delivery over, for a delivery that is already finished and for one the storage does not hold; and a limit below one claims and lists nothing.

## 0.1.0 — 2026-12-25

- Initial release: 40 scenarios for `WebhookDeliveryStorage` and 6 for `NonceStorage` of `rasuvaeff/webhooks` ^0.1, with no test framework dependency.
