# Marketplace recommendations API

All three routes are read-only `GET` endpoints for active students. Use the
existing Vue `http` client with `Accept: application/json` and the student's
Sanctum bearer token. The client's base URL already includes `/api/v1`.

| Full path | Source listing owned by the signed-in student | Candidate listing owned by someone else |
| --- | --- | --- |
| `/api/v1/marketplace/matches/items` | Wanted | Sale or Donation |
| `/api/v1/marketplace/matches/wanted` | Sale or Donation | Wanted |
| `/api/v1/marketplace/matches/listings/{listing}` | One listing by its numeric ID | Direction inferred from the source type |

Source and candidate listings must have status `pending` or `active` and pass
the Marketplace listing policy. Matches also require the same category, product
compatibility, and no pending or accepted request from the viewer for the
candidate. Use the authenticated account to select the source. The API ignores
client-supplied `user_id`.

## Query parameters and empty states

| Parameter | Applies to | Default | Accepted values |
| --- | --- | --- | --- |
| `limit` | All routes | 12 | Integer from 1 to 50 with the current backend configuration |
| `page` | `items`, `wanted` | 1 | Integer from 1 to 2,147,483,647 |

Both grouped routes page the source listings, 12 per page, by descending
`created_at` and then descending ID. Each group applies its own `limit`.
Send the same `limit` with `meta.pagination.next_page` to fetch the next page.
A `null` next page marks the end. These are live results, so edits, closures or
new posts between page requests can move sources across pages. There is no
count of all eligible sources or matches. The backend considers at most the
300 newest eligible candidates in each source's category and direction before
pair-level checks and ranking. An older match can fall outside that window.

- `data: []` on the initial grouped page with `next_page: null` means there
  are no eligible visible source listings in that direction.
- A group with `matches: []` and `match_count: 0` means the source exists and
  has no recommendations. Keep the source visible and show the empty state
  inside the group.
- A page past the end also returns `200`, an empty array, and zero counts.
- A successful single-source request always returns one group, with
  `meta.pagination: null`. For this route omit `page`.
- `source_count` counts the returned groups. `match_count` counts the
  returned matches in its group. `returned_match_count` sums those counts,
  including a candidate that appears under more than one source.

## TypeScript response contract

```ts
type MatchListingType = 'sale' | 'donation' | 'wanted'
type MatchEvidence = 'lexical' | 'semantic' | 'both'
type SemanticStatus = 'disabled' | 'rule_fallback' | 'evaluated'

interface MatchListing {
  id: number
  title: string
  description: string | null
  listing_type: MatchListingType
  price: string | null
  terms_version: number
  condition: 'new' | 'like_new' | 'good' | 'fair' | 'poor' | null
  status: 'pending' | 'active'
  user: { id: number | null; name: string | null }
  category: { id: number | null; name: string | null }
  images: { id: number; url: string; sort_order: number }[]
  created_at: string | null
  updated_at: string | null
}

interface MarketplaceMatch {
  listing: MatchListing
  match: {
    score: number
    evidence: MatchEvidence
    semantic_status: SemanticStatus
    reasons: string[]
  }
}

interface MarketplaceMatchGroup {
  source_listing: MatchListing
  matches: MarketplaceMatch[]
  match_count: number
}

interface MarketplaceMatchesResponse {
  data: MarketplaceMatchGroup[]
  meta: {
    source_count: number
    returned_match_count: number
    limit: number
    matched_creation_enabled: boolean
    pagination: {
      current_page: number
      per_page: number
      next_page: number | null
    } | null
  }
}
```

`source_listing` is the student's own listing. `matches[n].listing` is
another student's or user's candidate listing. Use the source ID as the group
key and the candidate ID as the row key within that group. Listing fields
follow the existing Marketplace listing resource, with nullable details
and images limited to public uploads, ordered by `sort_order` then ID.
Price uses a decimal string such as `"25000.00"`. Timestamps are ISO 8601
strings when present. Groups carry listing status for display. Transaction
eligibility and action state belong to the future transaction integration.

## Evidence and ordering

- `score` is the existing lexical rule score in points on a 0–100 scale.
  Semantic-only matches can have low lexical points. Preserve server order
  and use evidence labels for display instead of a percentage.
- `lexical` means rules admitted the pair. `semantic` means semantic evidence
  admitted a compatible pair. `both` means both paths admitted it.
- `disabled` means the AI feature flag was off. `rule_fallback` means AI
  was enabled and the service could not evaluate that pair. `evaluated`
  means a semantic comparison was available, including comparisons that did
  not meet the semantic admission threshold.
- Semantic similarity is cosine similarity of title embeddings. The service
  uses it internally and sends no cosine value. The response has no
  probability or confidence field.
- Lexical and `both` matches rank first by lexical points. Semantic-only
  results follow, ranked by cosine similarity. Both tiers break ties by
  newest listing and then descending ID.

