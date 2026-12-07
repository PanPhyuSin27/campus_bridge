# Marketplace transaction API and rollout

The Matched Items page uses both listing IDs and the current terms versions
for Request Item and Offer Item. Item Requests shows incoming and outgoing
Browse requests, matched requests, and offers. The API supplies permitted
actions for each participant. The [M6 design](MARKETPLACE_MATCHED_TRANSACTIONS_DESIGN.md)
covers the previous schema and the design decisions.

## Availability and deployment

Matched **creation** is off by default. `MARKETPLACE_MATCHED_TRANSACTION_CREATION_ENABLED`
controls the new POST create route. Keeping that flag off still allows existing
participants to read or finish existing transactions. AI configuration remains
independent.

### Development rollout checklist

1. Run the read-only `php artisan marketplace:audit-legacy-reservations` on
   the approved pre-migration database. Keep the output of ambiguous or
   missing ownership checks. Resolve anomalies with the database owner and
   repeat the audit. The backfill runs its own check before changing rows.
2. Obtain approval for a consistent database backup. Write it to disk-backed
   storage, verify it can be opened and restored to a disposable environment,
   and record its location and the database identity.
3. Rehearse the two migrations on the verified disposable MySQL server.
   Include empty and populated legacy states, accepted and completed history,
   direct Wanted records, ambiguous ownership and conflicting requests. Check
   the generated columns, unique indexes, foreign keys, backfill and failure
   recovery. Keep the rehearsal output.
4. Run isolated InnoDB concurrency tests with independent connections. Check
   canonical pair uniqueness, one reservation owner per listing, owner-only
   release, notification deduplication, and rollback of partially written
   changes. Treat skipped tests as pending.
5. Coordinate the backend, Vue build, and schema cutover together. Quiesce
   Marketplace writers until both migrations and all writers are updated.
   Existing clients must reload to send revisions and reservation identity.
6. Apply the approved development migrations with both flags off.
   `2026_12_03_081445_expand_marketplace_transaction_schema.php` expands the
   schema. `2026_12_03_081446_migrate_legacy_marketplace_reservations.php`
   backfills reservation ownership before removing the legacy unique index.
   Compare the audit and record counts and confirm both migrations are recorded.
7. For approved controlled testing, enable only
   `MARKETPLACE_MATCHED_TRANSACTION_CREATION_ENABLED` and refresh deployment
   configuration. Use Matched Items to verify rollout visibility. Keep
   `MARKETPLACE_AI_ENABLED` off unless separately approved.
8. Manually exercise both match directions with controlled student accounts.
   Check buyer confirmation, provider scheduling, cancellation and completion,
   both history views, notification navigation, competing requests, and the
   Browse waiting queue. Record the database and browser results.
9. Use the recovery procedure below if the migration or cutover fails.

On your own approved development schema, confirm Laravel's effective host,
port, and schema, and check `php artisan migrate:status` from `backend`.
After the backup restore, audit, and rehearsal succeed, apply the two files
in this order. Skip a migration that is already recorded as applied.

```sh
php artisan migrate --path=database/migrations/2026_12_03_081445_expand_marketplace_transaction_schema.php
php artisan migrate --path=database/migrations/2026_12_03_081446_migrate_legacy_marketplace_reservations.php
php artisan migrate:status
```

Confirm that existing business records and transaction history remain present
and that each active reservation belongs to exactly one appropriate request.
Check for duplicate active pairs in both directions. These migrations assume
the earlier CampusBridge schema is already present.

The isolated MySQL verification passed 14 tests with 274 assertions and zero
skips. The restored development backup had 38 tables and 325 rows before the
rehearsal. The approved local cutover preserved 274 existing business rows
and recorded the two new migrations. Keep individual backup and audit records
with the verified development database rather than in the repository.

### Outstanding security review

The incoming student provisioning code uses a hard-coded default password.
Its credential handling and first-login flow require security review before
deployment.

### Recovery after partial MySQL DDL or rollout failure

Disable matched creation and stop Marketplace writers while assessing the
affected schema. Record the error and compare the migration ledger, table
definitions, foreign keys, generated columns, and indexes with the rehearsal.
MySQL DDL can commit even when the migration fails and its ledger entry is
absent. Verify reservation rows and history too, because the backfill can
commit before the old index is dropped.

If the audit rejected ambiguous legacy rows, resolve them with the database
owner before rerunning the backfill. If earlier DDL already applied part of the
schema, rehearse a forward repair from that exact state on the verified test
database. Apply the reviewed repair with approval, or restore the verified
backup with approval when the pre-cutover dataset can still be restored
without losing accepted writes. Recheck the invariants before reopening
Marketplace traffic. After matched transactions or repeat Browse history exist,
schema rollback may be unsafe. Keep history and use a forward repair.

### Legacy data and rollback

Unambiguous accepted requests on reserved targets get a reservation owned by
that request, with `pending` as the legacy reopening status. A single accepted
request on a sold target with reviewed schedule data becomes `completed`.
Its completion timestamp stays null because the prior schema did not record
that event. The audit stops the backfill for ambiguous ownership, multiple or
missing accepted requests, invalid listing state, or missing confirmation/meeting
data. Owners should reconcile the accepted request and actual availability from
the operational history. The audit does not pick a winner or change a row.

