# M6 Marketplace matched transactions design

**Historical M6 proposal.** The current API, schema rollout, and recovery
instructions are in the [Marketplace transaction guide](MARKETPLACE_TRANSACTION_API.md).

Workspace `feature/marketplace-two-way-matching` at `b2da649`.

Verified using current Laravel and Vue source, registered routes, migration definitions, and live local MySQL schema metadata. The metadata probe used a read-only transaction and returned MySQL 8.4.13, InnoDB, and `REPEATABLE-READ`. The audit read table definitions and table names. M6 creates this document only.

## 1. Existing transaction architecture

| Area | Verified behavior |
| --- | --- |
| Entry points | The versioned Marketplace request routes use Sanctum and active-account middleware. They include listing-scoped create and incoming reads, outgoing `my-requests`, request-scoped confirm, accept, reject and cancel, and listing-scoped release and complete. The request routes have no explicit student-role middleware. The three recommendation routes do have it. The duplicate listing and category resource registrations resolve to Sanctum only in Laravel's route list. Those registrations are outside this checkpoint. |
| Controllers and validation | `ListingRequestController` delegates to `ListingRequestService` and serializes through `ListingRequestResource`. Create accepts an optional string message up to 1,000 characters. Index supports the four existing statuses. The status validator accepts `accepted` or `rejected`, but the service directs acceptance to the scheduling action. Its form validates a phone up to 30 characters, an active campus location, an optional note up to 2,000 characters, and a future meeting. |
| Authorization | The current service tests requester identity and target ownership inline. There is no dedicated request policy. Several authorization failures use Laravel validation errors. The listing policy permits active students and admins to view and create listings. Its `view` check is about the viewer and does not evaluate the listing owner's account status. Student editing is allowed on owned listings other than sold, and student deletion is allowed for owned listings at the policy layer. The database restricts deletion of referenced listings. |
| Storage and relations | `ListingRequest` belongs to the target `listing`, `requester`, and optional campus location. `MarketplaceListing` belongs to its user and category, has images and incoming requests, and relates to users who saved it. The repository looks up a direct request by target listing and requester. The resource includes the target listing and public party information with scheduling fields and the confirmation boolean. It has no source, intent, participant roles, or explicit completion field. |
| Vue | Browse and the listing detail page use `ListingRequestForm` with the target ID and a message. The modal checks current user and the user's pending or accepted requests, and withholds the form for Wanted listings. Item Requests is outgoing history with pending cancel/reconfirm and schedule viewing. My Listings links to a listing-scoped Seller Requests screen for incoming accept/schedule, reject, release, and complete. These screens treat requester as buyer and target owner as seller. Matched Items carries `sourceListingId` and `candidateListingId` into a read-only details modal with both directions intact. |
| Notifications | `User` uses `Notifiable` and a polymorphic relation to the app's `Notification` model. That model disables automatic Eloquent timestamps because the table has only `created_at`. The inspected Marketplace writes have no notification dispatch. The navbar and dashboard contain notification UI placeholders. The scheduled commands in `routes/console.php` concern mentoring. |
| Test coverage | The Marketplace matching and recommendation tests cover visibility, blocked requests, and read-only results. The recommendation API test also checks an existing incoming request read. The repository has no Marketplace transaction concurrency test. The opt-in Mentor and Peer Learning tests demonstrate separate Laravel HTTP-kernel worker processes, fixture barriers, server UUID verification, and disposable schemas. |

[routes](routes/api.php), [request controller](app/Http/Controllers/Api/V1/Marketplace/ListingRequestController.php), [transaction service](app/Services/Marketplace/ListingRequestService.php), [repository](app/Repositories/Eloquent/Marketplace/ListingRequestRepository.php), [request resource](app/Http/Resources/Marketplace/ListingRequestResource.php), [listing policy](app/Policies/MarketplaceListingPolicy.php), [existing request form](../frontend/src/features/marketplace/components/ListingRequestForm.vue), [Item Requests](../frontend/src/features/marketplace/pages/MyRequestsPage.vue), [incoming requests](../frontend/src/features/marketplace/pages/SellerRequestsView.vue), [Matched Items](../frontend/src/features/marketplace/pages/MatchedItemsPage.vue), [MySQL worker harness](tests/Support/InteractsWithIsolatedMySql.php).

### Existing lifecycle

| Action | Verified transition and side effects |
| --- | --- |
| Create direct request | A signed-in active account can request an available `pending` or `active` target it does not own. The service does not check the listing type, despite the Vue action being withheld on Wanted. Existing pending and accepted rows block another request. Rejected or cancelled rows are reused with a new message and `pending` status. That update leaves the old confirmation and schedule fields as they were. Fresh confirmation defaults to true in MySQL. The check and write are separate, with the database unique index as the final duplicate barrier. |
| Edit a listing | The edit takes a listing row lock. It resets incoming pending confirmation to false. An incoming accepted request returns to pending with schedule fields cleared and confirmation false. A reserved listing reopens as pending. This operates on `listing_id` only. The current edit path also performs image uploads inside its transaction. |
| Confirm | The requester confirms an updated pending listing. The service locks target then request. Setting an already true flag is a no-op. This is consent to proceed to scheduling. |
| Accept and schedule | The target owner locks target then request. Target must be pending or active, request pending, and confirmation true. The service stores the meeting details, sets request to accepted, then sets target to reserved. Other pending requests remain pending. |
| Reject or cancel | The target owner rejects pending requests. The requester cancels pending requests. These paths use the bound request instance and lack the acceptance lock protocol, so their state checks can race acceptance. |
| Release | The target owner locks a reserved listing then the first accepted incoming request. It changes accepted to rejected and listing to pending. Existing schedule fields remain on the row. Buyer cancellation of accepted direct requests is unavailable. |
| Complete | The target owner locks a reserved listing then the first accepted incoming request, sets listing to sold, and rejects other pending requests on that target. The winning request stays accepted. The code checks for an accepted row, with no `meeting_at` time gate or separate handover acknowledgment. |
| Withdraw or delete | Listing deletion removes image rows and attempts a hard delete within a transaction. A request's target FK prevents deletion of a referenced listing. Deletion is the current mechanism for removing a listing. The current admin account path revokes tokens for a non-active user and soft-deletes users on account deletion. Marketplace reservations have no suspension cleanup. |

The main integration risks are the overloaded requester/owner roles, lifecycle writes with inconsistent locks, and listing-level release/complete selecting whichever acceptance is current. Adding a source FK alone would leave each of those issues open. [Transaction service](app/Services/Marketplace/ListingRequestService.php) · [Listing edit/delete service](app/Services/Marketplace/MarketplaceListingService.php) · [Account management](app/Services/Admin/UserManagementService.php)

## 2. Verified schema

The following definitions were checked against the repository migrations and live `SHOW CREATE TABLE`. Unsigned bigint IDs below are `BIGINT UNSIGNED`. Core Marketplace tables use InnoDB with `utf8mb4_unicode_ci`.

