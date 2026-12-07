import { z } from 'zod'

const matchEvidence = z.enum(['lexical', 'semantic', 'both'])
const semanticStatus = z.enum(['disabled', 'rule_fallback', 'evaluated'])
const positiveInteger = z.number().int().positive()
const count = z.number().int().nonnegative()
const publicIdentity = z.object({
  id: positiveInteger.nullable(),
  name: z.string().nullable(),
})
const publicImage = z.object({
  id: positiveInteger,
  url: z.string(),
  sort_order: count,
})

const listingFields = z.object({
  id: positiveInteger,
  title: z.string(),
  description: z.string().nullable(),
  listing_type: z.enum(['sale', 'donation', 'wanted']),
  price: z.string().nullable(),
  terms_version: positiveInteger,
  condition: z.enum(['new', 'like_new', 'good', 'fair', 'poor']).nullable(),
  user: publicIdentity,
  category: publicIdentity,
  created_at: z.string().nullable(),
  updated_at: z.string().nullable(),
})

const matchListing = listingFields.extend({
  status: z.enum(['pending', 'active']),
  images: z.array(publicImage),
})

const matchMetadata = z.object({
  score: count.max(100),
  evidence: matchEvidence,
  semantic_status: semanticStatus,
  reasons: z.array(z.string()),
})

const matchedListing = z.object({
  listing: matchListing,
  match: matchMetadata,
})

const matchGroup = z.object({
  source_listing: matchListing,
  matches: z.array(matchedListing),
  match_count: count,
})

const matchPagination = z.object({
  current_page: positiveInteger,
  per_page: positiveInteger,
  next_page: positiveInteger.nullable(),
}).refine(({ current_page, next_page }) => next_page === null || next_page === current_page + 1)

export const marketplaceMatchResponseSchema = z.object({
  data: z.array(matchGroup),
  meta: z.object({
    source_count: count,
    returned_match_count: count,
    limit: positiveInteger,
    matched_creation_enabled: z.boolean().default(false),
    pagination: matchPagination.nullable(),
  }),
})

export const marketplaceMatchDetailsSchema = z.object({
  data: listingFields.extend({
    status: z.enum(['pending', 'active', 'reserved', 'sold', 'closed', 'rejected']),
    images: z.array(publicImage.extend({ delivery_type: z.string() })).transform(
      (images) => images.filter((image) => image.delivery_type === 'upload')
        .map(({ id, url, sort_order }) => ({ id, url, sort_order }))
        .sort((left, right) => left.sort_order - right.sort_order || left.id - right.id),
    ),
  }),
})

export type MarketplaceMatchListing = z.infer<typeof matchListing>
export type MarketplaceMatchDetails = z.infer<typeof marketplaceMatchDetailsSchema>['data']
export type MarketplaceMatchGroup = z.infer<typeof matchGroup>
export type MarketplaceMatchResponse = z.infer<typeof marketplaceMatchResponseSchema>
export type MarketplaceMatchedListing = z.infer<typeof matchedListing>
export type MarketplaceMatchDirection = 'items' | 'wanted'

export interface MarketplaceMatchContext {
  sourceListingId: number
  candidateListingId: number
}