New direct requests target Sale or Donation. Existing direct Wanted records
keep their Browse classification and history. Pending or accepted legacy Wanted
rows can be resolved through the direct lifecycle subject to the same guards.
A terminal attempt remains history. Resubmitting after terminal rejection or
cancellation creates a fresh Browse row with a new ID and revision 1. This
preserves the history while retaining the ability to submit another request.
The existing Browse views still serialize completed requests as accepted with
a sold listing, including their accepted status filter.

The expansion adds `terms_version` on listings and `source_listing_id`,
`intent`, `state_version`, `terms_snapshot`, `completed_at`, `create_key`,
and virtual unique-key components on requests. The reservation table has one
row per listing keyed by `listing_id`, with `listing_request_id` ownership and
`reopen_status`. Foreign keys retain listing and request history. The
virtual key makes each active Wanted/supply pair unique in either direction
and retains direct uniqueness over active buyer/target applications. The
idempotency key is unique per initiator.

A schema rollback is supported on cutover fixtures without matched history or
repeat Browse attempts. It restores the old unique key and completed-as-accepted
storage. It cannot represent matched history, repeat direct histories, or the
new revision and completion metadata. Down refuses matched records and duplicate
historical direct buyer/target combinations. After activation, disabling create
and applying a forward fix preserves history and lets participants resolve live
reservations. A partially applied MySQL DDL migration requires inspection
before a retry because MySQL schema changes can commit independently.

## Matched create and read

Base path `/api/v1/marketplace`. These transaction endpoints use Sanctum,
active-account and student middleware. Private reads and writes conceal
transactions from unrelated users.

```http
POST /api/v1/marketplace/transactions
Idempotency-Key: <UUID>
Content-Type: application/json
```

```json
{
  "intent": "matched_request",
  "source_listing_id": 40,
  "target_listing_id": 41,
  "source_terms_version": 2,
  "target_terms_version": 1,
  "message": "Could I collect it near the library?"
}
```

For a Sale or Donation owner's offer, send `matched_offer`, put the owned
supply in `source_listing_id`, and put the other student's Wanted in
`target_listing_id`. The version fields follow those IDs. The optional message
allows up to 1,000 characters. Fetch current listing details and terms versions
before showing the confirmation dialog. The normal listing and recommendation
listing resources return `terms_version`.

The server validates that the actor owns the source and that both listings
remain eligible and compatible. It derives party roles from intent and
ownership. A successful creation returns `201 {"data": Transaction}`. An
unchanged replay returns `200` with the existing row and its current state.
Keep the original UUID for retrying an unchanged submission. A different
submission uses a different UUID.

- `GET /transactions/{transaction}` returns `{"data": Transaction}`.
- `GET /transactions?box=incoming|outgoing&intent=...&status=...&page=1` returns
  a `data` array with Laravel simple-pagination `links` and `meta`. The default
  box is outgoing. Intent/status are optional and the page size is 12.

`Transaction` contains:

| Fields | Types and use |
| --- | --- |
| `id`, `state_version` | Integers. Submit the version the user reviewed for each action. |
| `intent`, `status` | Intent is `browse_request`, `matched_request` or `matched_offer`. Status is `pending`, `accepted`, `rejected`, `cancelled` or `completed`. |
| `source_listing`, `target_listing` | Listing summary has `id`, `title`, `listing_type`, `price` (decimal string or null), `status`, and `terms_version`. Source is null for Browse. Match summaries preserve the agreed display terms. |
| `initiator`, `recipient`, `buyer_id`, `provider_id` | Party summaries contain integer ID and nullable name. Buyer and provider IDs are server-derived. |
| `viewer_side`, `viewer_role` | `incoming\|outgoing` and `buyer\|provider`. |
| `confirmation`, `pending_stage`, `allowed_actions` | Buyer consent boolean, pending stage `awaiting_buyer_confirmation\|awaiting_schedule\|null`, and available action names. The server revalidates actions on write. |
| `message`, `reason`, `schedule` | Nullable message and outcome code. Schedule is null outside accepted/completed. When present it has `meeting_at`, `seller_phone`, `seller_message`, and nullable `campus_location: {id, name}`. Phone and private notes are null on completed history. |
| `created_at`, `updated_at`, `completed_at` | ISO timestamps or null. Historical completions may have an unknown completion time. |

## Actions and roles

Every request action body includes `expected_state_version` (positive integer).
Actions return `200 {"data": Transaction}`, including a verified immediate
replay of the same effect where the state still agrees. Replays create no new
notification. Pending means no reservation.

