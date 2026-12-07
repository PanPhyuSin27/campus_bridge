import type { MarketplaceListing } from '../types/marketplace'

export function formatMarketplaceListingPrice(
  listing: Pick<MarketplaceListing, 'listing_type' | 'price'>,
): string {
  if (listing.listing_type === 'donation') return 'Free'
  if (listing.listing_type === 'wanted') return 'Open to Offers'
  if (listing.price === null) return 'Contact for price'

  const price = Number(listing.price)
  return Number.isNaN(price)
    ? 'Contact for price'
    : new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 }).format(price) + ' MMK'
}