| Table | Columns and defaults | Keys, relationships and delete behavior |
| --- | --- | --- |
| `marketplace_listings` | Auto-increment `id`. Required `user_id`, `category_id`, `title VARCHAR(180)`, `listing_type ENUM(sale,donation,wanted)`. Nullable `description TEXT`, `price DECIMAL(12,2)`, `condition ENUM(new,like_new,good,fair,poor)`. Status `ENUM(pending,active,reserved,sold,closed,rejected)` defaults to pending. Nullable timestamps default to current time, with auto-update on `updated_at`. | PK id. Indexes `(user_id,created_at)`, `(category_id,status)`, `(status,created_at)`, `(listing_type,status)`. User and category FKs restrict deletion and cascade key updates. Check `price IS NULL OR price >= 0`. The service additionally validates price by listing type. |
| `listing_requests` | Auto-increment `id`. Required `listing_id`, `requester_id`. Nullable `message TEXT`, `rejection_reason VARCHAR(255)`, `seller_phone VARCHAR(30)`, `seller_message TEXT`, `campus_location_id`, `meeting_at DATETIME`. Status `ENUM(pending,accepted,rejected,cancelled)` defaults to pending. `confirmation TINYINT(1) NOT NULL DEFAULT 1`. Nullable current timestamps with auto-update on `updated_at`. | PK id, unique `(listing_id,requester_id)`, and indexes `(requester_id,status)`, `(listing_id,status)`, `(campus_location_id)`. Target and requester FKs restrict deletes and cascade key updates. Campus FK sets null on delete. The row has no source ID, intent, completed status, or uniqueness for accepted fulfillment. |
| `marketplace_categories` | Auto-increment `id`. Required `name VARCHAR(100)`. Nullable `description TEXT` and current timestamps with auto-update on `updated_at`. | PK id, unique name. Deletion is restricted while referenced by a listing. |
| `marketplace_listing_images` | Auto-increment `id`. Required `listing_id`, `cloudinary_public_id VARCHAR(255)`, `cloudinary_asset_id VARCHAR(64)`. Nullable `url VARCHAR(2048)`. Resource type enum `image` and delivery type enum `upload,private,authenticated` default to image and upload. Unsigned smallint `sort_order` defaults to 1. Timestamps follow listings. | PK id, unique asset ID, unique `(resource_type,delivery_type,public_id)` using the stored Cloudinary column names, and unique `(listing_id,sort_order)`. Listing FK restricts delete and cascades ID updates. |
| `marketplace_listing_saves` | Auto-increment `id`. Required `user_id`, `marketplace_listing_id`. Nullable timestamps. | PK id, unique `(user_id,marketplace_listing_id)`, and index on listing FK. Both parent deletes cascade. |
| `campus_locations` | Auto-increment `id`. Required `name VARCHAR(255)`. Nullable `building VARCHAR(255)`, `description TEXT`, and timestamps. `is_active TINYINT(1)` defaults to 1. | PK id. Location is optional on a request and becomes null if deleted. |
| `notifications` | `id CHAR(36)`. Required `type VARCHAR(255)`, `notifiable_type VARCHAR(255)`, `notifiable_id BIGINT UNSIGNED`, `data JSON`. Nullable `read_at` and `created_at` timestamps. `created_at` defaults to current time. | PK id and indexes on `(notifiable_type,notifiable_id)` and `read_at`. The relation is polymorphic and has no user FK. |

There is no separate Marketplace offers, confirmation, reservation, or fulfillment table. Confirmation is on `listing_requests`. The live audit checked definitions, so existing data anomalies and migration backfill counts remain a future preflight. [Marketplace migrations](database/migrations)

## 3. Proposed model and authorization

Keep one transaction history in `listing_requests`. Keep `listing_id` as the target and `requester_id` as the authenticated initiator. Add an immutable `intent` and a nullable `source_listing_id`. Derive buyer, provider, and the canonical Wanted/supply pair from the type-checked intent and listing ownership at creation. Treat listing ownership as immutable in the transaction path. Use `recipient` for the target owner. A supply listing is a Sale or Donation listing.

| Intent | Initiator | Target owner | Row example |
| --- | --- | --- | --- |
| `browse_request` | Buyer | Provider of the target | requester A, target #41, source null |
| `matched_request` | Wanted owner and buyer | Supply owner and provider | requester A, target #41, source #40 |
| `matched_offer` | Supply owner and provider | Wanted owner and buyer | requester B, target #40, source #41 |

For either matched intent, require an active student actor who owns the source and an active student counterparty who owns the target. Verify the two IDs and owners differ, statuses are pending or active, listing types are opposite in the requested direction, categories match, the listing policy allows access, and the pair passes the current deterministic incompatibility check. Recheck under locks on creation and scheduling. Reuse the incompatibility outcome from the matching scorer's preparation step. AI, relevance thresholds, and appearance in a prior recommendation response play no part in authorizing a transaction.

Capture a versioned snapshot of the terms the user viewed. The server compares the submitted source and target versions with locked rows and stores its own snapshot. Matched Request Item starts with buyer confirmation true because the buyer submitted the reviewed terms. Matched Offer Item starts with it false. The Wanted owner can **Accept offer** to confirm the reviewed terms. The offer remains pending until the provider schedules it. That step keeps scheduling and the seller's phone with the provider in both directions.

| Actor | Create and view | Pending actions | Accepted actions |
| --- | --- | --- | --- |
| Matched Request initiator and source owner | Create against another student's supply and view own history | Cancel. Creation records the buyer's confirmation. | Cancel before completion. |
| Matched Request recipient and target owner | View incoming history | Reject or accept and schedule, with buyer confirmation. | Cancel or complete as provider. |
| Matched Offer initiator and source owner | Create against another student's Wanted and view own history | Withdraw. After buyer confirmation, schedule to make it accepted. | Cancel or complete as provider. |
| Matched Offer recipient and target owner | View incoming history | Reject or confirm acceptance of reviewed terms. | Cancel before completion. |
| Browse parties | Buyer creates without a source. Buyer and target owner can view. | Buyer cancels or reconfirms after edit. Target owner rejects or accepts and schedules. | Target owner can release or complete. |
| Unrelated active student | Can browse public listings subject to policy. A private transaction ID returns `404`. | No transaction actions. | No transaction actions. |
| Suspended or inactive user, unsupported role, guest | New matched APIs return `403` for account/role restrictions or `401` for missing authentication. | No transaction actions. | No transaction actions. |
| Marketplace suspension reconciliation | Internal worker or operator path only. | Reject affected pending transactions. | Release only proven reservations and close the unavailable party's listing. |

Use a transaction policy for participant permissions. Missing, foreign-owned, or hidden source IDs and private transactions share a concealed `404`. An authenticated participant attempting an action reserved for the other participant receives `403`. Authorized participants can read their history after either listing becomes unavailable or the counterparty is suspended. Mutations revalidate the current actor on the writer connection. A cancellation or cleanup path can run with an unavailable counterparty where it releases existing commitments safely.