| Method and path | Actor and additional fields |
| --- | --- |
| `PATCH /transactions/{id}/confirm` | Buyer confirms pending reviewed terms. A matched Offer requires both terms versions. A Matched Request starts confirmed by the buying initiator. Offer confirmation keeps the row pending. |
| `POST /transactions/{id}/accept` | Provider accepts and schedules after buyer confirmation. Requires `seller_phone`, `campus_location_id`, and `meeting_at` as an ISO timestamp with offset, plus optional `seller_message`. Meeting must be in the future and location active. |
| `PATCH /transactions/{id}/reject` | Target owner declines a pending request or offer. |
| `PATCH /transactions/{id}/cancel` | Initiator cancels pending. Either participant may cancel an accepted match. A Browse buyer can also resolve an accepted direct reservation here if the provider is no longer active. |
| `PATCH /transactions/{id}/release` | Browse provider releases a specific accepted direct reservation. |
| `PATCH /transactions/{id}/complete` | Provider records completion of an accepted, confirmed handover at or after the scheduled meeting. |
| `PATCH /listings/{id}/withdraw` | Active student owner closes their unreserved listing and rejects affected pending rows. No revision body. |
| `PATCH /api/v1/admin/marketplace/transactions/{id}/resolve-unavailable` | Active admin, with the expected transaction revision, can resolve a pending or accepted row when at least one participant is unavailable. The result contains only ID, status and state version. The action uses the same ownership and locking checks for any reservation release. Suspension alone leaves existing reservations intact. |

For a matched acceptance, both listing statuses turn reserved with matching
reservation records. Competing pending matches touching either listing and
competing direct requests on that supply are rejected in the same commit.
A direct acceptance only reserves its target, rejects overlapping matches, and
leaves other direct requests in the queue. Cancellation or release reopens only
owned eligible reservations and never revives rejected competitors. Completion
changes a matched Sale to sold, a matched Donation to closed, and its Wanted
to closed. Completion records the provider's action as reported. Reserved
listings reject material edits, ownership changes, withdrawal and deletion.
On unreserved edits, changed terms invalidate pending matched proposals and
require reconfirmation for existing Browse requests where applicable.

Legacy Browse create still uses `POST /listings/{listing}/requests` with an
optional message. Legacy confirm, cancel and accept keep their existing
URLs/bodies plus `expected_state_version`. Legacy rejection uses the existing
status endpoint with that revision. Legacy
`PATCH /listings/{listing}/release-schedule` and
`PATCH /listings/{listing}/complete` additionally need
`listing_request_id`. They reject matched transactions and stale attempts.
The Vue Browse client now sends these fields and refreshes query data after
actions settle.

### Error handling

- `401` unauthenticated, `403` wrong account/role or forbidden participant
  action, `404` concealed/missing source or transaction, or matched create
  disabled.
- `422` validation errors including an invalid listing pair or schedule.
  Legacy direct creation retains validation errors for duplicate or unavailable
  requests.
- `409` domain errors with `code`, including `active_pair_exists`,
  `direct_request_exists`, `idempotency_key_reused`,
  `listing_terms_changed`, `listing_reserved`, `listing_unavailable`,
  `buyer_confirmation_required`, `meeting_not_reached`,
  `participant_unavailable`, `reservation_inconsistent`,
  `invalid_transition`, and `stale_transaction`. Show the issue and refresh
  rather than automatically resubmitting against a new revision.
- `428 precondition_required` for missing expected action revision or legacy
  listing-scoped transaction identity. `503 transaction_busy` for a recognized
  concurrency failure after whole-transaction retries.

## Recommendations, notifications, and M8

The API hides active exact pairs both ways and continues to block a Browse
request's buyer/supply combination. It filters unavailable listings and
inactive owners before scoring. One batched transaction lookup covers the
source page. The candidate window still applies and an excluded exact pair
can shorten the returned group. Rankings and embedding identities are
preserved. A status transition does not change the content of title embeddings.

Database notifications use the existing polymorphic inbox rows. Deterministic
IDs derive from transaction, revision, event, and recipient. A failed transition
rolls back notifications with its other writes. Notification payloads exclude
private messages and contact details.

The shared notifications inbox shows Marketplace events alongside Peer Learning
notifications. Reading an event updates the same account-specific unread count.
Marketplace events link to `/my-requests?transaction={id}`, where Laravel checks
participant access again. The compatibility feed at
`GET /transaction-notifications` still reads the same stored events.

The Vue client uses the recommendation response's
`meta.matched_creation_enabled` for Request Item and Offer Item. History and
lifecycle controls remain available while creation is off. An uncertain create
can be retried with its original payload and UUID within the current browser
session. After a reload, check Outgoing in Item Requests for a submitted attempt.
On stale actions, the page refreshes details and requires a new confirmation.
Successful mutations refresh the recommendation queries, Marketplace listings,
affected listing details, request histories and the notification inbox.

The test-only InnoDB harness requires the separately verified test server at
`127.0.0.1:13307`, with `CAMPUSBRIDGE_MYSQL_CONCURRENCY=1` and the actual
`CAMPUSBRIDGE_MYSQL_SERVER_UUID`. Run the targeted
`MarketplaceTransactionMySqlTest.php` with direct `vendor/bin/phpunit` after
confirming isolation. Run the remaining fault-injected deadlock checks there
before rollout. The harness is opt-in and does not accept the development port.
