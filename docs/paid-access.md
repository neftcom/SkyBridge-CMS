# Purchased service rights

The kernel stores the entitlement independently of Payments in `core_paid_entitlements`; `core_paid_uses` stores committed request identities. The optional module continues to own tariffs, unpaid orders and local order state. Disabling it must not delete purchased rights. No public activation or revocation route, payment provider or automated charge is enabled by the entitlement contract.

- Include `system/core/paid-entitlements.php` in a trusted server consumer. `cms_paid_fulfill_inside` resolves a durable verified settlement by a 128-bit fulfillment identity through a server-owned verifier callback. It returns the canonical existing quote, exact typed resource (kind includes the action, id is a stable non-recycled identity), unique 256-bit settlement receipt identity and authoritative payment timestamp. A quote digest or client success page is not proof of settlement. The callback must not perform network I/O and must read authoritative settlement in the same writer transaction. No production verifier is connected yet.
- A grant binds account, HTTPS origin, service ID, tariff revision and exact resource/action. Service bindings must be fixed in the reviewed order and verified settlement by the future Payments integration; the current unpaid order model is not a resource-bound settlement. Price and currency are committed by the original quote digest. Repeated fulfillment returns the same grant, never credits additional units or resurrects revoked rights; conflicting identities are rejected.
- One-time rights have one unit; timed rights expire exclusively at payment time plus purchased seconds; metered rights have finite balance and optional expiry; unlimited rights have neither limit. Delayed verification does not extend the term. Renewals create independent grants with new verified receipt IDs.
- The consumer uses `cms_paid_access_allowed` only for a live preview and `cms_paid_use_inside` for actual use. Both require the existing public-account predicate and an independent exact resource/action ACL resolver in the same DB snapshot. No paid grant creates or bypasses a role, ban, placement or content restriction. The resource ACL callback is trusted server code; no request-provided authorization flags. Use the existing core ACL function appropriate to the target.
- Each use consumes one unit, if metered, by the atomic receipt-insertion trigger. Non-metered grants are selected before metered grants, then by earliest expiry and stable identity. Request keys are globally unique and bound to the exact target. A replay returns only the historic receipt, not new authorization; execute the domain mutation only for a new receipt and in the same transaction. External execution requires a durable reservation and claim before dispatch, using the existing recovery service. Cross-resource bulk spending and external compensation are not implemented.
- `cms_paid_revoke_inside` requires trusted owner or verified refund/dispute authority for the exact grant and revocation receipt. Revocation is terminal; no existing grant is credited or reactivated. A deleted account detaches retained history and cannot regain it by account recreation.
- Full database backup contains both tables; do not import purchased rights through a selective content/module restore. Restoring an older full snapshot may resurrect previously spent/revoked rights; authoritative provider reconciliation and restore fencing are prerequisites to enabling real payments. Never restore an old commercial snapshot directly into a live merchant site without reconciliation.
- Source qualification: native PDO fixtures target live account policy, exact scope, replay, expiry, balance, rollback, renewal and revocation. Full target runtime, real domain ACL integration, concurrent writers, verified provider settlement and recovery, customer/admin views, refunds/partial refunds, subscriptions and conversation actions remain acceptance or integration work. Do not mark the entire CORE-PAID-ACCESS-01 or MOD-PAYMENTS-01 complete yet.

## Planned non-payment trial provenance

The current SQL contract intentionally requires a verified payment
receipt and a nonzero-price quote. It cannot represent a complimentary
trial without misrepresenting provenance. The next common entitlement
increment must explicitly distinguish administrator-issued trial grants
from payment settlements, reuse the exact-resource and live ACL
boundary, and retain atomic usage and revocation semantics. Any storage
extension requires a reviewed migration, including backup/restore and
the database candidate contract. Do not add a dummy settlement or
substitute a permissive account role for a bounded trial. The trial
implementation remains planned under ACCESS-SERVICES-03.

## Schema 70: administrative trials

The initial schema 70 separates administrator-approved immutable policies in `core_service_trials` from per-account balances in `core_paid_entitlements`. Each group member materializes at most one balance for each policy, with live membership and ACL required for new use. `core_paid_uses` is the common request-identity ledger; trial uses bind the exact service/resource. No synthetic settlement is accepted. Detached principals and revoked policies cannot be revived by replay. Canonical terms and scope checks are shared with the existing trial preview; trusted local callers use `service-trial-store.php`. The selection rule prefers applicable unmetered rights, then a trial rather than a paid metered debit. External work reservation/settlement, administrator UI and production PostgreSQL database-changing packages require separate qualification. Schema 70 is complete in the clean installation; no historical migration is distributed.