## 4. Proposed storage and migration

| Object | Specification |
| --- | --- |
| `listing_requests.source_listing_id` | Nullable unsigned bigint FK to `marketplace_listings.id`. Restrict deletion to preserve history. Treat keys as immutable and use restrictive update semantics for this new FK. Index `(source_listing_id,status,id)` for finding competing transactions in the source role. Existing `(listing_id,status)` covers the target lookup. |
| `intent` | Required enum `browse_request,matched_request,matched_offer`, default `browse_request`. A null source means Browse. Matched intents require a source and distinct source and target. Derive roles on the server and enforce intent/source consistency in the guarded service. |
| State and consent | Append `completed` to the request status enum. Add nullable `completed_at DATETIME(6)` and a required unsigned `state_version BIGINT DEFAULT 1`. Increment the version for each actual status, confirmation, or schedule change, including a legacy reopen. Use the existing confirmation flag for consent and the nullable rejection reason for stable machine codes on rejected rows. Keep the current listing status enum. |
| Terms | Add required `marketplace_listings.terms_version BIGINT UNSIGNED DEFAULT 1`. Bump on material edits to title, description, category, type, price, condition, or images. Status-only transitions leave terms versions intact. Add nullable `listing_requests.terms_snapshot JSON` for matched rows. Store the two versions and minimal terms in the snapshot: listing IDs, titles, types, category IDs, condition and decimal price. Legacy rows can retain null. Preserve these snapshots with completed and rejected match history. |
| Create replay | Add nullable `create_key CHAR(36)` in ASCII binary collation, unique with `requester_id`. Normalize the matched create UUID. A replay compares intent, both listing IDs, both snapshot versions, and normalized message with the immutable submitted values. Existing Browse rows have no key. |
| Direct uniqueness | Add virtual nullable `browse_requester_id` equal to requester for `browse_request` and null otherwise. Create unique `(listing_id,browse_requester_id)` before dropping `uq_listing_requests_listing_requester`. This retains one reusable direct row per user and target while allowing multiple different Wanted/supply pairs. |
| Matched uniqueness | Add virtual nullable `active_wanted_id` and `active_supply_id` with a composite unique index. For matched rows in pending or accepted, derive Wanted/source and supply/target for a request, and Wanted/target and supply/source for an offer. Return null for all other rows. Use both exact IDs, with no hash or direction in the unique key. |
| `marketplace_listing_reservations` | One row per reserved listing. `listing_id BIGINT UNSIGNED PRIMARY KEY` references the listing, `listing_request_id BIGINT UNSIGNED NOT NULL` references the winning request with an index, and `reopen_status ENUM(pending,active) NOT NULL` records the status to restore when applicable. Use restrictive deletion for both FKs. A matched acceptance owns two rows and a Browse acceptance one. Insert both rows and update their listing statuses in one transaction. |