| Reason ID | Meaning for the UI |
| --- | --- |
| `exact_title` | Normalized titles match. |
| `phrase_match` | One title contains a matching phrase from the other. |
| `same_head_noun` | Titles share a main product term. |
| `shared_terms` | Titles share relevant terms. |
| `same_category` | Listings are in the same category. |
| `similar_description` | Descriptions add lexical evidence. |
| `bilingual_synonym` | A known English and Burmese equivalent matched. |
| `semantic_similarity` | The title comparison met the semantic threshold. |

Treat reason IDs as stable keys for localized labels. Ignore unfamiliar IDs
so the UI can render results when the backend adds a reason. AI is disabled
by default. When enabled, the service can serve cached vectors. An unavailable,
overloaded, timed-out or incompatible service, or invalid embedding data,
leaves rule results available with `rule_fallback` for affected pairs.

## Error responses

| HTTP status | Response and handling |
| --- | --- |
| `401` | `{"message":"Unauthenticated."}`. The existing HTTP interceptor handles login. |
| `403` | `message` describes the account or authorization restriction, such as `Your account is not active.` or `You are not authorized to access this resource.` |
| `404` | `{"message":"Listing not found."}` for missing, foreign-owned, lifecycle-ineligible or policy-denied source IDs. A malformed route can return Laravel's route-not-found message. |
| `422` | Laravel validation response with `message: string` and `errors: Record<string, string[]>`. For example, an out-of-range limit returns `errors.limit`. |

## Examples

`GET /api/v1/marketplace/matches/items?limit=1`

```json
{
  "data": [{
    "source_listing": {
      "id": 40, "title": "Scientific Calculator", "description": null,
      "listing_type": "wanted", "price": null, "terms_version": 1, "condition": null, "status": "pending",
      "user": {"id": 5, "name": "May"}, "category": {"id": 2, "name": "Electronics"},
      "images": [], "created_at": "2026-12-03T07:00:00.000000Z", "updated_at": "2026-12-03T07:00:00.000000Z"
    },
    "matches": [{
      "listing": {
        "id": 41, "title": "Casio Scientific Calculator", "description": null,
        "listing_type": "sale", "price": "25000.00", "terms_version": 1, "condition": "good", "status": "pending",
        "user": {"id": 7, "name": "Aung"}, "category": {"id": 2, "name": "Electronics"},
        "images": [{"id": 21, "url": "https://example.test/calculator.jpg", "sort_order": 1}],
        "created_at": "2026-12-03T07:05:00.000000Z", "updated_at": "2026-12-03T07:05:00.000000Z"
      },
      "match": {
        "score": 97, "evidence": "lexical", "semantic_status": "disabled",
        "reasons": ["phrase_match", "shared_terms", "same_category"]
      }
    }],
    "match_count": 1
  }],
  "meta": {
    "source_count": 1, "returned_match_count": 1, "limit": 1,
    "matched_creation_enabled": false,
    "pagination": {"current_page": 1, "per_page": 12, "next_page": null}
  }
}
```

`GET /api/v1/marketplace/matches/wanted`

```json
{
  "data": [{
    "source_listing": {
      "id": 52, "title": "Laptop", "description": null,
      "listing_type": "donation", "price": null, "terms_version": 1, "condition": "good", "status": "active",
      "user": {"id": 5, "name": "May"}, "category": {"id": 2, "name": "Electronics"},
      "images": [], "created_at": "2026-12-03T07:00:00.000000Z", "updated_at": "2026-12-03T07:00:00.000000Z"
    },
    "matches": [{
      "listing": {
        "id": 53, "title": "Laptop", "description": null,
        "listing_type": "wanted", "price": null, "terms_version": 1, "condition": null, "status": "pending",
        "user": {"id": 7, "name": "Aung"}, "category": {"id": 2, "name": "Electronics"},
        "images": [], "created_at": "2026-12-03T07:05:00.000000Z", "updated_at": "2026-12-03T07:05:00.000000Z"
      },
      "match": {
        "score": 100, "evidence": "lexical", "semantic_status": "rule_fallback",
        "reasons": ["exact_title", "shared_terms", "same_category"]
      }
    }],
    "match_count": 1
  }],
  "meta": {
    "source_count": 1, "returned_match_count": 1, "limit": 12,
    "matched_creation_enabled": false,
    "pagination": {"current_page": 1, "per_page": 12, "next_page": null}
  }
}
```

## M5 navigation

```text
Marketplace
    Browse Marketplace
    My Listings
    Matched Items
        Matching Items
        Matching Wanted Posts
    Item Requests
    Wishlist
```

Use `/marketplace/matches/items` for Matching Items and
`/marketplace/matches/wanted` for Matching Wanted Posts. The single-source
route can populate a recommendation panel from one of the student's listings.
Recommendations include the server's matched creation flag in
`meta.matched_creation_enabled`. Use Request Item and Offer Item only when the
flag is true. Fetch both listings' current terms before showing the confirmation
dialog. The backend checks eligibility again when the student submits.
See the [transaction API](MARKETPLACE_TRANSACTION_API.md) for the write contract.