InnoDB supports unique secondary indexes on virtual generated columns and permits multiple nulls in a unique index. Use virtual expressions to retain current FK update actions. Validate the final DDL on disposable MySQL before approval to deploy. Cross-table ownership, role/type and reservation-coverage invariants belong in the locked service. Avoid placing a `CHECK` on existing FK columns with conflicting referential actions. [Virtual indexes](https://dev.mysql.com/doc/refman/8.4/en/create-table-secondary-indexes.html) · [Unique index and nulls](https://dev.mysql.com/doc/refman/8.4/en/create-index.html) · [CHECK constraints](https://dev.mysql.com/doc/refman/8.4/en/create-table-check-constraints.html)

### Migration and rollback sequence

1. Take an authorized backup or snapshot and perform a read-only data preflight in the deployment environment. Classify old accepted rows by listing status. Flag more than one accepted row for a listing, reserved listings with zero or several accepted rows, an accepted row on an available or incompatible target, and missing or invalid schedule data. Report anomalies for an explicit decision. A first-row selection would make an ambiguous reservation authoritative.
2. Expand the schema with Browse defaults and nullable fields. Add indexes, reservation table, and new status enum. Keep the old aggregate uniqueness index during the legacy reader/writer transition. Deploy Browse-only filters and the shared lock protocol to all Marketplace writers, with matched create disabled.
3. With legacy writers quiesced, backfill one reservation for each unambiguous accepted request on a reserved target. The historical pre-reservation status is unavailable, so use pending for the Browse release behavior. Map a lone accepted request on a sold target to completed. Leave the historical completion timestamp unknown where the existing records cannot prove it. Preserve IDs, schedules, confirmation, and message. Keep ambiguous records out of activation until reconciled.
4. Verify the new Browse uniqueness index and reservation coverage, then drop the old `(listing_id,requester_id)` unique constraint. Check that all deployed readers keep matched rows out of legacy request routes and that all writers use the reservation protocol before allowing matched create.
5. Prefer a forward fix after any matched activity. Application rollback starts by disabling matched creation and retaining transaction history, guarded readers, and lifecycle actions needed to drain reservations. A schema down is suitable before matched data exists and after checking reservation coverage and enum conversion. Once there is matched history, dropping the source, terms, or rows would lose data and the old uniqueness constraint may reject valid history. Require an approved archive and reconciliation plan before any destructive down.

## 5. Pending relationships, reservation and completion rules

Allow multiple pending relationships in all four directions of fan-out.

| Scenario | Result |
| --- | --- |
| One supply listing receives requests from different Wanted listings | Allow one pending transaction per distinct Wanted/supply pair. |
| One Wanted listing receives offers from different supply listings | Allow distinct pairs. A buyer may confirm more than one offer before one is scheduled. |
| One Wanted listing sends requests to different supplies | Allow distinct pairs. Scheduling one closes the conflicts on the Wanted side as well as the supply side. |
| One supply listing sends offers to different Wanteds | Allow distinct pairs. Scheduling one prevents the supply from being allocated through any other offer or Browse request. |
| The same Wanted and supply cross in opposite directions | The active-pair index permits one pending or accepted row. On a reverse attempt, return a conflict and direct both students to the existing conversation in Item Requests. |
| An ordinary Browse request and a match concern the same buyer and supply | Block a second active application in either direction under the shared supply lock. An incoming Offer counts for its actual Wanted owner. A pending Browse request from a different buyer can coexist until allocation. Browse requests carry no Wanted ID and consume no Wanted slot. |

A matched attempt after rejection or cancellation inserts a new history row with a new idempotency key. Completed rows stay in history and their terminal listing states prevent another transaction on the same listings. Browse keeps its existing direct duplicate key and row reuse. Clear confirmation, rejection reason, and obsolete schedule at a deliberate direct reopen, setting confirmation true for the newly reviewed listing.

**Acceptance reserves every listing in the selected transaction.** For a match, both Wanted and supply become `reserved`. For Browse, only the target becomes `reserved`. Any accepted request and its complete set of reservation rows commit together. Reserving a Wanted listing makes it unavailable in both Marketplace matching directions. If a selected listing already has another reservation or is terminal, return a refreshable conflict. The reservation primary key is the database backstop across listing roles and across workflows.

| Winner | Competing pending transactions |
| --- | --- |
| Matched Request or Matched Offer | Reject every other pending row touching either reserved listing in either role, including direct Browse on either participating target. Set `rejection_reason = listing_allocated`. Keep unrelated counterpart listings open. |
| Direct Browse | Reject pending matched rows that touch the direct target in either role. Keep other pending direct rows queued to preserve the current Browse release behavior. Reject remaining pending direct rows on completion. |
| Release/cancel after acceptance | Release this transaction's reservations and restore eligible listings. Previously auto-rejected rows stay historical. Students may send a new application after rechecking availability. |

### Proposed transition table

| Transition | Actor and preconditions | Request and listing writes | Notifications and retry |
| --- | --- | --- | --- |
| Create | Authenticated buyer for Browse or Matched Request, authenticated provider for Matched Offer. Recheck all rules and observed terms versions for matched. | Pending. Confirmation true for Browse and Matched Request, false for Matched Offer. Both listings stay available. | Notify target owner for a new match. A matched replay with the same key and body returns the current row. Legacy duplicate behavior retains the existing 422 envelope. |
| Confirm | Browse requester after edit, or Matched Offer buyer after reviewing the snapshot. Pending and current terms must agree. | Set confirmation true. No reservation or listing status update. A Matched Request is already confirmed at creation. | Notify provider when a matched offer is confirmed and ready to schedule. Identical confirmation produces no second event. |
| Accept and schedule | Provider with a confirmed pending request, valid future meeting and active campus location, available listings, no competing reservation, and compatible unchanged terms. | Set accepted and store schedule. Reserve the target for Browse or both roles for a match. Apply competing-row policy above. | Notify buyer and affected competing participants. A retry with the same schedule on the same winning request returns the accepted row. A different schedule after acceptance conflicts. |
| Reject pending | Target owner. The row must be pending. | Set rejected with `recipient_declined`. Listing statuses stay available. | Notify initiator for matched rejection. An already rejected row from the same transition is safe to reread. |
| Cancel pending | Initiator. The row must be pending. | Set cancelled. Listing statuses stay available and the active-pair key clears. | Notify the other matched participant. A repeated same cancellation writes nothing. |
| Cancel accepted match | Either active participant while the reservation belongs to this accepted request. | Set cancelled. Atomically release the match's two reservations and restore eligible listings using stored prior statuses. Close a withdrawn or unavailable owner's side instead of reopening it. | Notify counterparty once. Released competitors stay closed. A completed request cannot be released. |
| Release accepted Browse schedule | Target owner with the specific accepted reservation. Buyer cancellation remains pending-only. | Set rejected with `schedule_released` and reopen eligible target as pending, as Browse does today. Pending Browse competitors remain queued. | Notify the buyer for the proposed release event. A retry may address only the same request/version, never the next accepted buyer. |
| Complete | Provider attests handover, request is still accepted, required reservations match exactly, buyer consent is recorded, and the meeting time has arrived. There is one recorded buyer consent before scheduling and one provider completion after meeting time. | Set completed and `completed_at` and remove this transaction's reservation rows. Matched Sale becomes sold, matched Donation becomes closed, and the matched Wanted becomes closed. Keep Browse's target `sold` convention, including grandfathered direct Wanted records. Close remaining pending conflicts. | Notify buyer and pending competitors closed by completion. Repeating completion returns the completed row for that transaction and sends no new event. |
| Material edit or withdrawal | Use existing listing authorization for edits. Withdrawal requires the listing owner. | Unreserved material edit increments terms version, rejects attached pending matched rows with `listing_changed`, and resets eligible pending Browse confirmation. Withdrawal sets listing closed and rejects incident pending rows with `listing_withdrawn`. | Notify affected parties of match closure and Browse parties asked to reconfirm after a material edit. A no-op edit or repeat withdrawal has no additional notification. |

The latest confirmed terms and both reservations are required at matched completion. The buyer's existing confirmation is consent to the agreed listing terms. A second buyer handover acknowledgment would be a distinct feature and schema/API concept. The proposed meeting-time floor is stricter than today's behavior. Show the time gate in the UI and apply it to new Browse and matched schedules after approval. Quarantine old accepted records with unusable schedule data for reconciliation rather than inferring a meeting.

### Edits, withdrawals and suspension

- **Reserved matched listing:** Return `409 listing_reserved` on material edit or withdrawal. A participant can cancel the accepted match first, then edit or close their own listing. A current completed listing remains terminal. A type or category change on an unreserved listing closes all affected pending matches on either role and requires a fresh proposal. For incoming Browse requests, preserve reconfirmation if the edited target still supports Browse. If it changes to Wanted, close the obsolete pending Browse applications so the new type cannot enter the old scheduling path.
- **Reserved direct listing:** Preserve the existing Browse edit workflow. A material edit with a verified direct reservation atomically releases that reservation, sets the direct request back to pending, clears meeting details, resets buyer confirmation, and reopens the listing while applying the edit. Existing queued direct requests require reconfirmation. Previously auto-rejected matches remain closed. An explicit withdrawal or hard delete while reserved requires release first. This distinction preserves the existing direct reconfirmation flow while preventing a two-listing match from silently splitting.
- **Referenced listings:** Keep hard deletion for an unreferenced listing where presently allowed. Return a controlled conflict for existing references and use explicit withdrawal on eligible listings. The retained closed listing and snapshots preserve both source and target history.
- **Suspension/inactivation or soft-deletion:** Deny new or advancing actions immediately by checking both active accounts on the writer connection. The active counterpart may cancel an accepted match despite the other party becoming unavailable. A bounded, idempotent Marketplace reconciliation command/job handles remaining pending or accepted records, including Browse records where the suspended provider cannot release. Reject affected rows with `participant_unavailable`, release only reservations owned by those rows, close the unavailable party's reserved listing, and reopen an eligible counterpart listing. Recheck suspension per row, so a recovered account is handled using current policy. Do not automatically republish a closed listing on account restoration. Use a Marketplace-specific bounded sweep or a post-commit trigger as an enhancement after approval. Account status changes need no synchronous lock on Marketplace tables within the account write.
- **Reservation integrity:** For release or completion, verify every expected reservation points to the selected accepted request under lock and that listing statuses agree. Missing ownership, an unexpected reservation, a terminal listing, or ambiguous historical state returns a conflict for reconciliation. Never unreserve a listing merely because its display status says reserved. Releasing a match updates both sides, the request, and its reservation rows in one transaction.

### Backward compatibility decisions

Keep the old direct create route, body, and response. New direct creation supports Sale and Donation, which are the existing Browse UI's actionable types. The current HTTP handler also allows new direct requests on Wanted; tightening this to the intended UI contract is an explicit approval item. Grandfather existing active direct Wanted rows through the legacy ownership and target-only reservation rules to drain them safely, and retain all existing history. A retry of a terminal direct Wanted row would count as a new request and return a validation error. A grandfathered direct Wanted transaction participates in conflict checks through its target listing. It has no supply ID for the cross-kind buyer/supply rule. Direct status responses and filters continue projecting completed as accepted with the listing sold. The new transaction resource exposes completed explicitly. The old incoming and outgoing endpoints are Browse-only during the transition, so existing screens never treat an Offer initiator as the buyer.

The legacy listing-only complete and release paths cannot distinguish the intended reservation from a later reservation of the same listing. A reused direct request ID also needs a revision to protect older action calls. Keep the URLs and compatible success bodies, and phase in revision preconditions on legacy actions before activation. Legacy clients send `expected_state_version` for request-scoped actions and both `listing_request_id` and `expected_state_version` for listing-scoped release and complete. Reject matched reservations at the legacy routes. An old client with no precondition can coexist during a direct-only grace period. Once enforced, it receives `428` and must refresh or update. This compatibility cutover requires owner approval.

## 6. MySQL transaction and locking protocol

Use a single Marketplace transaction service for Browse and matched writers. All mutating entry points include create, confirm, reject, cancel, accept, release, complete, listing edit and withdrawal, hard delete when allowed, and the suspension reconciler. Route-bound models and preliminary queries are discovery hints. Use the primary connection and locked reads for decisions. The provider is determined from intent and listing ownership, including when the provider is the requester on an Offer.

1. Read request/listing identifiers outside the write transaction for lookup only. Derive a sorted, deduplicated set of primary listing IDs. A Browse request anchors on one target. A matched request anchors on source and target. Find and lock each existing listing by primary key in ascending order with `lockForUpdate()`. Issue exact-key reads in that order to make acquisition independent of the query optimizer. For an edit or withdrawal on a reserved listing, identify the reservation before the transaction. If a later locked read reveals a different pair to release, roll back and start again with all required listing IDs sorted.
2. Under those anchors take current shared reads of participant account rows in ascending ID order. Apply current role, status, soft deletion and visibility checks. During scheduling, take a shared current read of the campus location after account rows. Future account hooks must enqueue reconciliation after account commit to preserve lock order.
3. Discover relevant request IDs using the anchored listing IDs and the indexes on target/status and source/status. Take this nonlocking discovery snapshot after listing anchors are held, with no earlier consistent read inside the transaction. The anchors prevent new or reopened incident requests from entering the set during discovery. Acquire request row locks by ascending primary key, including the target request and affected competing rows. Recheck IDs, matches, revisions, status, consent and conflicts on locked rows. Competing-row cleanup requires at least one of the selected listing locks to anchor each row, and touches the competing request only. It never locks or updates the other end of a competitor solely to reject that row. All primary writes to that competitor share at least one anchor already held by cleanup. When disjoint winners share a competing row, both apply the same terminal-state filter and acquire request locks in the same order. Use current locking reads for final decisions under `REPEATABLE READ`. A plain snapshot from before acquiring anchors cannot establish eligibility or an empty reservation.
4. Check, create or remove the reservation rows for the selected listings in sorted ID order. Requests, reservation records, listing statuses, and notification rows commit together. On completion or release, prove reservation ownership for every listing before changing either one. No allocation exists for a pending relationship. Use the pair unique index to resolve simultaneous reverse creation, and the reservation primary key as a second safeguard against competing acceptance, including Browse and matched flows. A unique violation is mapped after rollback to the appropriate conflict or authorized idempotent replay.
5. Reuse Laravel `DB::transaction` with a small whole-transaction retry limit, such as three attempts for recognized concurrency errors. Retry from a fresh transaction and validate again. Return a retryable `503 transaction_busy` if the lock retry budget is exhausted. A known active duplicate, stale revision, or already reserved listing returns its domain response rather than consuming retries. Use indexed ID lookups, short lock scopes, and no remote calls in the retry closure. For listing images, stage uploads outside that closure, validate again before writing rows, and clean up staged or replaced objects according to the existing post-commit pattern. Jobs, external delivery and retryable side effects belong after commit.

A loser in concurrent cross-direction creation sees the winner's active pair under the same two listing locks or hits the pair index. Two acceptances sharing one Wanted or supply are serialized on that anchor. A concurrent cancel, release or completion can only change the reservation it actually owns at the recorded revision. Database locks enforce these outcomes even across separate PHP workers. [InnoDB locking](https://dev.mysql.com/doc/refman/8.4/en/innodb-locking.html) · [Deadlock handling](https://dev.mysql.com/doc/refman/8.4/en/innodb-deadlocks-handling.html) · [Laravel transactions](https://laravel.com/docs/13.x/database#handling-deadlocks)

## 7. Proposed API contract

Use a dedicated `/api/v1/marketplace/transactions` group for the new contract. The group uses Sanctum, active-account and student middleware, with transaction-policy checks for every private read and mutation. Reuse existing Browse URLs for compatibility. The new namespace avoids overlapping the listing resource wildcard and keeps the existing target-only create payload unambiguous.

### Create a matched transaction

`POST /api/v1/marketplace/transactions` with `Idempotency-Key: <uuid>`.

| Field | Validation |
| --- | --- |
| `intent` | Exactly `matched_request` or `matched_offer` on this route. |
| `source_listing_id`, `target_listing_id` | Required positive integer IDs, distinct. Resolve existence and private source ownership together. Check current type, categories, availability and both account states in the service. |
| `source_terms_version`, `target_terms_version` | Required positive integers previously returned by the listing or recommendation resource. A mismatch against the locked listings returns `409 listing_terms_changed`. |
| `message` | Optional nullable string, at most 1,000 characters. Normalize omitted and blank values to null for idempotency. Treat free text as text in both the UI and notification rendering. |

Example Request Item payload.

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

Example Offer Item payload.

```json
{
  "intent": "matched_offer",
  "source_listing_id": 41,
  "target_listing_id": 40,
  "source_terms_version": 1,
  "target_terms_version": 2,
  "message": "I have the calculator you are looking for."
}
```

Resolve access first and honor authorized idempotency replay before testing live availability. For a new submission, test terms versions before applying current type and category rules so a changed eligible listing produces a refreshable conflict. Return `201` with `{ "data": MarketplaceTransaction }` on creation. Return `200` with the same row's current representation on an authorized replay. The response projection is typed, scoped to the participants, and action-aware. An example after Offer creation:

```json
{
  "data": {
    "id": 87,
    "intent": "matched_offer",
    "status": "pending",
    "state_version": 1,
    "source_listing": {
      "id": 41, "title": "Scientific Calculator", "listing_type": "sale",
      "price": "25000.00", "status": "pending", "terms_version": 1
    },
    "target_listing": {
      "id": 40, "title": "Scientific Calculator", "listing_type": "wanted",
      "price": null, "status": "pending", "terms_version": 2
    },
    "initiator": { "id": 8, "name": "Aung" },
    "recipient": { "id": 5, "name": "May" },
    "buyer_id": 5,
    "provider_id": 8,
    "viewer_side": "outgoing",
    "viewer_role": "provider",
    "confirmation": false,
    "pending_stage": "awaiting_buyer_confirmation",
    "allowed_actions": ["cancel"],
    "message": "I have the calculator you are looking for.",
    "reason": null,
    "schedule": null,
    "completed_at": null,
    "created_at": "2026-12-03T07:00:00Z",
    "updated_at": "2026-12-03T07:00:00Z"
  }
}
```

Listing summaries use agreed snapshot values for title, type and price when present and current availability for status. `terms_version` in these summaries identifies the reviewed version. `source_listing` is null for Browse. Listing statuses use the existing listing enum. `status` uses the request enum with the proposed completed state. `pending_stage` is `awaiting_buyer_confirmation` or `awaiting_schedule` for pending rows, and null otherwise. `allowed_actions` contains permitted action identifiers such as `confirm`, `accept`, `reject`, `cancel`, `release` and `complete`. The server repeats all checks on write. For accepted transactions, the authorized participant view exposes `schedule: { meeting_at, seller_phone, seller_message, campus_location }`. The campus location summary has ID and name and can be null. For completed history, time and location may remain while phone and private notes are null. Other states return `schedule: null`. Normalize matched meeting timestamps to UTC and serialize ISO 8601.

### Read and lifecycle routes

| Method and relative path under `/api/v1/marketplace` | Contract |
| --- | --- |
| `GET /transactions?box=incoming\|outgoing&intent=...&status=...&page=1` | Participant-scoped history, with Browse and matches distinguished by intent. Default box outgoing, optional intent/status, 12 rows per page, newest creation then ID. Return `data` and Laravel-style page metadata or next-page link. |
| `GET /transactions/{transaction}` | Authorized participant gets the full transaction and current `state_version`. Foreign IDs return 404. |
| `PATCH /transactions/{transaction}/confirm` | Buyer confirms currently reviewed pending terms. Matched body has the two reviewed versions. Browse uses its existing reconfirmation semantics. |
| `POST /transactions/{transaction}/accept` | Provider schedules with `seller_phone`, `campus_location_id`, optional `seller_message` and `meeting_at`. New API requires ISO timestamp with offset, a future time, and the existing phone and active-location constraints. Matched writes recheck both versions from the saved snapshot and the locked listing rows. |
| `PATCH /transactions/{transaction}/reject` | Pending recipient rejects. No additional fields. |
| `PATCH /transactions/{transaction}/cancel` | Initiator cancels pending, or either match participant cancels accepted within the proposed policy. No additional fields. |
| `PATCH /transactions/{transaction}/release` | Browse target owner releases the specific accepted direct reservation. Matched users use cancel. No additional fields. |
| `PATCH /transactions/{transaction}/complete` | Provider records fulfillment for that accepted request after the meeting becomes eligible. No additional fields. |
| `PATCH /listings/{listing}/withdraw` | Owner closes an unreserved listing and its pending incident transactions while retaining history. Empty body. An accepted reservation requires cancellation or release first. |

Request actions return `200` and the authorized transaction resource with the updated `state_version`. Each request action body includes `expected_state_version` for the currently reviewed revision. Listing-scoped legacy release and complete also require `listing_request_id` after the grace period. A matching replay can return `200` with no new write if the recorded row is the immediate resulting version, the actor is authorized, and the intended outcome and submitted values match. A stale attempt cannot act on a reopened direct row or a new reservation. Returning the current representation for a duplicate read is safe. Legacy direct creation remains a POST with the previous duplicate behavior. Exposing `terms_version` additively on the listing and recommendation resources lets M8 fetch both current listing views before showing the confirmation dialog.

| HTTP status | Machine-readable outcome and UI response |
| --- | --- |
| `401` | Unauthenticated. Use the existing sign-in flow. |
| `403` | Inactive account, unsupported role, or wrong action for an authorized participant. |
| `404` | Unknown or unauthorized private source/transaction, or target hidden by listing policy. Use the same response for missing and concealed records. |
| `422` | Missing or invalid fields, invalid intent, identical listings, own target, or structurally invalid type/category/pair. Use Laravel's `message` and field `errors`. |
| `409 active_pair_exists` | An active matched transaction already represents the pair. Show Item Requests for action on that relationship. |
| `409 direct_request_exists`, `409 matched_application_exists` | Cross-kind duplicate for the same buyer and supply, even when an Offer initiated the match. The legacy Browse create endpoint can return its existing `422 errors.request` envelope for the corresponding direct attempt. |
| `409 listing_unavailable`, `409 listing_reserved`, `409 listing_terms_changed`, `409 buyer_confirmation_required`, `409 meeting_not_reached`, `409 invalid_transition`, `409 participant_unavailable`, `409 reservation_inconsistent` | State has changed or a precondition of the action is unmet. Refresh listings and transaction data. A reservation inconsistency also fails closed with a stable domain code and a reconciliation log. |
| `409 idempotency_key_reused` | Same actor and create key with a different normalized request. Reuse the original key for an unchanged retry and create a new key for a new attempt. |
| `409 stale_transaction` / `428 precondition_required` | Refresh the selected transaction. The frontend must avoid silently resubmitting an action against newly fetched state. |
| `503 transaction_busy` | Transient lock retry exhaustion. Allow a safe explicit retry with the same creation key or action precondition. |

Keep infrastructure details out of client messages. Reuse the existing `ApiException` message/code format for domain errors and the normal validation envelope for field errors. Legacy Browsing endpoints retain their current response shapes and gain the revision field additively during the compatibility window.

## 8. Frontend workflow and recommendation invalidation

M8 can reuse the Matched Items group's source/candidate context and read-only detail component. In **Matching Items** the eligible pair opens **Request Item**. In **Matching Wanted Posts** it opens **Offer Item**. The dialog displays my listing, the candidate and its owner, both listing types, the actual Sale price or Free for Donation, and an optional message. Fetch current details for both IDs before confirmation. An unrendered, edited or stale pair triggers a refresh with a clear explanation. Use an in-flight state, disable repeated submission, keep the idempotency key for a retried submit, and show success with a route into Item Requests. Handle stale terms, existing relationship, unavailable listing, and private/expired-session errors separately. Viewing details remains a separate read action.

Extend **Item Requests** with Incoming and Outgoing histories. Label each row as request or offer with its direction, and show the two listings for a match. Use the actor's `viewer_role` and server `allowed_actions`: outgoing requests can cancel, incoming requests can reject or accept/schedule, incoming offers can reject or confirm, and outgoing confirmed offers can schedule. Accepted rows expose cancel or release/complete according to the lifecycle table. Display **Awaiting buyer confirmation**, **Awaiting schedule**, **Scheduled**, and **Completed** distinctly. Keep ordinary Browse request creation in its existing details flow. During the rollout the older My Listings incoming view keeps direct behavior and can link to the combined view.

| Transaction event | Recommendation behavior |
| --- | --- |
| Pending matched request or offer | Hide exactly the canonical active pair from both participants. Other eligible pairs for either listing remain visible. Buyer confirmation keeps the pair hidden while awaiting a schedule. |
| Pending ordinary Browse | Preserve the existing exclusion of the same supply for that buyer across their Wanted listings. Apply the same cross-kind check to a supply owner's candidate Wanted when its owner has the active direct request for that supply. |
| Accepted | Reserved listings disappear as sources and candidates across both directions. The active-pair exclusion is still present. |
| Rejected or cancelled | Clear the active pair or direct block. A pair may reappear if both listing states, owners, terms, and any other direct gates allow it. A release of a formerly accepted match reopens only the appropriate listings. |
| Completed | Closed or sold listings remain unavailable. History stays available through Item Requests. |
| Edit, withdrawal, suspension | Recompute current eligibility using revised terms, statuses and account availability. Suppress inactive listing owners before inference. |

Currently the strategy excludes target IDs the viewer requested with pending or accepted status, without source or reverse-pair scope. During M7, preserve broad Browse exclusion, load active canonical pair keys for the source page, and apply per-source pair exclusion before scoring, embeddings and ranking. Reuse shared candidate pools where possible. A blocked pair inside the bounded 300-candidate window can shorten a list. Benchmark a SQL anti-join before the window only if product requirements need backfill from older rows. Keep per-source limits and empty groups. Leave rank, scoring weights, semantic behavior and embedding identities intact. Changes to transaction status do not change listing text or invalidate stored embeddings. [Current strategy](app/Services/Matching/Strategies/MarketplaceMatchingStrategy.php) · [Recommendation API](MARKETPLACE_MATCHING_API.md)

On a successful local mutation, invalidate the session-scoped recommendation queries for both tabs and single-source reads, plus listing and transaction/history queries. Refresh also on action conflicts and stale terms. Remote participant changes are visible on the next fetch, focus refresh or manual refresh. An authenticated notification-driven refresh can be added with the UI consumer. Keep the recommendation list dynamic and rely on backend revalidation at action time. [Current Vue Query keys](../frontend/src/features/marketplace/composables/useMarketplaceMatches.ts) · [Marketplace mutation invalidation](../frontend/src/features/marketplace/composables/useMarketplace.ts)

## 9. Proposed notifications

| Event | Recipients and contents |
| --- | --- |
| New matched request | Supply owner. Include transaction ID, intent and safe listing title. |
| New matched offer | Wanted owner. Include transaction ID, intent and safe listing title. |
| Offer buyer confirms | Provider. Indicate the offer is ready to schedule. |
| Accepted and scheduled | Buyer. Link to the authorized transaction for schedule details. |
| Rejected or cancelled, or schedule released | Other participant. Plain-language outcome or reason code. |
| Completed | Other participant, with the fulfillment outcome. |
| Automatically rejected on allocation, edit, withdrawal or suspension | Affected authorized participants, with a generic reason. Omit the winning transaction ID, identity, contact and schedule. Avoid notifications to inactive accounts during suspension reconciliation. |

Reuse the existing database notification model and morph relation. For in-app delivery, insert the database notification row in the same transaction as the state change, so it becomes visible only after commit and disappears on rollback. Generate deterministic UUIDs from transaction ID, state version, event and recipient, and use the existing notification primary key to deduplicate. A state replay has no new version and emits no new notification. A test should prove both the version gate and database deduplication. If a future release adds broadcasting, email or queue dispatch, launch it after commit and use a durable outbox if delivery must survive a worker crash. Use participant-scoped Item Requests links and an own-recipient notification policy. Keep private contact and free-text request messages out of notification payloads. [Laravel notification delivery and transactions](https://laravel.com/docs/13.x/notifications#queued-notifications-and-database-transactions)

## 10. Alternatives and owner decisions

| Decision | Alternative and trade-off | Recommendation |
| --- | --- | --- |
| Transaction record | Keep argument-free Browse rows and put matches in a separate offers or transactions table. That isolates old readers but duplicates policies, views and lifecycle handling, and still needs cross-table allocation and duplicate controls. A one-table design with only source ID is smaller but infers direction from mutable listing types and invites buyer/requester confusion. | One request table, nullable source ID and immutable intent. Keep legacy readers explicitly Browse-only. |
| Active pair | A single unique unordered pair for all statuses is simple, but prevents a fresh attempt after rejection or cancellation. Checking inside a transaction without a unique index depends on every writer being correct. A separate active-pair table avoids virtual indexes but requires synchronizing a second set of rows. | Canonical Wanted/supply IDs reflected in conditional unique virtual keys. Add deterministic locking and keep terminal history. |
| Single fulfillment | Lock listing status alone. The current flag has no pointer to the owning transaction and is vulnerable to stale release by listing ID. Unique accepted columns on the target and source separately fail when the same listing appears in opposite roles. | One reservation row keyed by listing ID, acquired for both roles under the same writer protocol. Listing status mirrors reservation state. |
| Competitors | Uniformly reject all competing pending rows when any acceptance is scheduled. That is simpler but removes the existing direct Browse waiting queue. Keeping every competing matched row would leave stale proposals after either side was allocated and complicate resumption. | Close all competitors on matched allocation. On direct acceptance close conflicting matches and keep queued direct requests until completion. |
| Offer acceptance | Let the Wanted owner schedule directly. This assigns the seller's schedule and phone to the buyer. A distinct offer state machine or additional schedule screen for both sides would expand the workflow. | Buyer confirms the Offer while pending. The provider schedules and acquires both reservations. |
| Completion | Retain accepted plus infer completion from listing status. That preserves current storage but conceals fulfillment from the transaction and complicates auditing across two listings. Dual handover confirmation offers additional protection but requires new state and recovery rules. | Store completed explicitly. Require the provider's handover action at or after the meeting, with prior buyer consent. Project completion for legacy Browse readers. |
| Edits and history | Clear nullable source IDs on delete or freely edit reserved matched terms. Either can invalidate agreement history or leave the other side reserved. | Retain referenced listings, snapshot reviewed terms, reject material edits on a reserved match until released, keep the direct-only release/reconfirm path. |
| Notification delivery | Queue after commit alone can miss delivery on a crash between commit and enqueue. A full outbox is appropriate if delivery goes to external channels and must be reliable. | Commit in-app database notifications with the transition, using deterministic recipient deduplication. |

Owner approval before M7 is requested for:

1. One request table with source and intent, conditional pair uniqueness, a reservation table, and retained terminal history.
2. Multiple pending pairs, rejection of all conflicts on matched acceptance, and retention of the direct Browse waiting queue after a direct acceptance. Confirm whether the same buyer/supply should be limited to one active application across Browse and matched modes.
3. Two-step Offer approval followed by provider scheduling, and permission for either active matched participant to cancel a scheduled match. Direct accepted cancellation continues through provider release. Confirm whether future buyer handover acknowledgment is needed beyond the proposed consent and provider completion.
4. Meeting-time completion gate, Sale/Donation/Wanted terminal statuses, and legacy completed-as-accepted projection. Confirm the direct Wanted API tightening and handling of existing direct Wanted history.
5. Reserved matched edit restrictions, explicit withdrawal, suspension reconciliation and whether it runs on a schedule or through an operator first.
6. The Browse client transition for revision preconditions, staged rollout with matched creation initially disabled, and use of the existing in-app notification table.

## 11. M7 and M8 test matrix

| Surface | Isolated SQLite / application tests | Isolated MySQL / integration tests |
| --- | --- | --- |
| Browse regression | Target-only create without source, duplicate 422, terminal row reuse and reset, pending cancel/reconfirm, scheduling, queue retention, release and completed-as-accepted projection. Old routes cannot act on matches. Cover enabled and disabled rollout states and old and new revision fields. | Run legacy migration and backfill fixtures including a historical sold target, direct Wanted drain, and anomalous reservations. Test replacing the old unique index on a populated clone and prove rollback preconditions. |
| Matched create and policy | Both intents with exact IDs and roles. Wrong owner, hidden/missing source, identical IDs, same owner, wrong type, category conflict, explicit incompatibility, unavailable listings, unsupported role, suspended actor/counterparty, invalid versions and unknown fields. Verify buyer/provider role lookup and participant-only reads. | Run the final generated-column DDL with live-shaped FKs. Verify uniqueness for ordinary, same pair, reverse pair, terminal histories, and two Wanted sources owned by one student. Start two authenticated workers creating opposite directions from the same fixture. |
| Pending, accept and schedules | Exercise all four pending fan-out combinations and both cross-kind duplicates. Test Offer confirmation versus its later provider schedule. Reject missing consent, edited terms, hidden listings, invalid location and time. Verify both allocation policies and unaffected third-party listings. | Race two accepts sharing supply, two sharing Wanted, Browse accept versus matched Offer accept, create versus accept, and disjoint winners sharing a pending competitor row. Assert one owner per listing and no partially accepted request or mixed listing statuses. |
| Cancel, edit, withdraw and complete | Pending cancel/reject, both accepted match actors cancelling, Browse-only release, owned-reservation checks, approved edit/withdraw paths, Sale/Donation/Wanted final statuses, meeting-time gate, unchanged completed replay, and unavailable participant cleanup. Cover closed/sold records and an obsolete listing-only legacy action carrying a previous reservation's ID and revision. | Race accept with cancel/reject and confirm with a version-changing edit. Race accepted cancellation against completion, release against a new scheduling attempt, and suspension against acceptance. Inject a failure after the first reservation and before commit. Verify request, listings, reservations, and notifications roll back together. |
| Idempotency and recovery | Same create key replay and conflicting key reuse, active-pair and cross-kind 409, valid no-op action replay, stale 409, missing 428, and safe 503 recovery. Ensure error bodies withhold private existence and infrastructure. | Exercise retry on an actual deadlock or controlled competing lock failure using separate PDO sessions. Verify whole-transaction recovery, deterministic IDs and exactly one persisted transition event. |
| Notifications and recommendations | Assert correct recipients for both directions, own access and no messages/contact leaks, commit/rollback and no duplicate on replay. Match visibility on create/confirm/accept/release/close and for existing Browse. Verify ranking and limits of surviving candidates and unchanged inference identity. Use HTTP fakes and keep unrelated regressions. | Assert active-pair visibility after two-worker commit, transactional notification deduplication, and lack of post-rollback side effects. Check the query plan for incident lookup and uniqueness under MySQL. |
| M8 frontend | Mock both create responses, replays, all conflict classes, pending offer confirmation/schedule roles, Incoming/Outgoing tabs and details, old Browse client flow, boundaries for revision refresh, and session-scoped query invalidation. Ensure confirmation clicks use the correct two listing IDs and no write occurs on viewing details. | Use approved disposable fixtures for browser-to-Laravel end-to-end checks of both directions, competing actions, and schedule/notification privacy. |

Use direct PHPUnit. Verify the actual SQLite PDO driver, `:memory:` database, empty `PRAGMA database_list` backing-file path, and isolated cache before SQLite database tests. SQLite covers domain behavior and rollback, while MySQL verification covers InnoDB locking, FKs, generated indexes, live rollback and deadlock behavior. Reuse the test-only worker barrier pattern from the existing opt-in MySQL tests with a UUID-pinned disposable schema and separate connection per worker. Keep this test suite opt-in and refuse the development MySQL endpoint. Extend fixtures in Marketplace test support and keep unrelated Mentor and Peer Learning production code outside the change. [Existing concurrency test pattern](tests/Feature/PeerLearning/ArrangementConfirmationConcurrencyTest.php) · [PHPUnit documentation](https://docs.phpunit.de/en/12.5/)

## 12. Exact M7 implementation sequence after approval

1. Lock the owner decisions and wire-format choices. Write regressions for the existing Browse lifecycle and define the disposable SQLite and MySQL fixtures. In isolated MySQL run the migration preflight against a legacy-shaped populated fixture before selecting the final DDL.
2. Implement the expandable schema and verified backfill tools. Preserve direct rows and legacy projections. Introduce models/relations and a Marketplace transaction policy with explicit initiator, recipient, buyer and provider semantics. Keep feature activation off.
3. Implement the shared listing-lock and reservation service. Move legacy Browse create/status/confirm/accept/release/complete and listing edit/withdraw/delete through the guarded paths. Add the revision and reservation checks, optional revision fields during staging, and audit of every writer that can change availability.
4. Add matched creation, participant reads, Offer confirmation, common lifecycle actions and the safe error/replay contract. Add in-app notifications and implement the approved Marketplace suspension reconciliation path with the same locks.
5. Add only transaction eligibility filters to both recommendation directions. Expose listing terms versions for M8. Keep rule scoring, rank, AI configuration and embedding cache identities intact.
6. Run focused Laravel, direct Browse, matching, and Mentor regressions on verified in-memory SQLite. Run the real InnoDB DDL, transaction, rollback and two-worker race suite against a separately authorized isolated MySQL instance. Verify that the old API cannot mutate a match or a later reservation and that deployment preflight refuses conflicting data.
7. Hand off the action contract and fixture examples to M8. After old clients send revisions and the compatibility gate is deployed, enable matched creation only with explicit rollout approval. M8 adds the Vue confirmation actions, histories, and end-to-end tests.

M6 ends with this design and the owner decisions above. M7 remains pending approval.
